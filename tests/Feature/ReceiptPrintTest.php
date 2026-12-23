<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\DocumentSeries;
use App\Models\Product;
use App\Models\Sale;
use App\Models\PrinterSetting;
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

class ReceiptPrintTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $jorge;
    private User $maria;
    private Product $product;
    private string $file;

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
        DocumentSeries::create(['branch_id' => $branch->id, 'document_type' => 'boleta', 'series' => 'B001']);

        $this->admin = $this->makeUser($branch, 'Dueño', 'admin');
        $this->jorge = $this->makeUser($branch, 'Jorge', 'cashier');
        $this->maria = $this->makeUser($branch, 'María', 'cashier');
        app(CashService::class)->open($this->jorge, 100);
        app(CashService::class)->open($this->maria, 100);

        $this->product = Product::create([
            'code' => 'P1', 'name' => 'Gaseosa & Cía', 'sale_price' => 11.80, 'cost_price' => 7.00, 'igv_affectation' => '10',
        ]);
        app(InventoryService::class)->increase($this->product, $branch->id, 50, 'purchase', $this->admin->id);

        $this->file = tempnam(sys_get_temp_dir(), 'tk');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function makeUser(Branch $branch, string $name, string $role): User
    {
        $user = User::create([
            'branch_id' => $branch->id, 'name' => $name, 'email' => Str::slug($name).'@test.com',
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $user->markEmailAsVerified();

        return $user;
    }

    private function printer(array $over = []): PrinterSetting
    {
        return PrinterSetting::create($over + [
            'connection' => 'serial', 'device' => $this->file, 'paper' => '80', 'columns' => 48, 'dots' => 576,
            'codepage' => 'cp858', 'cut_mode' => 'partial', 'feed_before_cut' => 3, 'copies' => 1, 'auto_print_receipt' => false,
        ]);
    }

    private function sell(User $user, string $type = 'ticket', array $extra = []): Sale
    {
        return app(SaleService::class)->create([
            'document_type' => $type,
            'customer_id' => null,
            'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 30]],
        ] + $extra, $user);
    }

    public function test_ticket_receipt_is_printed_with_company_total_and_cut(): void
    {
        $this->printer();
        $sale = $this->sell($this->jorge);

        $this->actingAs($this->jorge)->postJson(route('sales.print', $sale))->assertOk();

        $out = file_get_contents($this->file);
        $this->assertStringContainsString('Mi Bodega', $out);
        $this->assertStringContainsString('T001-00000001', $out);
        $this->assertStringContainsString('Documento interno', $out);
        $this->assertStringContainsString('TOTAL S/', $out);
        $this->assertStringContainsString('23.60', $out);
        $this->assertStringContainsString('Vuelto', $out);
        $this->assertStringNotContainsString("\x1D(k", $out);        // el ticket interno no lleva QR
        $this->assertSame(1, substr_count($out, "\x1DV\x01"));
    }

    public function test_boleta_includes_igv_and_qr_and_copies_are_repeated(): void
    {
        $this->printer(['copies' => 2]);
        $sale = $this->sell($this->jorge, 'boleta');

        $this->actingAs($this->jorge)->postJson(route('sales.print', $sale))->assertOk();

        $out = file_get_contents($this->file);
        $this->assertSame(2, substr_count($out, "\x1DV\x01"));      // una por copia
        $this->assertStringContainsString('IGV', $out);
        $this->assertStringContainsString('Op. gravadas', $out);
        $this->assertStringContainsString("\x1D(k", $out);           // QR
        $this->assertStringContainsString('20000000001|03|B001|1|', $out);
    }

    public function test_discount_lines_are_printed(): void
    {
        $this->printer();
        $sale = $this->sell($this->jorge, 'ticket', ['discount_type' => 'amount', 'discount_value' => 3.60]);

        $this->actingAs($this->jorge)->postJson(route('sales.print', $sale))->assertOk();

        $out = file_get_contents($this->file);
        $this->assertStringContainsString('Subtotal', $out);
        $this->assertStringContainsString('Descuento', $out);
        $this->assertStringContainsString('20.00', $out);            // total tras el descuento
    }

    public function test_store_response_tells_the_pos_whether_to_print_automatically(): void
    {
        $payload = [
            'document_type' => 'ticket',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 11.80]],
        ];

        // Sin impresora configurada: el POS abre el PDF
        $this->actingAs($this->jorge)->postJson(route('sales.store'), $payload)
            ->assertCreated()->assertJsonPath('auto_print', false);

        // Con impresión automática activada y la impresora lista
        $this->printer(['auto_print_receipt' => true]);
        $this->actingAs($this->jorge)->postJson(route('sales.store'), $payload)
            ->assertCreated()->assertJsonPath('auto_print', true)->assertJsonStructure(['print_url']);
    }

    public function test_cashier_cannot_print_someone_elses_sale(): void
    {
        $this->printer();
        $sale = $this->sell($this->maria);

        $this->actingAs($this->jorge)->postJson(route('sales.print', $sale))->assertNotFound();
        $this->actingAs($this->admin)->postJson(route('sales.print', $sale))->assertOk();
    }

    public function test_printing_without_configuration_shows_a_clear_error(): void
    {
        $sale = $this->sell($this->jorge);

        $this->actingAs($this->jorge)->postJson(route('sales.print', $sale))
            ->assertStatus(422)->assertJsonPath('message', 'La impresora de tickets aún no está configurada. Ve a Ajustes → Impresoras.');

        $this->actingAs($this->jorge)->post(route('sales.print', $sale))->assertSessionHasErrors();
    }

    public function test_sale_detail_shows_the_print_button(): void
    {
        $sale = $this->sell($this->jorge);

        $this->actingAs($this->jorge)->get(route('sales.show', $sale))->assertOk()->assertSee('Imprimir en ticketera');
    }

    public function test_pdf_ticket_fits_the_printable_width_and_never_exceeds_the_sheet(): void
    {
        $receipts = app(\App\Services\ReceiptService::class);
        $pages = function (Sale $sale) use ($receipts) {
            $pdf = $receipts->pdf($sale, 'ticket');
            $pdf->output();

            return $pdf->getDomPDF();
        };

        // Una ticketera de 80 mm imprime 72 mm: más ancho corta los importes
        $short = $pages($this->sell($this->jorge, 'boleta'));
        $this->assertLessThanOrEqual(72.1 / 25.4 * 72, $short->getPaperSize()[2]);
        $this->assertSame(1, $short->getCanvas()->get_page_count());

        // Un ticket largo pasa a otra hoja de 210 mm en vez de cortarse
        $long = $pages(app(SaleService::class)->create([
            'document_type' => 'boleta',
            'customer_id' => null,
            'items' => array_fill(0, 30, ['product_id' => $this->product->id, 'quantity' => 1]),
            'payments' => [['method' => 'cash', 'amount' => 500]],
        ], $this->jorge));
        $this->assertLessThanOrEqual(210 / 25.4 * 72, $long->getPaperSize()[3]);
        $this->assertGreaterThan(1, $long->getCanvas()->get_page_count());

        // Papel angosto de 50 x 80 mm: 48 mm de ancho y hojas de 80 mm
        $this->printer(['connection' => 'browser', 'device' => null, 'paper' => '58', 'pdf_sheet_mm' => 80]);
        $narrow = $pages($this->sell($this->jorge, 'boleta'));
        $this->assertLessThanOrEqual(50 / 25.4 * 72, $narrow->getPaperSize()[2]);
        $this->assertLessThanOrEqual(80 / 25.4 * 72 + 0.01, $narrow->getPaperSize()[3]);
        $this->assertGreaterThan(1, $narrow->getCanvas()->get_page_count());
    }
}