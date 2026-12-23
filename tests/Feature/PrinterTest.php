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
        $this->actingAs($this->admin())->get(route('printer.edit'))->assertOk()->assertSee('Impresora de tickets');
        $this->actingAs($this->user('manager'))->get(route('printer.edit'))->assertForbidden();
        $this->actingAs($this->user('cashier'))->get(route('printer.edit'))->assertForbidden();
    }

    public function test_settings_are_saved_and_validated(): void
    {
        $admin = $this->admin();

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
        $this->actingAs($this->admin())
            ->post(route('printer.update'), $this->form(['connection' => 'browser', 'device' => '', 'pdf_sheet_mm' => 80]))
            ->assertSessionHasNoErrors();

        $setting = PrinterSetting::current();
        $this->assertFalse($setting->isConfigured());       // la caja abre el PDF
        $this->assertSame(48.0, (float) $setting->printableWidthMm());
        $this->assertSame(80, $setting->pdfSheetMm());
    }

    public function test_test_ticket_is_printed_with_the_unsaved_form_values(): void
    {
        $this->actingAs($this->admin())->post(route('printer.test'), $this->form())->assertSessionHas('status');

        $out = file_get_contents($this->file);
        $this->assertStringContainsString('PRUEBA', $out);
        $this->assertStringContainsString("\x1DV\x01", $out);             // corte
        $this->assertStringContainsString("\x1D(k", $out);                // QR
        $this->assertSame(0, PrinterSetting::count());                    // la prueba no guarda nada
    }

    public function test_test_ticket_reports_connection_errors(): void
    {
        $this->actingAs($this->admin())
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

        $this->actingAs($this->admin())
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
            ->assertStatus(422)->assertJsonPath('message', 'La impresora de stickers aún no está configurada. Ve a Ajustes → Impresoras.');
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
        $admin = $this->admin();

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

    // ---- Impresora de stickers: TSPL, ZPL, EPL, rollos de varias columnas ----

    private function admin(): User
    {
        return User::where('email', 'admin@test.com')->first() ?? $this->user('admin');
    }

    private function stickerForm(array $over = []): array
    {
        return $over + [
            'purpose' => 'label', 'connection' => 'serial', 'device' => $this->file, 'language' => 'tspl', 'roll' => '76x50',
            'label_width' => 76, 'label_height' => 50, 'label_gap' => 2, 'label_cols' => 1, 'media_type' => 'gap', 'dpi' => 203,
            'density' => 8, 'speed' => 4,
        ];
    }

    private function printSticker(int $qty = 3): string
    {
        $product = Product::firstOrCreate(['code' => 'CC-1'], ['name' => 'Carenado ñandú Edición', 'sale_price' => 1200, 'cost_price' => 500, 'igv_affectation' => '10']);
        $this->actingAs($this->admin())->postJson(route('labels.print'), ['items' => [['product_id' => $product->id, 'qty' => $qty]]])->assertOk();

        return file_get_contents($this->file);
    }

    public function test_tickets_and_stickers_are_two_separate_printers(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('printer.update'), $this->form(['device' => '/tmp/tickets']))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(route('printer.update'), $this->stickerForm())->assertSessionHasNoErrors()
            ->assertRedirect(route('printer.edit', ['tab' => 'label']));

        $this->assertSame(2, PrinterSetting::count());
        $this->assertSame('/tmp/tickets', PrinterSetting::forReceipts()->device);
        $this->assertSame('escpos', PrinterSetting::forReceipts()->language);
        $this->assertSame('tspl', PrinterSetting::forLabels()->language);
        $this->assertSame($this->file, PrinterSetting::forLabels()->device);

        $this->actingAs($admin)->get(route('printer.edit', ['tab' => 'label']))->assertOk()
            ->assertSee('Impresora de stickers')->assertSee('76 × 50 mm')->assertSee('33 × 25 mm, 2 por fila');
    }

    public function test_stickers_use_the_ticket_printer_until_configured(): void
    {
        PrinterSetting::create($this->form());                     // solo la ticketera
        $out = $this->printSticker(1);
        $this->assertStringContainsString("\x1DV", $out);           // ESC/POS, con corte
        $this->assertStringNotContainsString('SIZE', $out);
    }

    public function test_tspl_sticker_printer_prints_the_roll_size(): void
    {
        $this->actingAs($this->admin())->post(route('printer.update'), $this->stickerForm())->assertSessionHasNoErrors();

        $out = $this->printSticker();
        $this->assertStringStartsWith("SIZE 76 mm,50 mm\r\nGAP 2 mm,0 mm", $out);
        $this->assertStringContainsString('nandu', $out);                    // sin tildes: la fuente interna no las tiene
        $this->assertStringNotContainsString('ñandú', $out);
        $this->assertStringContainsString('BARCODE', $out);
        $this->assertStringContainsString('S/ 1,200.00', $out);
        $this->assertStringContainsString("PRINT 1,3\r\n", $out);           // 3 stickers iguales
        $this->assertStringNotContainsString("\x1B@", $out);                  // nada de ESC/POS
    }

    public function test_zpl_and_epl_printers(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('printer.update'), $this->stickerForm(['language' => 'zpl', 'label_width' => 50, 'label_height' => 30, 'media_type' => 'mark']));
        $out = $this->printSticker(2);
        $this->assertStringContainsString('^PW400', $out);                     // 50 mm a 8 puntos por mm
        $this->assertStringContainsString('^LL240', $out);
        $this->assertStringContainsString('^MNM', $out);                       // rollo con marca negra
        $this->assertStringContainsString('ñandú', $out);                      // ZPL sí imprime tildes
        $this->assertStringContainsString('^PQ2', $out);

        file_put_contents($this->file, '');
        $this->actingAs($admin)->post(route('printer.update'), $this->stickerForm(['language' => 'epl', 'label_width' => 40, 'label_height' => 30, 'dpi' => 300]));
        $out = $this->printSticker(1);
        $this->assertStringContainsString("q480\n", $out);                     // 40 mm a 12 puntos por mm
        $this->assertStringContainsString("Q360,24\n", $out);
        $this->assertStringContainsString("P1\n", $out);
    }

    public function test_rolls_with_several_stickers_per_row(): void
    {
        $this->actingAs($this->admin())->post(route('printer.update'), $this->stickerForm([
            'roll' => '33x25x2', 'label_width' => 33, 'label_height' => 25, 'label_cols' => 2, 'label_col_gap' => 2,
        ]))->assertSessionHasNoErrors();

        $out = $this->printSticker(3);                                     // 3 stickers = 2 filas (2 + 1)
        $this->assertStringStartsWith('SIZE 68 mm,25 mm', $out);
        $this->assertSame(2, substr_count($out, 'PRINT 1,1'));
        $this->assertSame(3, substr_count($out, 'BARCODE'));
    }

    public function test_sticker_roll_wider_than_the_printer_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post(route('printer.update'), $this->stickerForm(['label_width' => 50, 'label_cols' => 3, 'label_col_gap' => 2]))
            ->assertSessionHasErrors('label_width');
    }

    public function test_sticker_test_and_receipts(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('printer.test'), $this->stickerForm())->assertSessionHas('status');
        $out = file_get_contents($this->file);
        $this->assertStringContainsString('PRUEBA', $out);
        $this->assertStringContainsString('PRINT 1,1', $out);
        $this->assertSame(0, PrinterSetting::count());                    // la prueba no guarda nada

        // La de stickers nunca imprime comprobantes al cobrar
        $this->actingAs($admin)->post(route('printer.update'), $this->stickerForm(['auto_print_receipt' => 1]));
        $this->assertFalse(PrinterSetting::forLabels()->auto_print_receipt);
    }

    public function test_sticker_cutter_options(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('printer.update'), $this->stickerForm())->assertSessionHasNoErrors();
        $this->assertStringContainsString("SET TEAR ON\r\n", $this->printSticker(1));     // sin cuchilla: listo para arrancar

        file_put_contents($this->file, '');
        $this->actingAs($admin)->post(route('printer.update'), $this->stickerForm(['label_finish' => 'cut']))->assertSessionHasNoErrors();
        $this->assertStringContainsString("SET CUTTER 1\r\n", $this->printSticker(1));    // corta cada sticker

        file_put_contents($this->file, '');
        $this->actingAs($admin)->post(route('printer.update'), $this->stickerForm(['language' => 'zpl', 'label_finish' => 'batch']));
        $out = $this->printSticker(3);
        $this->assertStringContainsString('^MMC', $out);
        $this->assertStringContainsString('^PQ3,3,0,N', $out);                           // un solo corte tras las 3 copias

        $this->actingAs($admin)->post(route('printer.update'), $this->stickerForm(['label_finish' => 'sierra']))
            ->assertSessionHasErrors('label_finish');
    }

    public function test_narrow_roll_centered_in_a_4_inch_printer_and_calibration(): void
    {
        $admin = $this->admin();
        $form = $this->stickerForm(['roll' => '30x20', 'label_width' => 30, 'label_height' => 20, 'media_align' => 'center', 'head_width' => 104]);
        $this->actingAs($admin)->post(route('printer.update'), $form)->assertSessionHasNoErrors();

        // (104 - 30) / 2 = 37 mm corrido a la derecha: el área de impresión llega hasta el borde derecho del sticker
        $out = $this->printSticker(1);
        $this->assertStringStartsWith('SIZE 67 mm,20 mm', $out);
        preg_match_all('/^(?:TEXT|BARCODE) (\d+),/m', $out, $m);
        $this->assertNotEmpty($m[1]);
        $this->assertGreaterThanOrEqual(37 * 8, min(array_map('intval', $m[1])));

        // Calibrar: la impresora mide el sticker y el espacio entre stickers
        file_put_contents($this->file, '');
        $this->actingAs($admin)->post(route('printer.calibrate'), $form)->assertSessionHas('status');
        $this->assertStringContainsString("GAPDETECT\r\n", file_get_contents($this->file));

        $this->actingAs($admin)->post(route('printer.calibrate'), $this->form())->assertSessionHasErrors('printer');
    }

    public function test_small_stickers_use_ean13_keep_the_date_and_reject_codes_that_do_not_fit(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('printer.update'), $this->stickerForm(['roll' => '30x20', 'label_width' => 30, 'label_height' => 20]))
            ->assertSessionHasNoErrors();

        $ean = Product::create(['code' => 'CC-R1', 'barcode' => '2000000000077', 'name' => 'Carenado completo R1 20102015', 'sale_price' => 1500, 'cost_price' => 600, 'igv_affectation' => '10']);
        $this->actingAs($admin)->postJson(route('labels.print'), ['items' => [['product_id' => $ean->id, 'qty' => 1]]])->assertOk();
        $out = file_get_contents($this->file);
        $this->assertStringContainsString('"EAN13"', $out);                  // EAN-13: entra con barras legibles en 30 mm
        $this->assertStringContainsString('"200000000007"', $out);           // 12 dígitos: el verificador lo pone la impresora
        $this->assertMatchesRegularExpression('/BARCODE \d+,\d+,"EAN13",\d+,0,0,2,2,/', $out); // barras de 2 puntos, no de 1
        $this->assertStringContainsString('Impreso:', $out);                // la fecha se mantiene si está marcada
        $this->assertStringContainsString('S/ 1,500.00', $out);

        $long = Product::create(['code' => 'CC-R1-2010-2015-NEGRO', 'name' => 'Carenado R1 negro', 'sale_price' => 1500, 'cost_price' => 600, 'igv_affectation' => '10']);
        $this->actingAs($admin)->postJson(route('labels.print'), ['items' => [['product_id' => $long->id, 'qty' => 1]]])
            ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'muy largo'));
    }
}
