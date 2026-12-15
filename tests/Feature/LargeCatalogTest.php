<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Inventario, ajustes y compras con un catálogo grande (más de 1000 productos). */
class LargeCatalogTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;
    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC', 'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
        $this->manager = User::create([
            'branch_id' => $this->branch->id, 'name' => 'Encargado', 'email' => 'enc@test.com',
            'password' => 'password', 'role' => 'manager', 'is_active' => true,
        ]);
        $this->manager->markEmailAsVerified();

        $rows = [];
        for ($i = 1; $i <= 1200; $i++) {
            $rows[] = [
                'code' => sprintf('C%04d', $i), 'barcode' => sprintf('775%010d', $i), 'name' => sprintf('Producto %04d', $i),
                'unit_code' => 'NIU', 'igv_affectation' => '10', 'cost_price' => 2, 'sale_price' => 3, 'min_stock' => 1,
                'track_stock' => true, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ];
        }
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table('products')->insert($chunk);
        }
        // Solo los dos primeros tienen stock: 10 y 5 unidades a S/ 2
        foreach (['C0001' => 10, 'C0002' => 5] as $code => $qty) {
            ProductStock::create(['product_id' => Product::where('code', $code)->value('id'), 'branch_id' => $this->branch->id, 'quantity' => $qty]);
        }
    }

    public function test_inventory_is_paginated_and_totals_cover_the_whole_catalog(): void
    {
        DB::enableQueryLog();
        $response = $this->actingAs($this->manager)->get(route('inventory.index'))->assertOk();

        $this->assertLessThan(25, count(DB::getQueryLog()));
        $this->assertCount(50, $response->viewData('products')->items());
        $this->assertSame(1200, $response->viewData('products')->total());
        $this->assertEquals(30.0, $response->viewData('valuation'));
        $response->assertSee('Producto 0001')->assertDontSee('Producto 0999');
    }

    public function test_inventory_filters(): void
    {
        $low = $this->actingAs($this->manager)->get(route('inventory.index', ['low' => 1]))->assertOk();
        $this->assertSame(1198, $low->viewData('products')->total());

        $found = $this->actingAs($this->manager)->get(route('inventory.index', ['q' => '7750000000999']))->assertOk();
        $this->assertSame(1, $found->viewData('products')->total());
    }

    public function test_stock_of_other_branches_is_not_mixed(): void
    {
        $other = Branch::create(['company_id' => $this->branch->company_id, 'code' => '0001', 'name' => 'Otra']);
        ProductStock::create(['product_id' => Product::where('code', 'C0001')->value('id'), 'branch_id' => $other->id, 'quantity' => 999]);

        $response = $this->actingAs($this->manager)->get(route('inventory.index'));

        $this->assertSame(1200, $response->viewData('products')->total());
        $this->assertEquals(30.0, $response->viewData('valuation'));
    }

    public function test_forms_do_not_load_the_whole_catalog(): void
    {
        $this->actingAs($this->manager)->get(route('purchases.create'))->assertOk()->assertDontSee('Producto 0500');
        $this->actingAs($this->manager)->get(route('inventory.adjust.form'))->assertOk()->assertDontSee('Producto 0500');
    }

    public function test_purchase_search_finds_by_barcode_and_limits_results(): void
    {
        $this->actingAs($this->manager)->getJson(route('purchases.products', ['q' => '7750000000500']))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.code', 'C0500')->assertJsonPath('0.name', 'Producto 0500');
        $this->actingAs($this->manager)->getJson(route('purchases.products', ['q' => 'Producto']))->assertOk()->assertJsonCount(20);
        $this->actingAs($this->manager)->getJson(route('purchases.products'))->assertOk()->assertExactJson([]);
    }

    public function test_purchase_form_keeps_its_lines_after_a_validation_error(): void
    {
        $id = Product::where('code', 'C0500')->value('id');

        $this->actingAs($this->manager)->from(route('purchases.create'))
            ->followingRedirects()
            ->post(route('purchases.store'), ['purchase_date' => '', 'items' => [['product_id' => $id, 'quantity' => 4, 'unit_cost' => 2.5]]])
            ->assertOk()->assertSee('Producto 0500');
    }
}
