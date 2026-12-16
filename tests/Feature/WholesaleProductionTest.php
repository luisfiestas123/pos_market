<?php

namespace Tests\Feature;

use App\Exceptions\SaleException;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Customer;
use App\Models\DocumentSeries;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\CashService;
use App\Services\InventoryService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class WholesaleProductionTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $admin;
    private User $cashier;
    private Product $fairing;
    private Customer $dealer;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        config(['casamarket.production_enabled' => true]);

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'CARENADOS DE PRUEBA SAC', 'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Taller']);
        DocumentSeries::create(['branch_id' => $this->branch->id, 'document_type' => 'ticket', 'series' => 'T001']);
        $this->admin = $this->user('admin');
        $this->cashier = $this->user('cashier');

        $this->fairing = Product::create([
            'code' => 'BROSS-ROJ', 'name' => 'Carenado completo Bross rojo', 'sale_price' => 260, 'wholesale_price' => 220,
            'cost_price' => 120, 'igv_affectation' => '10',
        ]);
        app(InventoryService::class)->increase($this->fairing, $this->branch->id, 10, 'adjustment_in', $this->admin->id);
        $this->dealer = Customer::create(['doc_type' => '1', 'doc_number' => '12345678', 'name' => 'Motos del Norte', 'is_wholesale' => true]);
    }

    private function user(string $role): User
    {
        $user = User::create([
            'branch_id' => $this->branch->id, 'name' => ucfirst($role), 'email' => "{$role}@test.com",
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $user->markEmailAsVerified();
        app(CashService::class)->open($user, 0);

        return $user;
    }

    private function sell(User $user, ?int $customerId, array $item = []): Sale
    {
        return app(SaleService::class)->create([
            'document_type' => 'ticket', 'customer_id' => $customerId,
            'items' => [$item + ['product_id' => $this->fairing->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 1000]],
        ], $user);
    }

    private function stock(): float
    {
        return $this->fairing->stockIn($this->branch->id);
    }

    public function test_wholesale_price_depends_on_the_customer(): void
    {
        $sale = $this->sell($this->cashier, $this->dealer->id);
        $this->assertEquals(440, $sale->total);
        $this->assertSame('wholesale', $sale->items->first()->price_type);

        $this->assertEquals(520, $this->sell($this->cashier, null)->total);
        $normal = Customer::create(['doc_type' => '1', 'doc_number' => '87654321', 'name' => 'Cliente final']);
        $this->assertEquals(520, $this->sell($this->cashier, $normal->id)->total);

        // Sin precio por mayor, el mayorista paga el normal
        $this->fairing->update(['wholesale_price' => null]);
        $this->assertEquals(520, $this->sell($this->cashier, $this->dealer->id)->total);
    }

    public function test_only_admin_or_manager_can_set_a_special_price(): void
    {
        $sale = $this->sell($this->admin, $this->dealer->id, ['unit_price' => 200]);
        $item = $sale->items->first();
        $this->assertEquals(400, $sale->total);
        $this->assertSame('special', $item->price_type);
        $this->assertEquals(220, $item->list_price);
        $this->actingAs($this->admin)->get(route('sales.show', $sale))->assertOk()->assertSee('Precio especial puesto por Admin');

        // El precio que ya correspondía no cuenta como cambio
        $this->assertSame('normal', $this->sell($this->cashier, null, ['unit_price' => 260])->items->first()->price_type);

        $before = $this->stock();
        try {
            $this->sell($this->cashier, null, ['unit_price' => 1]);
            $this->fail('Un cajero no debe poder cambiar el precio.');
        } catch (SaleException) {
            $this->assertEquals($before, $this->stock());
        }
    }

    public function test_cashier_cannot_make_a_customer_wholesale(): void
    {
        $data = ['doc_type' => '1', 'doc_number' => '11112222', 'name' => 'Nuevo', 'is_wholesale' => 1];
        $this->actingAs($this->cashier)->post(route('customers.store'), $data)->assertSessionHasNoErrors();
        $customer = Customer::where('doc_number', '11112222')->firstOrFail();
        $this->assertFalse($customer->is_wholesale);

        $this->actingAs($this->admin)->put(route('customers.update', $customer), $data)->assertSessionHasNoErrors();
        $this->assertTrue($customer->fresh()->is_wholesale);

        // Si luego lo edita un cajero, la marca no se pierde
        $this->actingAs($this->cashier)->put(route('customers.update', $customer), ['is_wholesale' => 0] + $data)->assertSessionHasNoErrors();
        $this->assertTrue($customer->fresh()->is_wholesale);
    }

    public function test_wholesale_price_cannot_exceed_the_sale_price(): void
    {
        $data = ['code' => 'X1', 'name' => 'Guardafango', 'unit_code' => 'NIU', 'igv_affectation' => '10', 'cost_price' => 5, 'sale_price' => 30, 'is_active' => 1, 'track_stock' => 1];

        $this->actingAs($this->admin)->post(route('products.store'), $data + ['wholesale_price' => 40])->assertSessionHasErrors('wholesale_price');
        $this->actingAs($this->admin)->post(route('products.store'), $data + ['wholesale_price' => ''])->assertSessionHasNoErrors();
        $this->assertNull(Product::where('code', 'X1')->value('wholesale_price'));
    }

    public function test_pos_receives_both_prices_and_the_customer_mark(): void
    {
        $this->actingAs($this->cashier)->getJson(route('pos.products', ['q' => 'bross']))
            ->assertOk()->assertJsonPath('0.price', 260)->assertJsonPath('0.wholesale', 220);
        $this->actingAs($this->cashier)->getJson(route('pos.customers', ['q' => 'Motos']))->assertJsonPath('0.is_wholesale', true);
        $this->actingAs($this->cashier)->get(route('pos.index'))->assertOk();
    }

    public function test_production_adds_stock_once_and_keeps_a_record(): void
    {
        $loose = Product::create([
            'code' => 'COL-1', 'name' => 'Coleta Bross', 'sale_price' => 30, 'cost_price' => 8, 'igv_affectation' => '10', 'track_stock' => false,
        ]);
        $data = ['token' => (string) Str::uuid(), 'notes' => 'Lote 1', 'items' => [
            ['product_id' => $this->fairing->id, 'quantity' => 3],
            ['product_id' => $loose->id, 'quantity' => 4],
            ['product_id' => $this->fairing->id, 'quantity' => 2],
        ]];

        $this->actingAs($this->admin)->post(route('production.store'), $data)->assertRedirect(route('production.index'))->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('production.store'), $data)->assertSessionHas('status', 'Esa entrada ya estaba registrada.'); // doble toque

        $this->assertEquals(15, $this->stock());
        $this->assertEquals(4, $loose->stockIn($this->branch->id));
        $this->assertTrue($loose->fresh()->track_stock);
        $this->assertSame(2, InventoryMovement::where('type', 'production')->count());

        $this->actingAs($this->admin)->get(route('production.index'))->assertOk()->assertSee('Coleta Bross')->assertSee('Lote 1');
        $this->actingAs($this->admin)->get(route('inventory.kardex', $this->fairing))->assertOk()->assertSee('Producción');
    }

    public function test_camera_reader_is_available_where_products_are_scanned(): void
    {
        config(['casamarket.parts_catalog' => true]);
        foreach (['pos.index', 'production.index', 'products.model.create'] as $route) {
            $this->actingAs($this->admin)->get(route($route))->assertOk()->assertSee('Leer código con la cámara')->assertSee('window.CameraScanner = {', false);
        }
    }

    public function test_bought_goods_enter_as_a_purchase_and_update_the_cost(): void
    {
        $response = $this->actingAs($this->admin)->post(route('production.store'), [
            'token' => (string) Str::uuid(), 'origin' => 'bought', 'print' => 1,
            'items' => [['product_id' => $this->fairing->id, 'quantity' => 2, 'unit_cost' => 135.5]],
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect(route('labels.index', ['items' => "{$this->fairing->id}:2"]));
        $this->assertEquals(12, $this->stock());
        $this->assertEquals(135.5, $this->fairing->fresh()->cost_price);
        $this->assertSame('purchase', InventoryMovement::latest('id')->first()->type);
        $this->actingAs($this->admin)->get(route('production.index'))->assertOk()->assertSee('Comprado');

        // Si lo fabricó, el costo no cambia aunque llegue en el formulario
        $this->actingAs($this->admin)->post(route('production.store'), [
            'token' => (string) Str::uuid(), 'origin' => 'made', 'items' => [['product_id' => $this->fairing->id, 'quantity' => 1, 'unit_cost' => 5]],
        ]);
        $this->assertEquals(135.5, $this->fairing->fresh()->cost_price);
    }

    public function test_invalid_production_changes_nothing(): void
    {
        $post = fn (array $items) => $this->actingAs($this->admin)->post(route('production.store'), ['token' => (string) Str::uuid(), 'items' => $items]);

        $post([])->assertSessionHasErrors('items');
        $post([['product_id' => $this->fairing->id, 'quantity' => 0]])->assertSessionHasErrors();
        $post([['product_id' => $this->fairing->id, 'quantity' => 1.5]])->assertSessionHasErrors();
        $this->assertEquals(10, $this->stock());
    }

    public function test_production_is_limited_by_role_and_setting(): void
    {
        $this->actingAs($this->cashier)->get(route('production.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('dashboard'))->assertSee('Entrada al almacén');

        config(['casamarket.production_enabled' => false]);
        $this->actingAs($this->admin)->get(route('production.index'))->assertNotFound();
        $this->actingAs($this->admin)->get(route('dashboard'))->assertDontSee('Entrada al almacén');
    }
}
