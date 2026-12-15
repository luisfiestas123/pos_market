<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosProductTest extends TestCase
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

    private function payload(array $override = []): array
    {
        return array_merge([
            'barcode' => '7750000000012', 'name' => 'Galleta de prueba', 'unit_code' => 'NIU',
            'igv_affectation' => '10', 'sale_price' => 1.50,
        ], $override);
    }

    /** Producto como lo deja la importación de Open Food Facts: inactivo y sin precio. */
    private function importedProduct(): Product
    {
        return Product::create([
            'code' => '7750243055703', 'barcode' => '7750243055703', 'name' => 'Aceite vegetal',
            'sale_price' => 0, 'cost_price' => 5.50, 'is_active' => false,
        ]);
    }

    public function test_lookup_reports_unknown_barcode(): void
    {
        $this->actingAs($this->user('cashier'))
            ->getJson(route('pos.products.lookup', ['barcode' => '7759999999999']))
            ->assertOk()
            ->assertJsonPath('status', 'not_found');
    }

    public function test_lookup_flags_imported_product_without_price_and_hides_cost(): void
    {
        $this->importedProduct();

        $this->actingAs($this->user('cashier'))
            ->getJson(route('pos.products.lookup', ['barcode' => '7750243055703']))
            ->assertOk()
            ->assertJsonPath('status', 'inactive')
            ->assertJsonPath('product.name', 'Aceite vegetal')
            ->assertJsonMissingPath('product.cost_price'); // el cajero no ve el costo
    }

    public function test_lookup_flags_deleted_product_as_needing_setup(): void
    {
        $this->importedProduct()->delete();

        $this->actingAs($this->user('manager'))
            ->getJson(route('pos.products.lookup', ['barcode' => '7750243055703']))
            ->assertOk()
            ->assertJsonPath('status', 'inactive');
    }

    public function test_lookup_returns_active_weight_product_ready_to_sell(): void
    {
        Product::create([
            'code' => 'KG1', 'barcode' => '7751111111111', 'name' => 'Papa', 'unit_code' => 'KGM',
            'sale_price' => 4.00, 'cost_price' => 2.00, 'igv_affectation' => '20',
        ]);

        $this->actingAs($this->user('cashier'))
            ->getJson(route('pos.products.lookup', ['barcode' => '7751111111111']))
            ->assertOk()
            ->assertJsonPath('status', 'found')
            ->assertJsonPath('product.by_weight', true)
            ->assertJsonPath('product.unit_code', 'KGM');
    }

    public function test_cashier_cannot_register_products(): void
    {
        $this->actingAs($this->user('cashier'))
            ->postJson(route('pos.products.quick-save'), $this->payload())
            ->assertForbidden();

        $this->assertSame(0, Product::count());
    }

    public function test_manager_registers_new_product_without_stock_control(): void
    {
        $this->actingAs($this->user('manager'))
            ->postJson(route('pos.products.quick-save'), $this->payload(['unit_code' => 'KGM']))
            ->assertOk()
            ->assertJsonPath('status', 'saved')
            ->assertJsonPath('product.by_weight', true);

        $product = Product::where('barcode', '7750000000012')->firstOrFail();
        $this->assertSame('7750000000012', $product->code);
        $this->assertSame('KGM', $product->unit_code);
        $this->assertTrue($product->is_active);
        $this->assertFalse($product->track_stock);
        $this->assertEquals(1.50, $product->sale_price);
    }

    public function test_manager_completes_imported_product_and_keeps_its_cost(): void
    {
        $product = $this->importedProduct();

        $this->actingAs($this->user('manager'))
            ->postJson(route('pos.products.quick-save'), $this->payload([
                'id' => $product->id, 'barcode' => '7750243055703', 'name' => 'Aceite vegetal 1 L', 'sale_price' => 8.00,
            ]))
            ->assertOk()
            ->assertJsonPath('status', 'saved');

        $product->refresh();
        $this->assertTrue($product->is_active);
        $this->assertFalse($product->track_stock);
        $this->assertSame('Aceite vegetal 1 L', $product->name);
        $this->assertEquals(8.00, $product->sale_price);
        $this->assertEquals(5.50, $product->cost_price); // no se indicó costo: se conserva el anterior
        $this->assertSame(1, Product::count()); // se completó, no se duplicó
    }

    public function test_quick_save_keeps_stock_control_of_products_with_movements(): void
    {
        $manager = $this->user('manager');
        $product = Product::create([
            'code' => '7750243055703', 'barcode' => '7750243055703', 'name' => 'Aceite vegetal',
            'sale_price' => 8, 'cost_price' => 5.50, 'is_active' => true,
        ]);
        app(\App\Services\InventoryService::class)->increase($product, $this->branch->id, 12, 'purchase', $manager->id);
        $product->update(['is_active' => false]);

        $this->actingAs($manager)
            ->postJson(route('pos.products.quick-save'), $this->payload(['id' => $product->id, 'barcode' => '7750243055703', 'sale_price' => 9]))
            ->assertOk();

        $product->refresh();
        $this->assertTrue($product->is_active);
        $this->assertTrue($product->track_stock);
        $this->assertEquals(12.0, $product->stockIn($this->branch->id));
    }

    public function test_new_product_with_an_existing_barcode_is_rejected(): void
    {
        $this->importedProduct();

        $this->actingAs($this->user('manager'))
            ->postJson(route('pos.products.quick-save'), $this->payload(['barcode' => '7750243055703']))
            ->assertStatus(422);

        $this->assertSame(1, Product::count());
    }

    public function test_quick_save_validates_price_and_unit(): void
    {
        $manager = $this->user('manager');

        $this->actingAs($manager)
            ->postJson(route('pos.products.quick-save'), $this->payload(['sale_price' => 0]))
            ->assertJsonValidationErrors('sale_price');

        $this->actingAs($manager)
            ->postJson(route('pos.products.quick-save'), $this->payload(['unit_code' => 'LTR']))
            ->assertJsonValidationErrors('unit_code');

        $this->assertSame(0, Product::count());
    }
}
