<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Listas: paginación en español, buscadores y filtros nuevos. */
class TableFiltersTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'CARENADOS DE PRUEBA SAC', 'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Taller']);
        $this->admin = $this->user('Administrador', 'admin@test.com', 'admin');
    }

    private function user(string $name, string $email, string $role, bool $active = true): User
    {
        $user = User::create([
            'branch_id' => $this->branch->id, 'name' => $name, 'email' => $email,
            'password' => 'password', 'role' => $role, 'is_active' => $active,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function product(string $code, string $name, array $extra = []): Product
    {
        return Product::create(array_merge([
            'code' => $code, 'name' => $name, 'sale_price' => 100, 'cost_price' => 50, 'igv_affectation' => '10',
        ], $extra));
    }

    public function test_pagination_is_in_spanish_and_keeps_the_search(): void
    {
        foreach (range(1, 25) as $i) {
            $this->product(sprintf('COL-%02d', $i), sprintf('Coleta %02d', $i));
        }

        $this->actingAs($this->admin)->get(route('products.index', ['q' => 'Coleta']))
            ->assertOk()
            ->assertSee('Página 1 de 2')
            ->assertSee('25 en total')
            ->assertSee('Siguiente')
            ->assertSee('q=Coleta', false)
            ->assertSee('class="cards', false);
    }

    public function test_products_filter_by_low_stock_and_inactive(): void
    {
        $low = $this->product('LOW', 'Guardabarro con poco stock', ['min_stock' => 5]);
        $full = $this->product('FULL', 'Tanque con stock de sobra', ['min_stock' => 1]);
        $this->product('OFF', 'Modelo descontinuado', ['is_active' => false]);
        app(InventoryService::class)->increase($low, $this->branch->id, 2, 'adjustment_in', $this->admin->id);
        app(InventoryService::class)->increase($full, $this->branch->id, 10, 'adjustment_in', $this->admin->id);

        $this->actingAs($this->admin)->get(route('products.index', ['state' => 'low']))
            ->assertOk()->assertSee('Guardabarro con poco stock')->assertDontSee('Tanque con stock de sobra');

        $this->actingAs($this->admin)->get(route('products.index', ['state' => 'inactive']))
            ->assertOk()->assertSee('Modelo descontinuado')->assertDontSee('Tanque con stock de sobra');
    }

    public function test_customers_search_by_phone_and_wholesale_filter(): void
    {
        Customer::create(['doc_type' => '1', 'doc_number' => '11111111', 'name' => 'Juan Minorista', 'phone' => '987654321']);
        Customer::create(['doc_type' => '1', 'doc_number' => '22222222', 'name' => 'Motos del Norte', 'phone' => '911222333', 'is_wholesale' => true]);

        $this->actingAs($this->admin)->get(route('customers.index', ['q' => '987654']))
            ->assertOk()->assertSee('Juan Minorista')->assertDontSee('Motos del Norte');

        $this->actingAs($this->admin)->get(route('customers.index', ['wholesale' => 1]))
            ->assertOk()->assertSee('Motos del Norte')->assertDontSee('Juan Minorista');
    }

    public function test_users_list_has_search_role_and_state_filters(): void
    {
        $this->user('Rosa Cajera', 'rosa@test.com', 'cashier');
        $this->user('Pedro Antiguo', 'pedro@test.com', 'cashier', false);

        $this->actingAs($this->admin)->get(route('users.index', ['q' => 'rosa']))
            ->assertOk()->assertSee('Rosa Cajera')->assertDontSee('Pedro Antiguo');

        $this->actingAs($this->admin)->get(route('users.index', ['role' => 'cashier', 'state' => 'inactive']))
            ->assertOk()->assertSee('Pedro Antiguo')->assertDontSee('Rosa Cajera');
    }

    public function test_kardex_filters_by_movement_type(): void
    {
        $product = $this->product('KX', 'Carenado de prueba');
        app(InventoryService::class)->increase($product, $this->branch->id, 5, 'adjustment_in', $this->admin->id, notes: 'Entrada de prueba');
        app(InventoryService::class)->decrease($product, $this->branch->id, 1, 'adjustment_out', $this->admin->id, notes: 'Salida de prueba');

        $this->actingAs($this->admin)->get(route('inventory.kardex', ['product' => $product, 'type' => 'adjustment_out']))
            ->assertOk()->assertSee('Salida de prueba')->assertDontSee('Entrada de prueba');

        $this->actingAs($this->admin)->get(route('inventory.kardex', ['product' => $product, 'from' => '2000-01-01', 'to' => '2000-01-02']))
            ->assertOk()->assertSee('No hay movimientos con este filtro.');
    }
}
