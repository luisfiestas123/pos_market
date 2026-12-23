<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\LabelPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Picqer\Barcode\BarcodeGeneratorSVG;
use Tests\TestCase;

class LabelPdfTest extends TestCase
{
    use RefreshDatabase;

    private const VALID_EAN = '7750000000014';   // dígito verificador correcto
    private const INVALID_EAN = '7750000000012'; // dígito verificador incorrecto

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC', 'trade_name' => 'Mi Bodega',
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

    private function product(array $attrs = []): Product
    {
        return Product::create($attrs + [
            'code' => 'P'.random_int(1000, 9999), 'name' => 'Galleta de soda', 'sale_price' => 1.50, 'cost_price' => 1.00, 'igv_affectation' => '10',
        ]);
    }

    private function payload(array $items, array $override = []): array
    {
        return array_merge([
            'items' => $items,
            'media' => 'roll', 'w' => 50, 'h' => 30, 'cols' => 1, 'rows' => 1,
            'gap_x' => 2, 'gap_y' => 0, 'margin_x' => 0, 'margin_y' => 0,
            'show_name' => true, 'show_code' => true, 'show_price' => true,
        ], $override);
    }

    /** Opciones de la ticketera de 80 mm (72 mm imprimibles) con todos los datos. */
    private function thermal(array $override = []): array
    {
        return array_merge([
            'media' => 'thermal', 'paper_width' => 80, 'w' => 72, 'h' => 50, 'cols' => 1, 'rows' => 1,
            'show_store' => true, 'show_datetime' => true, 'show_name' => true, 'show_category' => true,
            'show_code' => true, 'show_price' => true, 'show_border' => true,
        ], $override);
    }

    public function test_valid_ean_is_printed_as_ean13_and_other_codes_as_code128(): void
    {
        [$value, $type, $fallback] = LabelPdf::barcodeFor(new Product(['barcode' => self::VALID_EAN, 'code' => 'X1']));
        $this->assertSame(self::VALID_EAN, $value);
        $this->assertSame(BarcodeGeneratorSVG::TYPE_EAN_13, $type);
        $this->assertFalse($fallback);

        // Dígito verificador incorrecto: no es un EAN válido, se imprime tal cual como Code 128
        [$value, $type] = LabelPdf::barcodeFor(new Product(['barcode' => self::INVALID_EAN, 'code' => 'X1']));
        $this->assertSame(self::INVALID_EAN, $value);
        $this->assertSame(BarcodeGeneratorSVG::TYPE_CODE_128, $type);

        // Sin código de barras: usa el código interno y lo avisa
        [$value, $type, $fallback] = LabelPdf::barcodeFor(new Product(['barcode' => null, 'code' => 'ABC-123']));
        $this->assertSame('ABC-123', $value);
        $this->assertSame(BarcodeGeneratorSVG::TYPE_CODE_128, $type);
        $this->assertTrue($fallback);
    }

    public function test_labels_are_split_into_pages_of_rows_and_columns(): void
    {
        $labels = array_fill(0, 30, ['name' => 'X']);

        // Hoja 3 x 8 = 24 por página: 30 etiquetas son 2 páginas
        $pages = LabelPdf::paginate($labels, 3, 8);
        $this->assertCount(2, $pages);
        $this->assertCount(8, $pages[0]);
        $this->assertCount(3, $pages[0][0]);
        $this->assertCount(2, $pages[1]);          // las 6 restantes: 2 filas
        $this->assertCount(3, $pages[1][1]);

        // Rollo de 2 por fila: cada fila es una página; la última fila se completa con un hueco
        $roll = LabelPdf::paginate(array_fill(0, 5, ['name' => 'X']), 2, 1);
        $this->assertCount(3, $roll);
        $this->assertNull($roll[2][0][1]);
    }

    public function test_label_carries_category_store_and_printing_date_and_time(): void
    {
        $category = new Category();
        $category->name = 'Abarrotes';

        $product = new Product(['name' => 'Arroz costeño extra 3 kg', 'barcode' => self::VALID_EAN, 'code' => 'P1', 'sale_price' => 15.9]);
        $product->setRelation('category', $category);

        $label = LabelPdf::labelFor(
            $product,
            ['name_chars' => 40],
            ['store' => 'Mi Bodega', 'printed_at' => '07/12/2026 08:00'],
            new BarcodeGeneratorSVG(),
        );

        $this->assertSame('Abarrotes', $label['category']);
        $this->assertSame('Mi Bodega', $label['store']);
        $this->assertSame('07/12/2026 08:00', $label['printed_at']);
        $this->assertSame('Arroz costeño extra 3 kg', $label['name']);
        $this->assertSame('S/ 15.90', $label['price']);
        $this->assertSame(self::VALID_EAN, $label['value']);

        // Producto sin categoría: queda vacío (el ticket muestra un guion)
        $without = LabelPdf::labelFor(new Product(['name' => 'Sal', 'code' => 'S1', 'sale_price' => 1]), ['name_chars' => 40], [], new BarcodeGeneratorSVG());
        $this->assertSame('', $without['category']);
    }

    public function test_parts_labels_carry_the_motorcycle_brand(): void
    {
        config(['casamarket.parts_catalog' => true]);
        $cfg = ['name_chars' => 60];
        $label = fn (Product $p) => LabelPdf::labelFor($p->fresh(), $cfg, [], new BarcodeGeneratorSVG());
        $moto = fn (string $brand, string $model, ?int $from = null, ?int $to = null) => ['brand' => $brand, 'model' => $model, 'year_from' => $from, 'year_to' => $to];

        $r1 = $this->product(['name' => 'Carenado completo R1 2010–2015 Celeste', 'code' => 'R1']);
        $r1->fitments()->createMany([$moto('Yamaha', 'R1', 2010, 2015)]);
        $this->assertSame(['Moto', 'Yamaha R1'], [$label($r1)['detail_title'], $label($r1)['detail']]); // los años ya van en el nombre

        $many = $this->product(['name' => 'Coleta', 'code' => 'C1']);
        $many->fitments()->createMany([$moto('Honda', 'Bross', 2018), $moto('Honda', 'NXR', 2018)]);
        $this->assertSame('Honda Bross, NXR desde 2018', $label($many)['detail']);

        // Un accesorio sin moto conserva su categoría
        $this->assertSame('Categoría', $label($this->product(['code' => 'A1']))['detail_title']);

        $items = [['product_id' => $r1->id, 'qty' => 1]];
        $manager = $this->user('manager');
        $this->actingAs($manager)->postJson(route('labels.pdf'), ['items' => $items] + $this->thermal())->assertOk();
        $this->actingAs($manager)->postJson(route('labels.pdf'), $this->payload($items, ['show_category' => true]))->assertOk();
        $this->actingAs($manager)->get(route('labels.index'))->assertOk()->assertSee('Marca y modelo de la moto');

        config(['casamarket.parts_catalog' => false]);
        $this->assertSame('Categoría', $label($r1)['detail_title']);
    }

    public function test_thermal_ticket_height_grows_with_the_fields_that_are_printed(): void
    {
        // Todo activo: márgenes 5 + barras 14 + tienda 4,4 + fecha 3,6 + nombre 11,5 + categoría 5,5 + código 4 + precio 7,2
        $all = LabelPdf::thermalHeight($this->thermal());
        $this->assertEqualsWithDelta(55.2, $all, 0.001);

        // Solo las barras
        $barsOnly = LabelPdf::thermalHeight($this->thermal([
            'show_store' => false, 'show_datetime' => false, 'show_name' => false,
            'show_category' => false, 'show_code' => false, 'show_price' => false,
        ]));
        $this->assertEqualsWithDelta(19.0, $barsOnly, 0.001);

        // Sin categoría ni fecha: más corto que con todo
        $this->assertLessThan($all, LabelPdf::thermalHeight($this->thermal(['show_category' => false, 'show_datetime' => false])));
    }

    public function test_thermal_pdf_is_generated_for_80_and_58_mm_paper(): void
    {
        $product = $this->product(['barcode' => self::VALID_EAN]);
        $manager = $this->user('manager');
        $items = [['product_id' => $product->id, 'qty' => 5]];

        $wide = $this->actingAs($manager)->postJson(route('labels.pdf'), ['items' => $items] + $this->thermal());
        $wide->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('%PDF', substr($wide->getContent(), 0, 4));

        $narrow = $this->actingAs($manager)->postJson(route('labels.pdf'), ['items' => $items] + $this->thermal(['paper_width' => 58, 'w' => 48]));
        $narrow->assertOk();
        $this->assertSame('%PDF', substr($narrow->getContent(), 0, 4));
    }

    public function test_thermal_pdf_ignores_columns_and_works_with_a_product_without_category(): void
    {
        $product = $this->product(['barcode' => null, 'code' => 'INT-001']);

        // Aunque llegue "3 por fila" (como en la captura que mostró el problema), la ticketera siempre es de una columna
        $this->actingAs($this->user('manager'))
            ->postJson(route('labels.pdf'), ['items' => [['product_id' => $product->id, 'qty' => 3]]] + $this->thermal(['cols' => 3]))
            ->assertOk();
    }

    public function test_unsupported_paper_width_or_printable_width_is_rejected(): void
    {
        $product = $this->product();
        $manager = $this->user('manager');
        $items = [['product_id' => $product->id, 'qty' => 1]];

        $this->actingAs($manager)->postJson(route('labels.pdf'), ['items' => $items] + $this->thermal(['paper_width' => 70]))
            ->assertStatus(422)->assertJsonValidationErrors('paper_width');

        $this->actingAs($manager)->postJson(route('labels.pdf'), ['items' => $items] + $this->thermal(['w' => 120]))
            ->assertStatus(422)->assertJsonValidationErrors('w');
    }

    public function test_roll_pdf_is_generated(): void
    {
        $product = $this->product(['barcode' => self::VALID_EAN]);

        $response = $this->actingAs($this->user('manager'))
            ->postJson(route('labels.pdf'), $this->payload([['product_id' => $product->id, 'qty' => 10]]));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame('%PDF', substr($response->getContent(), 0, 4));
    }

    public function test_roll_and_sheet_labels_can_also_carry_store_date_and_category(): void
    {
        $product = $this->product(['barcode' => self::VALID_EAN]);
        $manager = $this->user('manager');
        $items = [['product_id' => $product->id, 'qty' => 6]];
        $extras = ['show_store' => true, 'show_datetime' => true, 'show_category' => true];

        $roll = $this->actingAs($manager)->postJson(route('labels.pdf'), $this->payload($items, ['w' => 60, 'h' => 40] + $extras));
        $roll->assertOk();
        $this->assertSame('%PDF', substr($roll->getContent(), 0, 4));

        $sheet = $this->actingAs($manager)->postJson(route('labels.pdf'), $this->payload($items, [
            'media' => 'sheet', 'cols' => 3, 'rows' => 8, 'w' => 70, 'h' => 37, 'gap_x' => 0,
        ] + $extras));
        $sheet->assertOk();
        $this->assertSame('%PDF', substr($sheet->getContent(), 0, 4));
    }

    public function test_sheet_pdf_with_many_labels_and_two_columns_roll_are_generated(): void
    {
        $product = $this->product(['barcode' => self::VALID_EAN]);
        $manager = $this->user('manager');
        $items = [['product_id' => $product->id, 'qty' => 30]];

        $sheet = $this->actingAs($manager)->postJson(route('labels.pdf'), $this->payload($items, [
            'media' => 'sheet', 'cols' => 3, 'rows' => 8, 'w' => 70, 'h' => 37, 'gap_x' => 0,
        ]));
        $sheet->assertOk();
        $this->assertSame('%PDF', substr($sheet->getContent(), 0, 4));

        $roll = $this->actingAs($manager)->postJson(route('labels.pdf'), $this->payload($items, ['cols' => 2, 'w' => 40, 'h' => 25]));
        $roll->assertOk();
        $this->assertSame('%PDF', substr($roll->getContent(), 0, 4));
    }

    public function test_product_without_barcode_still_gets_a_label_with_its_internal_code(): void
    {
        $product = $this->product(['barcode' => null, 'code' => 'INT-001']);

        $this->actingAs($this->user('manager'))
            ->postJson(route('labels.pdf'), $this->payload([['product_id' => $product->id, 'qty' => 1]]))
            ->assertOk();
    }

    public function test_preview_prints_one_label_per_product_even_with_a_huge_quantity(): void
    {
        $product = $this->product(['barcode' => self::VALID_EAN]);

        // 500 x 3 productos superaría el máximo, pero la vista previa solo imprime 1 de cada uno
        $items = [];
        foreach ([$product, $this->product(['code' => 'B2']), $this->product(['code' => 'B3'])] as $p) {
            $items[] = ['product_id' => $p->id, 'qty' => 500];
        }

        $this->actingAs($this->user('manager'))
            ->postJson(route('labels.pdf'), $this->payload($items, ['preview' => true]))
            ->assertOk();
    }

    public function test_more_than_the_maximum_number_of_labels_is_rejected(): void
    {
        $items = [];
        foreach (['A1', 'A2', 'A3'] as $code) {
            $items[] = ['product_id' => $this->product(['code' => $code])->id, 'qty' => 500];
        }

        $this->actingAs($this->user('manager'))
            ->postJson(route('labels.pdf'), $this->payload($items))
            ->assertStatus(422)
            ->assertJsonValidationErrors('items');
    }

    public function test_sheet_that_does_not_fit_in_a_a4_page_is_rejected(): void
    {
        $product = $this->product();

        $this->actingAs($this->user('manager'))
            ->postJson(route('labels.pdf'), $this->payload([['product_id' => $product->id, 'qty' => 1]], [
                'media' => 'sheet', 'cols' => 5, 'rows' => 8, 'w' => 50, 'h' => 30,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('layout');
    }

    public function test_search_returns_stock_and_whether_the_product_has_a_barcode(): void
    {
        $this->product(['name' => 'Gaseosa', 'barcode' => self::VALID_EAN]);
        $this->product(['name' => 'Gaseosa light', 'barcode' => null]);
        $manager = $this->user('manager');

        $list = collect($this->actingAs($manager)->getJson(route('labels.search', ['q' => 'Gaseosa']))->assertOk()->json());
        $this->assertCount(2, $list);
        $this->assertTrue($list->firstWhere('name', 'Gaseosa')['has_barcode']);
        $this->assertFalse($list->firstWhere('name', 'Gaseosa light')['has_barcode']);

        $this->actingAs($manager)->getJson(route('labels.search', ['q' => '']))->assertOk()->assertExactJson([]);
    }

    public function test_cashiers_cannot_use_the_label_generator(): void
    {
        $product = $this->product();
        $cashier = $this->user('cashier');

        $this->actingAs($cashier)->get(route('labels.index'))->assertForbidden();
        $this->actingAs($cashier)->getJson(route('labels.search', ['q' => 'Galleta']))->assertForbidden();
        $this->actingAs($cashier)
            ->postJson(route('labels.pdf'), $this->payload([['product_id' => $product->id, 'qty' => 1]]))
            ->assertForbidden();
    }

    public function test_label_screen_renders_for_manager(): void
    {
        $this->actingAs($this->user('manager'))->get(route('labels.index'))
            ->assertOk()
            ->assertSee('Etiquetas de código de barras')
            ->assertSee('Se imprime en')
            ->assertDontSee('Ticketera térmica')
            ->assertSee('Imprimir en hoja A4')
            ->assertSee('Fecha y hora de impresión');
    }
}