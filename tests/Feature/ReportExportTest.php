<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\Assistant\AssistantService;
use App\Services\Assistant\BusinessTools;
use App\Services\CashService;
use App\Services\InventoryService;
use App\Services\SaleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $jorge;
    private User $maria;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC', 'trade_name' => 'Mi Bodega',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
        DocumentSeries::create(['branch_id' => $branch->id, 'document_type' => 'ticket', 'series' => 'T001']);

        $this->admin = $this->makeUser($branch, 'Dueño', 'admin');
        $this->jorge = $this->makeUser($branch, 'Jorge', 'cashier');
        $this->maria = $this->makeUser($branch, 'María', 'cashier');
        app(CashService::class)->open($this->jorge, 100);
        app(CashService::class)->open($this->maria, 100);

        $this->product = Product::create([
            'code' => 'P1', 'name' => 'Gaseosa & Cía', 'sale_price' => 11.80, 'cost_price' => 7.00, 'igv_affectation' => '10',
        ]);
        app(InventoryService::class)->increase($this->product, $branch->id, 20, 'purchase', $this->admin->id);
    }

    /** Usuario activo y con correo verificado (las rutas exigen ambas cosas). */
    private function makeUser(Branch $branch, string $name, string $role): User
    {
        $user = User::create([
            'branch_id' => $branch->id, 'name' => $name, 'email' => Str::slug($name).'@test.com',
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function sell(User $user): Sale
    {
        return app(SaleService::class)->create([
            'document_type' => 'ticket',
            'customer_id' => null,
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 11.80]],
        ], $user);
    }

    private function export(array $input): array
    {
        return app(BusinessTools::class)->run('export_report', $input, $this->admin);
    }

    private function sheet(array $result): \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet
    {
        return IOFactory::load(Storage::disk('local')->path($result['download']['path']))->getActiveSheet();
    }

    public function test_excel_report_contains_the_real_numbers(): void
    {
        $this->sell($this->jorge);
        $this->sell($this->jorge);

        $result = $this->export(['report' => 'sales', 'format' => 'xlsx', 'period' => 'today']);

        $absolute = Storage::disk('local')->path($result['download']['path']);
        $this->assertFileExists($absolute);

        $sheet = $this->sheet($result);
        $this->assertSame('Mi Bodega', $sheet->getCell('A1')->getValue());
        $this->assertSame('Comprobantes', $sheet->getCell('A5')->getValue());
        $this->assertEquals(2, $sheet->getCell('B5')->getValue());
        $this->assertEquals(23.60, $sheet->getCell('B6')->getValue());
        $this->assertSame('xlsx', $result['format']);
        $this->assertStringEndsWith('.xlsx', $result['file']);
    }

    public function test_sales_detail_lists_each_sale_and_filters_by_user(): void
    {
        $this->sell($this->jorge);
        $this->sell($this->jorge);
        $this->sell($this->maria);

        // Todas las ventas: 3 filas. La tabla empieza en la fila 9 (título, resumen de 2 líneas y encabezados)
        $all = $this->sheet($this->export(['report' => 'sales_detail', 'format' => 'xlsx', 'period' => 'today']));
        $this->assertEquals(3, $all->getCell('B5')->getValue());
        $this->assertEquals(35.40, $all->getCell('B6')->getValue());
        $this->assertSame('Fecha', $all->getCell('A8')->getValue());

        // Solo las de Jorge: 2 ventas, con su comprobante, usuario, medio de pago, total y productos
        $result = $this->export(['report' => 'sales_detail', 'format' => 'xlsx', 'period' => 'today', 'user' => 'jorge']);
        $jorge = $this->sheet($result);
        $this->assertEquals(2, $jorge->getCell('B5')->getValue());
        $this->assertStringContainsString('Jorge', (string) $jorge->getCell('A2')->getValue());
        $this->assertStringStartsWith('T001', (string) $jorge->getCell('C9')->getValue());
        $this->assertSame('Jorge', $jorge->getCell('D9')->getValue());
        $this->assertSame('Efectivo', $jorge->getCell('F9')->getValue());
        $this->assertEquals(11.80, $jorge->getCell('G9')->getValue());
        $this->assertStringContainsString('Gaseosa & Cía', (string) $jorge->getCell('H9')->getValue());

        // Una persona sin ventas: documento vacío con aviso, no un error
        $none = $this->sheet($this->export(['report' => 'sales_detail', 'format' => 'xlsx', 'period' => 'today', 'user' => 'zzz']));
        $this->assertEquals(0, $none->getCell('B5')->getValue());
        $this->assertSame('Sin datos en este periodo.', $none->getCell('A9')->getValue());
    }

    public function test_sales_by_user_filters_by_user(): void
    {
        $this->sell($this->jorge);
        $this->sell($this->jorge);
        $this->sell($this->maria);

        // Sin filtro: aparecen todos los usuarios con sus totales
        $all = $this->sheet($this->export(['report' => 'sales_by_user', 'format' => 'xlsx', 'period' => 'today']));
        $this->assertEquals(35.40, $all->getCell('B5')->getValue());
        $this->assertEquals(3, $all->getCell('B6')->getValue());
        $this->assertSame('Usuario', $all->getCell('A8')->getValue());

        // Con filtro en minúsculas: filtra a Jorge, muestra su nombre real en el subtítulo y recalcula totales
        $jorge = $this->sheet($this->export(['report' => 'sales_by_user', 'format' => 'xlsx', 'period' => 'today', 'user' => 'jorge']));
        $this->assertStringContainsString('Usuario: Jorge', (string) $jorge->getCell('A2')->getValue());
        $this->assertEquals(23.60, $jorge->getCell('B5')->getValue());
        $this->assertEquals(2, $jorge->getCell('B6')->getValue());
        $this->assertSame('Jorge', $jorge->getCell('A9')->getValue());
        $this->assertEquals(2, $jorge->getCell('C9')->getValue());
        $this->assertEquals(23.60, $jorge->getCell('D9')->getValue());
        $this->assertNull($jorge->getCell('A10')->getValue());

        // Usuario inexistente: documento vacío con aviso y totales en cero
        $none = $this->sheet($this->export(['report' => 'sales_by_user', 'format' => 'xlsx', 'period' => 'today', 'user' => 'zzz']));
        $this->assertStringContainsString('Usuario: zzz', (string) $none->getCell('A2')->getValue());
        $this->assertEquals(0, $none->getCell('B5')->getValue());
        $this->assertEquals(0, $none->getCell('B6')->getValue());
        $this->assertSame('Sin datos en este periodo.', $none->getCell('A9')->getValue());
    }

    public function test_payment_methods_tool_handles_enum_methods(): void
    {
        // Regresión: SalePayment convierte "method" en enum y no se puede usar como clave de un arreglo
        $this->sell($this->jorge);

        $result = app(BusinessTools::class)->run('payment_methods', ['period' => 'today'], $this->admin);

        $this->assertSame('Efectivo', $result['methods'][0]['method']);
        $this->assertEquals(11.80, $result['methods'][0]['total_pen']);
    }

    public function test_word_and_pdf_reports_are_valid_files(): void
    {
        $this->sell($this->jorge);

        // El nombre del producto lleva "&": no debe romper el documento
        $word = $this->export(['report' => 'top_products', 'format' => 'docx', 'period' => 'today']);
        $wordBytes = Storage::disk('local')->get($word['download']['path']);
        $this->assertSame('PK', substr($wordBytes, 0, 2)); // un .docx es un zip

        $pdf = $this->export(['report' => 'sales_by_user', 'format' => 'pdf', 'period' => 'today']);
        $pdfBytes = Storage::disk('local')->get($pdf['download']['path']);
        $this->assertSame('%PDF', substr($pdfBytes, 0, 4));
    }

    public function test_every_report_can_be_generated_in_every_format(): void
    {
        $this->sell($this->jorge);

        foreach (['sales', 'sales_detail', 'top_products', 'sales_by_user', 'payment_methods', 'low_stock'] as $report) {
            foreach (['xlsx', 'docx', 'pdf'] as $format) {
                $result = $this->export(['report' => $report, 'format' => $format, 'period' => 'today']);
                $this->assertTrue(Storage::disk('local')->exists($result['download']['path']), "{$report} en {$format}");
            }
        }
    }

    public function test_low_stock_report_does_not_need_a_period(): void
    {
        $result = $this->export(['report' => 'low_stock', 'format' => 'xlsx']);

        $this->assertTrue(Storage::disk('local')->exists($result['download']['path']));
    }

    public function test_unknown_report_or_format_is_rejected(): void
    {
        try {
            $this->export(['report' => 'secretos', 'format' => 'xlsx', 'period' => 'today']);
            $this->fail('Debió rechazar el informe desconocido.');
        } catch (InvalidArgumentException) {
            $this->assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        $this->export(['report' => 'sales', 'format' => 'exe', 'period' => 'today']);
    }

    public function test_signed_link_downloads_only_for_the_user_who_asked(): void
    {
        $this->sell($this->jorge);
        $download = $this->export(['report' => 'sales', 'format' => 'xlsx', 'period' => 'today'])['download'];

        $response = $this->actingAs($this->admin)->get($download['url']);
        $response->assertOk();
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));

        // Otro encargado con el mismo enlace: no
        $other = $this->makeUser($this->admin->branch, 'Otro encargado', 'manager');
        $this->actingAs($other)->get($download['url'])->assertForbidden();

        // Un cajero: no (la ruta es solo de admin y encargado)
        $this->actingAs($this->jorge)->get($download['url'])->assertForbidden();

        // Sin firma: no
        $unsigned = route('assistant.export', ['file' => basename($download['path']), 'uid' => $this->admin->id, 'n' => 'x.xlsx']);
        $this->actingAs($this->admin)->get($unsigned)->assertForbidden();
    }

    public function test_assistant_shows_a_download_marker_and_hides_the_link_from_the_model(): void
    {
        config(['assistant.driver' => 'openai_compatible', 'assistant.base_url' => 'https://api.example.test/v1', 'assistant.api_key' => 'sk-test', 'assistant.model' => 'm']);
        Http::preventStrayRequests();
        Http::fake(['api.example.test/*' => Http::sequence()
            ->push(['choices' => [['finish_reason' => 'tool_calls', 'message' => [
                'role' => 'assistant', 'content' => null,
                'tool_calls' => [['id' => 'call_1', 'type' => 'function', 'function' => ['name' => 'export_report', 'arguments' => '{"report":"low_stock","format":"xlsx"}']]],
            ]]]])
            ->push(['choices' => [['finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => 'Listo, aquí tienes tu archivo.']]]]),
        ]);

        $result = app(AssistantService::class)->ask($this->admin, [['role' => 'user', 'content' => 'dame el stock bajo en excel']]);

        $this->assertStringStartsWith('Listo, aquí tienes tu archivo.', $result['reply']);
        $this->assertStringContainsString('[[descarga|productos-con-stock-bajo-', $result['reply']);
        $this->assertSame(['export_report'], $result['tools']);

        // Lo que ve el modelo: el nombre del archivo, pero nunca el enlace firmado
        $messages = Http::recorded()[1][0]->data()['messages'];
        $tool = collect($messages)->firstWhere('role', 'tool');
        $this->assertStringContainsString('productos-con-stock-bajo', $tool['content']);
        $this->assertStringNotContainsString('signature', $tool['content']);
        $this->assertStringNotContainsString('http', $tool['content']);
    }
}
