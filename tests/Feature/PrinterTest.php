<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Company;
use App\Models\PrinterSetting;
use App\Models\Product;
use App\Models\User;
use App\Services\Printing\EscPos;
use App\Services\Printing\PrinterException;
use App\Services\Printing\PrinterTransport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PrinterTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $company = Company::create([
            'ruc' => '20000000001', 'legal_name' => 'EMPRESA DE PRUEBA SAC', 'trade_name' => 'Mi Bodega',
            'address' => 'AV. PRUEBA 123', 'ubigeo' => '150101', 'igv_rate' => 18,
        ]);
        $this->branch = Branch::create(['company_id' => $company->id, 'code' => '0000', 'name' => 'Principal']);
        $this->file = tempnam(sys_get_temp_dir(), 'tk');
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $u = User::create([
            'branch_id' => $this->branch->id, 'name' => ucfirst($role), 'email' => Str::slug($role).'@test.com',
            'password' => 'password', 'role' => $role, 'is_active' => true,
        ]);
        $u->markEmailAsVerified();

        return $u;
    }

    private function form(array $over = []): array
    {
        return $over + [
            'connection' => 'serial', 'device' => $this->file, 'baud' => 9600, 'paper' => '58', 'codepage' => 'cp858',
            'cut_mode' => 'partial', 'feed_before_cut' => 3, 'copies' => 1,
        ];
    }

    // ---- ESC/POS ----

    public function test_builder_encodes_spanish_text_and_commands(): void
    {
        $bytes = (new EscPos(32, 384, 'cp858'))->init()->align('center')->line('Ñandú ¿qué?')->cut('partial', 3)->get();

        $this->assertStringStartsWith("\x1B@\x1Bt\x13", $bytes);          // init + tabla CP858
        $this->assertStringContainsString("\xA5and\xA3", $bytes);         // Ñ y ú en CP850
        $this->assertStringContainsString("\xA8", $bytes);                // ¿
        $this->assertStringEndsWith("\x1Bd\x03\x1DV\x01", $bytes);        // avance y corte parcial
    }

    public function test_ascii_mode_removes_accents(): void
    {
        $bytes = (new EscPos(32, 384, 'ascii'))->init()->line('Categoría Ñu')->get();
        $this->assertStringContainsString('Categoria Nu', $bytes);
    }

    public function test_wrap_never_exceeds_width(): void
    {
        $lines = EscPos::wrap('Aji-no-mix Deli Arroz Aji-no-mix 72 g (6 sobres x 12)', 32);
        $this->assertCount(2, $lines);
        foreach ($lines as $l) {
            $this->assertLessThanOrEqual(32, mb_strlen($l));
        }
        $this->assertSame(['ABCDE', 'FGHIJ'], EscPos::wrap('ABCDEFGHIJ', 5));
    }

    public function test_barcode_modules_adapt_to_paper_width(): void
    {
        $ean = (new EscPos(32, 384))->barcode('775000000001', 'ean13')->get();
        $this->assertStringContainsString("\x1Dw\x03", $ean);              // EAN-13 cabe a ancho 3 en 58 mm
        $this->assertStringContainsString("\x1Dk\x43\x0C775000000001", $ean);

        $long = (new EscPos(32, 384))->barcode('CASA-0001', 'code128')->get();
        $this->assertStringContainsString("\x1Dw\x02", $long);             // Code 128 largo baja a ancho 2
        $this->assertStringContainsString("\x1Dk\x49\x0B{BCASA-0001", $long);
    }

    // ---- Transporte ----

    public function test_serial_or_file_transport_writes_bytes(): void
    {
        app(PrinterTransport::class)->send(new PrinterSetting(['connection' => 'serial', 'device' => $this->file, 'baud' => 9600]), "HOLA\x1DV\x01");
        $this->assertSame("HOLA\x1DV\x01", file_get_contents($this->file));
    }

    public function test_network_transport_sends_to_the_printer_port(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errno, $err);
        $this->assertNotFalse($server);
        $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);

        app(PrinterTransport::class)->send(new PrinterSetting(['connection' => 'network', 'host' => '127.0.0.1', 'port' => $port]), 'TICKET-123');

        $conn = stream_socket_accept($server, 3);
        $this->assertSame('TICKET-123', stream_get_contents($conn));
        fclose($conn);
        fclose($server);
    }

    public function test_network_transport_reports_a_friendly_error(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1);
        fclose($server); // puerto cerrado

        $this->expectException(PrinterException::class);
        $this->expectExceptionMessage('No se pudo conectar con la impresora');
        app(PrinterTransport::class)->send(new PrinterSetting(['connection' => 'network', 'host' => '127.0.0.1', 'port' => $port]), 'x');
    }

    public function test_unconfigured_printer_gives_a_clear_message(): void
    {
        $this->expectException(PrinterException::class);
        $this->expectExceptionMessage('Ajustes → Impresora');
        app(PrinterTransport::class)->send(new PrinterSetting(['connection' => 'network']), 'x');
    }

    // ---- Pantalla de ajustes ----

    public function test_only_admin_can_open_printer_settings(): void
    {
        $this->actingAs($this->user('admin'))->get(route('printer.edit'))->assertOk()->assertSee('Impresora de tickets');
        $this->actingAs($this->user('manager'))->get(route('printer.edit'))->assertForbidden();
        $this->actingAs($this->user('cashier'))->get(route('printer.edit'))->assertForbidden();
    }

    public function test_settings_are_saved_and_validated(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('printer.update'), $this->form())->assertRedirect(route('printer.edit'));
        $this->assertSame(1, PrinterSetting::count());
        $this->assertSame('58', PrinterSetting::current()->paper);

        // Segundo guardado: actualiza la misma fila
        $this->actingAs($admin)->post(route('printer.update'), $this->form(['paper' => '80']));
        $this->assertSame(1, PrinterSetting::count());
        $this->assertSame(48, PrinterSetting::current()->layout()['columns']);

        // Red sin IP, y nombre compartido con caracteres peligrosos
        $this->actingAs($admin)->post(route('printer.update'), $this->form(['connection' => 'network', 'host' => '']))
            ->assertSessionHasErrors('host');
        $this->actingAs($admin)->post(route('printer.update'), $this->form(['connection' => 'windows', 'share_name' => 'A" & del *']))
            ->assertSessionHasErrors('share_name');
        $this->actingAs($admin)->post(route('printer.update'), $this->form(['paper' => 'custom']))
            ->assertSessionHasErrors(['columns', 'dots']);
    }

    public function test_browser_printing_can_be_saved_without_a_direct_connection(): void
    {
        $this->actingAs($this->user('admin'))
            ->post(route('printer.update'), $this->form(['connection' => 'browser', 'device' => '', 'pdf_sheet_mm' => 80]))
            ->assertSessionHasNoErrors();

        $setting = PrinterSetting::current();
        $this->assertFalse($setting->isConfigured());       // la caja abre el PDF
        $this->assertSame(48.0, (float) $setting->printableWidthMm());
        $this->assertSame(80, $setting->pdfSheetMm());
    }

    public function test_test_ticket_is_printed_with_the_unsaved_form_values(): void
    {
        $this->actingAs($this->user('admin'))->post(route('printer.test'), $this->form())->assertSessionHas('status');

        $out = file_get_contents($this->file);
        $this->assertStringContainsString('PRUEBA', $out);
        $this->assertStringContainsString("\x1DV\x01", $out);             // corte
        $this->assertStringContainsString("\x1D(k", $out);                // QR
        $this->assertSame(0, PrinterSetting::count());                    // la prueba no guarda nada
    }

    public function test_test_ticket_reports_connection_errors(): void
    {
        $this->actingAs($this->user('admin'))
            ->post(route('printer.test'), $this->form(['device' => '/ruta/que/no/existe/lp0']))
            ->assertSessionHasErrors('printer');
    }

    // ---- Etiquetas directas ----

    private function product(array $over = []): Product
    {
        $cat = Category::create(['name' => 'Abarrotes']);

        return Product::create($over + [
            'code' => 'P'.random_int(1000, 9999), 'name' => 'Arroz costeño extra 3 kg', 'category_id' => $cat->id,
            'barcode' => '7750000000014', 'sale_price' => 15.9, 'cost_price' => 10, 'igv_affectation' => '10',
        ]);
    }

    public function test_labels_are_printed_one_per_unit_and_cut_each_time(): void
    {
        PrinterSetting::create($this->form());
        $product = $this->product();

        $this->actingAs($this->user('manager'))
            ->postJson(route('labels.print'), ['items' => [['product_id' => $product->id, 'qty' => 3]]])
            ->assertOk()->assertJsonPath('message', 'Se enviaron 3 etiquetas a la ticketera.');

        $out = file_get_contents($this->file);
        $this->assertSame(3, substr_count($out, "\x1DV\x01"));            // un corte por etiqueta
        $this->assertSame(3, substr_count($out, "\x1Dk\x43\x0C775000000001"));
        $this->assertStringContainsString('Arroz coste', $out);
        $this->assertStringContainsString('S/ 15.90', $out);
    }

    public function test_label_fields_can_be_hidden_and_preview_prints_one(): void
    {
        PrinterSetting::create($this->form());
        $product = $this->product();

        $this->actingAs($this->user('admin'))
            ->postJson(route('labels.print'), [
                'preview' => true, 'show_price' => false, 'show_category' => false,
                'items' => [['product_id' => $product->id, 'qty' => 50]],
            ])->assertOk();

        $out = file_get_contents($this->file);
        $this->assertSame(1, substr_count($out, "\x1DV\x01"));
        $this->assertStringNotContainsString('S/ 15.90', $out);
        $this->assertStringNotContainsString('Abarrotes', $out);
    }

    public function test_label_printing_without_configuration_returns_a_clear_error(): void
    {
        $product = $this->product();

        $this->actingAs($this->user('manager'))
            ->postJson(route('labels.print'), ['items' => [['product_id' => $product->id, 'qty' => 1]]])
            ->assertStatus(422)->assertJsonPath('message', 'La impresora aún no está configurada. Ve a Ajustes → Impresora.');
    }

    public function test_cashier_cannot_print_labels(): void
    {
        $product = $this->product();
        $this->actingAs($this->user('cashier'))
            ->postJson(route('labels.print'), ['items' => [['product_id' => $product->id, 'qty' => 1]]])
            ->assertForbidden();
    }

    // ---- Ticketera Bluetooth de la tablet (app RawBT) ----

    public function test_rawbt_keeps_the_bytes_for_the_browser_instead_of_opening_a_port(): void
    {
        $transport = new PrinterTransport();
        $transport->send(new PrinterSetting(['connection' => 'rawbt']), "HOLA\x1DV\x01");

        $this->assertSame(base64_encode("HOLA\x1DV\x01"), $transport->takeDeviceJob());
        $this->assertNull($transport->takeDeviceJob()); // se entrega una sola vez
    }

    public function test_rawbt_test_ticket_and_labels_reach_the_browser(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post(route('printer.update'), $this->form(['connection' => 'rawbt', 'device' => '']))
            ->assertSessionHasNoErrors();
        $this->assertTrue(PrinterSetting::current()->isConfigured());

        $this->actingAs($admin)->post(route('printer.test'), $this->form(['connection' => 'rawbt', 'device' => '']))
            ->assertSessionHas('rawbt', fn ($job) => str_contains(base64_decode($job), 'PRUEBA'));

        $product = Product::create(['code' => 'RB-1', 'name' => 'Coleta RawBT', 'sale_price' => 50, 'cost_price' => 20, 'igv_affectation' => '10']);
        $job = $this->actingAs($admin)->postJson(route('labels.print'), ['items' => [['product_id' => $product->id, 'qty' => 1]], 'show_name' => true])
            ->assertOk()->json('rawbt');
        $this->assertNotEmpty($job);
        $this->assertStringContainsString("\x1DV", base64_decode($job));
    }
}
