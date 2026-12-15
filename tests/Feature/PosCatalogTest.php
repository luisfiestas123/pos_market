<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\CashService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosCatalogTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
    }

    /** Usuario activo y con correo verificado (las rutas exigen ambas cosas). */
    private function user(string $role): User
    {
        $user = User::create([
            'branch_id' => $this->branch->id, 'name' => ucfirst($role), 'email' => "{$role}@test.com",
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    public function test_products_endpoint_returns_image_and_weight_info(): void
    {
        Product::create([
            'code' => 'KG1', 'barcode' => '7751111111111', 'name' => 'Papa', 'unit_code' => 'KGM',
            'sale_price' => 4.00, 'cost_price' => 2.00, 'igv_affectation' => '20', 'image_path' => 'products/papa.webp',
        ]);
        Product::create(['code' => 'P1', 'name' => 'Gaseosa', 'sale_price' => 3.50, 'cost_price' => 2.00, 'igv_affectation' => '10']);

        $list = collect($this->actingAs($this->user('cashier'))->getJson(route('pos.products'))->assertOk()->json());

        $papa = $list->firstWhere('name', 'Papa');
        $this->assertTrue($papa['by_weight']);
        $this->assertSame('KGM', $papa['unit_code']);
        $this->assertStringContainsString('storage/products/papa.webp', $papa['image']);

        $soda = $list->firstWhere('name', 'Gaseosa');
        $this->assertFalse($soda['by_weight']);
        $this->assertNull($soda['image']); // sin foto: la pantalla muestra la inicial
    }

    public function test_category_filter_narrows_the_product_list(): void
    {
        Product::create(['code' => 'P1', 'name' => 'Gaseosa', 'sale_price' => 3.50, 'cost_price' => 2.00, 'igv_affectation' => '10']);
        $cashier = $this->user('cashier');

        $this->actingAs($cashier)->getJson(route('pos.products'))->assertOk()->assertJsonCount(1);

        // El producto no tiene categoría: filtrar por una categoría cualquiera no debe traerlo
        $this->actingAs($cashier)->getJson(route('pos.products', ['category' => 999]))->assertOk()->assertExactJson([]);
    }

    public function test_pos_screen_renders_for_cashier_and_manager(): void
    {
        foreach (['cashier', 'manager'] as $role) {
            $user = $this->user($role);
            app(CashService::class)->open($user, 100);

            $this->actingAs($user)->get(route('pos.index'))
                ->assertOk()
                ->assertSee('Punto de venta')
                ->assertSee('Todas')
                ->assertSee('Cobrar');
        }
    }
}
