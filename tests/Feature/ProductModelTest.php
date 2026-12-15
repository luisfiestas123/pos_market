<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductFitment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductModelTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['casamarket.parts_catalog' => true]);

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'CARENADOS DE PRUEBA SAC', 'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Taller']);
        $this->admin = $this->user('admin');
    }

    private function user(string $role): User
    {
        $user = User::create([
            'branch_id' => $this->branch->id, 'name' => ucfirst($role), 'email' => "{$role}@test.com",
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function model(array $over = []): array
    {
        return $over + [
            'name' => 'Carenado completo Bross', 'igv_affectation' => '10', 'cost_price' => 120, 'sale_price' => 260, 'wholesale_price' => 220, 'min_stock' => 1,
            'colors' => [
                ['color' => 'Rojo', 'code' => 'CC-BROSS-ROJ', 'sale_price' => '', 'stock' => 4],
                ['color' => 'Azul', 'code' => 'CC-BROSS-AZU', 'sale_price' => 270, 'stock' => ''],
                ['color' => 'Sin pintar', 'code' => 'CC-BROSS-SINP'],
            ],
            'fitments' => [
                ['brand' => 'Honda', 'model' => 'Bross 125', 'year_from' => 2018, 'year_to' => 2022],
                ['brand' => 'Honda', 'model' => 'NXR', 'year_from' => '', 'year_to' => ''],
                ['brand' => '', 'model' => '', 'year_from' => '', 'year_to' => ''], // fila vacía: se ignora
            ],
        ];
    }

    private function create(array $over = []): void
    {
        $this->actingAs($this->admin)->post(route('products.model.store'), $this->model($over))->assertSessionHasNoErrors()->assertRedirect();
    }

    private function found(string $q): array
    {
        return collect($this->actingAs($this->admin)->getJson(route('pos.products', ['q' => $q]))->assertOk()->json())->pluck('code')->sort()->values()->all();
    }

    public function test_creates_one_product_per_color_with_its_own_price_and_stock(): void
    {
        $this->actingAs($this->admin)->get(route('products.model.create'))->assertOk();
        $this->create();

        $this->assertSame(3, Product::count());
        $red = Product::where('code', 'CC-BROSS-ROJ')->firstOrFail();
        $blue = Product::where('code', 'CC-BROSS-AZU')->firstOrFail();

        $this->assertSame('Carenado completo Bross Rojo', $red->name);
        $this->assertEquals(260, $red->sale_price);
        $this->assertEquals(270, $blue->sale_price);
        $this->assertEquals(4, $red->stockIn($this->branch->id));
        $this->assertSame('Stock inicial', $red->movements()->first()->notes);
        $this->assertEquals(0, $blue->stockIn($this->branch->id));
        $this->assertSame(2, $red->siblings()->count());
        $this->assertSame('Honda Bross 125 2018–2022 · Honda NXR', $red->fitmentLabel());
        $this->actingAs($this->admin)->get(route('products.index'))->assertOk()->assertSee('Honda Bross 125 2018–2022');
    }

    public function test_barcodes_are_generated_or_scanned_and_labels_open_ready(): void
    {
        $this->create(['auto_barcode' => 1, 'colors' => [
            ['color' => 'Rojo', 'code' => 'R', 'stock' => 4], ['color' => 'Azul', 'code' => 'A'], ['color' => 'Negro', 'code' => 'N', 'barcode' => '7751234567890'],
        ]]);
        $red = Product::where('code', 'R')->firstOrFail();
        $blue = Product::where('code', 'A')->firstOrFail();

        $this->assertMatchesRegularExpression('/^2000\d{9}$/', $red->barcode);
        $this->assertNotSame($red->barcode, $blue->barcode);
        $this->assertSame('7751234567890', Product::where('code', 'N')->value('barcode'));

        // El lector lo encuentra en ventas y en la entrada de producción
        $this->actingAs($this->admin)->getJson(route('pos.products.lookup', ['barcode' => $red->barcode]))->assertJsonPath('status', 'found')->assertJsonPath('product.id', $red->id);
        $this->actingAs($this->admin)->getJson(route('labels.search', ['q' => $red->barcode]))->assertJsonCount(1)->assertJsonPath('0.id', $red->id);

        $items = $this->actingAs($this->admin)->get(route('labels.index', ['items' => "{$red->id}:4,{$blue->id}:1,x:9"]))->assertOk()->viewData('items');
        $this->assertEqualsCanonicalizing([[$red->id, 4], [$blue->id, 1]], collect($items)->map(fn ($i) => [$i['id'], $i['qty']])->all());
    }

    public function test_repeated_barcodes_are_rejected_and_missing_ones_can_be_filled(): void
    {
        $this->create(['colors' => [['color' => 'Rojo', 'code' => 'R', 'barcode' => '111'], ['color' => 'Azul', 'code' => 'A']]]);
        $post = fn (array $colors) => $this->actingAs($this->admin)->post(route('products.model.store'), $this->model(['colors' => $colors]));
        $post([['color' => 'Negro', 'code' => 'N', 'barcode' => '111']])->assertSessionHasErrors('colors');
        $post([['color' => 'Negro', 'code' => 'N', 'barcode' => '5'], ['color' => 'Blanco', 'code' => 'B', 'barcode' => '5']])->assertSessionHasErrors('colors');
        $this->assertSame(2, Product::count());

        $this->actingAs($this->admin)->get(route('products.index'))->assertSee('1 producto no tiene');
        $this->actingAs($this->admin)->post(route('products.barcodes.missing'))->assertSessionHas('status');
        $this->assertSame('111', Product::where('code', 'R')->value('barcode')); // el que ya tenía no cambia
        $this->assertStringStartsWith('2000', Product::where('code', 'A')->value('barcode'));
    }

    public function test_search_uses_the_motorcycle_and_every_year_in_the_range(): void
    {
        $this->create();

        $this->assertCount(3, $this->found('carenado nxr'));
        $this->assertSame(['CC-BROSS-ROJ'], $this->found('bross 2020 rojo'));
        $this->assertSame([], $this->found('honda 2023 rojo'));
        $this->assertCount(3, $this->found('honda'));
    }

    public function test_invalid_or_repeated_colors_create_nothing(): void
    {
        $this->create(['colors' => [['color' => 'Verde', 'code' => 'USADO']]]);
        $post = fn (array $over) => $this->actingAs($this->admin)->post(route('products.model.store'), $this->model($over));

        $post(['colors' => [['color' => 'Rojo', 'code' => 'A'], ['color' => 'rojo', 'code' => 'B']]])->assertSessionHasErrors('colors');
        $post(['colors' => [['color' => 'Rojo', 'code' => 'A'], ['color' => 'Azul', 'code' => 'a']]])->assertSessionHasErrors('colors');
        $post(['colors' => [['color' => 'Rojo', 'code' => 'USADO']]])->assertSessionHasErrors('colors');
        $post(['colors' => []])->assertSessionHasErrors('colors');
        $post(['fitments' => [['brand' => 'Honda', 'model' => 'Bross', 'year_from' => 2022, 'year_to' => 2018]]])->assertSessionHasErrors();
        $post(['fitments' => [['brand' => 'Honda', 'model' => '']]])->assertSessionHasErrors();

        $this->assertSame(1, Product::count());

        // Solo el año final también es válido: «hasta 2015»
        $post(['colors' => [['color' => 'Rojo', 'code' => 'OK']], 'fitments' => [['brand' => 'Honda', 'model' => 'CG', 'year_to' => 2015]]])->assertSessionHasNoErrors();
        $this->assertSame('Honda CG hasta 2015', Product::where('code', 'OK')->firstOrFail()->fitmentLabel());
    }

    public function test_edit_can_copy_prices_and_motorcycles_to_the_other_colors(): void
    {
        $this->create();
        $red = Product::where('code', 'CC-BROSS-ROJ')->firstOrFail();
        $blue = Product::where('code', 'CC-BROSS-AZU')->firstOrFail();
        $data = [
            'code' => $red->code, 'name' => $red->name, 'unit_code' => 'NIU', 'igv_affectation' => '10', 'cost_price' => 130, 'sale_price' => 300,
            'wholesale_price' => 250, 'min_stock' => 1, 'track_stock' => 1, 'is_active' => 1, 'color' => 'Rojo',
            'fitments_present' => 1, 'fitments' => [['brand' => 'Honda', 'model' => 'Bross 160']],
        ];
        $this->actingAs($this->admin)->get(route('products.edit', $red))->assertOk()->assertSee('Azul, Sin pintar');

        // Sin marcar la casilla, los otros colores no cambian
        $this->actingAs($this->admin)->put(route('products.update', $red), $data)->assertSessionHasNoErrors();
        $this->assertEquals(270, $blue->fresh()->sale_price);

        $this->actingAs($this->admin)->put(route('products.update', $red), $data + ['apply_to_colors' => 1])->assertSessionHasNoErrors();
        $blue = $blue->fresh();
        $this->assertEquals(300, $blue->sale_price);
        $this->assertEquals(250, $blue->wholesale_price);
        $this->assertSame('CC-BROSS-AZU', $blue->code);
        $this->assertSame('Honda Bross 160', $blue->fitmentLabel());
    }

    public function test_saving_without_the_motorcycle_section_keeps_them(): void
    {
        $this->create();
        $red = Product::where('code', 'CC-BROSS-ROJ')->firstOrFail();

        $this->actingAs($this->admin)->put(route('products.update', $red), [
            'code' => $red->code, 'name' => $red->name, 'unit_code' => 'NIU', 'igv_affectation' => '10', 'cost_price' => 1, 'sale_price' => 260, 'track_stock' => 1, 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, ProductFitment::where('product_id', $red->id)->count());
    }

    public function test_is_hidden_for_other_businesses_and_for_cashiers(): void
    {
        $this->actingAs($this->user('cashier'))->get(route('products.model.create'))->assertForbidden();

        config(['casamarket.parts_catalog' => false]);
        $this->actingAs($this->admin)->get(route('products.model.create'))->assertNotFound();
        $this->actingAs($this->admin)->get(route('products.create'))->assertOk()->assertDontSee('Motos compatibles');
        $this->actingAs($this->admin)->get(route('products.index'))->assertOk()->assertDontSee('Nuevo modelo con colores');
    }
}
