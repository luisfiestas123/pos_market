<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductSheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['casamarket.parts_catalog' => true]);
        Storage::fake('local');
        $company = Company::create(['ruc' => '20000000001', 'legal_name' => 'CARENADOS DE PRUEBA SAC', 'address' => 'Lima', 'ubigeo' => '150101', 'igv_rate' => 18]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Taller']);
        $this->admin = $this->user('admin');
    }

    private function user(string $role): User
    {
        $user = User::create(['branch_id' => $this->branch->id, 'name' => $role, 'email' => "{$role}@test.com", 'password' => 'password', 'role' => $role, 'is_active' => true]);
        $user->markEmailAsVerified();

        return $user;
    }

    /** Llena la plantilla real con estas filas. @param array<int,array<string,mixed>> $rows */
    private function excel(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'xls');
        app(ProductSheet::class)->template(['types' => ['Coleta'], 'colors' => ['Rojo'], 'motos' => [['brand' => 'Honda', 'model' => 'Bross']]], $path);
        $book = IOFactory::load($path, 0, ['Xlsx']);
        $sheet = $book->getSheetByName('Productos');
        $keys = array_keys(ProductSheet::COLUMNS);
        foreach ($rows as $i => $row) {
            foreach ($row as $key => $value) {
                $sheet->setCellValue([array_search($key, $keys, true) + 1, $i + 2], $value);
            }
        }
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'productos.xlsx', null, null, true);
    }

    /** Sube el archivo y devuelve la dirección de la revisión. */
    private function upload(array $rows): string
    {
        $response = $this->actingAs($this->admin)->post(route('products.import.upload'), ['file' => $this->excel($rows)])->assertSessionHasNoErrors();

        return $response->headers->get('Location');
    }

    private function bross(array $over = []): array
    {
        return $over + ['type' => 'Carenado completo', 'model' => 'Bross', 'year_from' => 2018, 'year_to' => 2022, 'color' => 'Rojo', 'price' => 260, 'wholesale' => 220, 'cost' => 120, 'stock' => 4, 'min' => 1];
    }

    public function test_template_downloads_with_the_lists_of_the_business(): void
    {
        Category::create(['name' => 'Cúpula'])->products()->create(['code' => 'X', 'name' => 'Cúpula X', 'sale_price' => 10, 'igv_affectation' => '10']);
        $this->actingAs($this->admin)->get(route('products.index'))->assertOk()->assertSee('Subir desde Excel');
        $this->actingAs($this->admin)->get(route('products.import'))->assertOk()->assertSee('Descargar plantilla');

        $file = $this->actingAs($this->admin)->get(route('products.import.template'))->assertOk()->assertDownload('plantilla_productos.xlsx')->getFile()->getPathname();
        $book = IOFactory::load($file, 0, ['Xlsx']);
        $this->assertSame('Pieza o tipo *', $book->getSheetByName('Productos')->getCell('A1')->getValue());
        $this->assertSame('Cúpula', $book->getSheetByName('Listas')->getCell('A2')->getValue());
    }

    public function test_review_saves_nothing_and_confirming_creates_products_with_stock(): void
    {
        $url = $this->upload([
            $this->bross(),
            $this->bross(['type' => 'carenado COMPLETO', 'color' => 'Azul', 'price' => 'S/ 270.50', 'stock' => 2]),
            ['type' => 'Accesorio', 'name' => 'Puños deportivos', 'price' => 35, 'barcode' => '7750182000123'],
        ]);
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Subir los 3 listos')->assertSee('Carenado completo Bross 2018–2022 Azul')->assertSee('Honda Bross');
        $this->assertSame(0, Product::count());

        $this->actingAs($this->admin)->post($url)->assertRedirect(route('products.import'))->assertSessionHasNoErrors();
        $this->assertSame(3, Product::count());

        $red = Product::where('color', 'Rojo')->firstOrFail();
        $blue = Product::where('color', 'Azul')->firstOrFail();
        $this->assertSame('Carenado completo Bross 2018–2022 Rojo', $red->name);
        $this->assertSame('CC-BROSS-ROJ', $red->code);
        $this->assertMatchesRegularExpression('/^2000\d{9}$/', $red->barcode);
        $this->assertEquals([260, 220, 120, 1, 4], [$red->sale_price, $red->wholesale_price, $red->cost_price, $red->min_stock, $red->stockIn($this->branch->id)]);
        $this->assertEquals([270.5, 2], [$blue->sale_price, $blue->stockIn($this->branch->id)]);
        $this->assertSame([$red->variant_group, $red->category_id], [$blue->variant_group, $blue->category_id]);
        $this->assertSame('Honda Bross 2018–2022', $red->fitmentLabel());
        $this->assertSame('7750182000123', Product::where('name', 'Puños deportivos')->value('barcode'));
        // Es inventario inicial, no producción del día
        $this->assertSame(['adjustment_in'], InventoryMovement::distinct()->pluck('type')->all());
        $this->actingAs($this->admin)->get(route('products.import'))->assertOk()->assertSee('Se guardaron 3 productos')->assertSee('Imprimir etiquetas');

        // Un segundo toque en el botón no repite nada
        $this->actingAs($this->admin)->post($url)->assertSessionHasErrors();
        $this->assertSame(3, Product::count());
        $this->assertSame([], Storage::disk('local')->files('imports'));
    }

    public function test_wrong_rows_are_explained_and_the_corrected_file_can_be_uploaded_again(): void
    {
        $rows = [$this->bross(), $this->bross(['color' => 'Azul', 'price' => 'caro']), $this->bross(['color' => 'Negro', 'stock' => 2.5])];
        $url = $this->upload($rows);
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Fila 3')->assertSee('El precio de venta no es válido')->assertSee('Fila 4')->assertSee('debe ser un número entero');
        $this->actingAs($this->admin)->post($url)->assertSessionHas('status');
        $this->assertSame(1, Product::count());

        $rows[0]['price'] = 999; // lo que ya existe no se cambia
        $rows[1]['price'] = 270;
        $url = $this->upload($rows);
        $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('no se cambia');
        $this->actingAs($this->admin)->post($url);
        $this->assertEqualsCanonicalizing(['Rojo', 'Azul'], Product::pluck('color')->all());
        $red = Product::where('color', 'Rojo')->first();
        $this->assertEquals([260, 4], [$red->sale_price, $red->stockIn($this->branch->id)]);
        // El color corregido queda unido a los que ya estaban
        $this->assertSame($red->variant_group, Product::where('color', 'Azul')->value('variant_group'));
    }

    public function test_each_mistake_is_detected(): void
    {
        $used = Product::create(['code' => 'A1', 'barcode' => '111', 'name' => 'Espejo', 'sale_price' => 10, 'igv_affectation' => '10']);
        $used->delete(); // su código sigue ocupado
        $cases = [
            'Falta la pieza' => ['type' => null],
            'Falta el precio' => ['price' => null],
            'mayor es más alto' => ['wholesale' => 300],
            'Falta el modelo' => ['model' => null],
            'anterior al inicial' => ['year_to' => 2010],
            'cuatro números' => ['year_from' => 18],
            'un solo color' => ['color' => 'Rojo, Azul'],
            'ya lo usa «Espejo»' => ['barcode' => '111'],
            'una marca por cada modelo' => ['brand' => 'Honda/Yamaha/KTM', 'model' => 'A/B'],
        ];
        foreach ($cases as $message => $over) {
            $this->actingAs($this->admin)->get($this->upload([$this->bross($over)]))->assertOk()->assertSee($message)->assertDontSee('Así quedará');
        }
        $this->actingAs($this->admin)->get($this->upload([$this->bross(), $this->bross(['price' => 300])]))->assertSee('es igual a la fila 2');
        $this->assertSame(0, Product::count());
    }

    public function test_files_that_are_not_the_template_are_rejected(): void
    {
        $other = new Spreadsheet();
        $other->getActiveSheet()->setCellValue('A1', 'Cualquier cosa');
        (new Xlsx($other))->save($path = tempnam(sys_get_temp_dir(), 'xls'));

        foreach ([
            UploadedFile::fake()->createWithContent('productos.xlsx', 'esto no es un Excel'),
            UploadedFile::fake()->createWithContent('productos.csv', 'a,b'),
            new UploadedFile($path, 'otro.xlsx', null, null, true),
            $this->excel([]),
            null,
        ] as $file) {
            $this->actingAs($this->admin)->post(route('products.import.upload'), ['file' => $file])->assertSessionHasErrors();
        }
        $this->assertSame([], Storage::disk('local')->files('imports'));
    }

    public function test_only_the_owner_of_the_file_and_the_right_roles_can_use_it(): void
    {
        $url = $this->upload([$this->bross()]);
        $this->actingAs($this->user('manager'))->get($url)->assertRedirect(route('products.import'));
        $this->post($url)->assertSessionHasErrors();
        $this->actingAs($this->user('cashier'))->get(route('products.import'))->assertForbidden();
        $this->assertSame(0, Product::count());

        config(['casamarket.parts_catalog' => false]);
        $this->actingAs($this->admin)->get(route('products.import'))->assertNotFound();
    }
}
