<?php

namespace App\Services\Printing;

use App\Models\PrinterSetting;
use App\Models\Product;
use App\Models\Sale;
use App\Services\ReceiptService;
use App\Support\AmountInWords;
use App\Services\LabelPdf;
use Picqer\Barcode\BarcodeGeneratorSVG;

/** Arma los tickets y los stickers y los manda a la impresora que corresponde (Ajustes → Impresoras). */
class ThermalPrinter
{
    public function __construct(private readonly PrinterTransport $transport)
    {
    }

    /** La impresora de los comprobantes. */
    public function settings(): PrinterSetting
    {
        return PrinterSetting::forReceipts();
    }

    public function builder(?PrinterSetting $s = null): EscPos
    {
        $s ??= $this->settings();
        $layout = $s->layout();

        return (new EscPos($layout['columns'], $layout['dots'], $s->codepage ?: 'cp858'))->init();
    }

    public function send(string $bytes, ?PrinterSetting $s = null): void
    {
        $this->transport->send($s ?? $this->settings(), $bytes);
    }

    /** Con la conexión RawBT: lo que el navegador debe pasarle a la app (base64), o null si ya se imprimió desde el servidor. */
    public function deviceJob(): ?string
    {
        return $this->transport->takeDeviceJob();
    }

    /**
     * Stickers para una impresora de etiquetas (TSPL, ZPL o EPL), con el rollo configurado.
     *
     * @param  array<int,array{product:Product,qty:int}>  $items
     */
    private function stickerBytes(PrinterSetting $s, array $items, array $flags, array $meta, BarcodeGeneratorSVG $generator): string
    {
        $cfg = ['name_chars' => 160, 'category_chars' => 80, 'store_chars' => 80];
        $rows = [];
        foreach ($items as $item) {
            [$value, $type] = LabelPdf::barcodeFor($item['product']);
            $rows[] = [
                'label' => LabelPdf::labelFor($item['product'], $cfg, $meta, $generator), 'value' => $value, 'qty' => $item['qty'],
                'type' => $type === BarcodeGeneratorSVG::TYPE_EAN_13 ? 'ean13' : 'code128',
            ];
        }

        return LabelLayout::render(LabelScript::for($s), $rows, $flags);
    }

    /** La impresora de stickers mide sola el sticker y el espacio entre stickers (avanza unos cuantos). */
    public function calibrate(PrinterSetting $s): void
    {
        if (! $s->isLabelPrinter()) {
            throw new PrinterException('La calibración es para impresoras de stickers (TSPL, ZPL o EPL).');
        }

        $this->send(LabelScript::for($s)->calibrate()->get(), $s);
    }

    /** Ticket de prueba: comprueba conexión, tildes, código de barras y QR. */
    public function printTest(?PrinterSetting $s = null, string $store = 'CaserIA'): void
    {
        $s ??= $this->settings();
        if ($s->isLabelPrinter()) {
            $script = LabelScript::for($s);
            $sample = [
                'label' => [
                    'store' => $store, 'printed_at' => now()->format('d/m/Y H:i'), 'name' => 'PRUEBA DE STICKER',
                    'detail_title' => 'Rollo', 'detail' => sprintf('%s x %s mm %s', $s->label_width + 0, $s->label_height + 0, strtoupper((string) $s->language)),
                    'price' => 'S/ 12.50',
                ],
                'value' => '2000000000015', // EAN-13 de prueba (el código más compacto, el que usan los productos)
                'type' => 'ean13',
                'qty' => $script->cols(), // una fila completa
            ];
            $this->send(LabelLayout::render($script, [$sample], []), $s);

            return;
        }
        $p = $this->builder($s);
        $cols = $p->columns();

        $p->align('center')->bold()->size(2, 2)->line('PRUEBA')->size(1, 1)->bold(false)
            ->line($store)
            ->line(now()->format('d/m/Y H:i'))
            ->rule()
            ->align('left')
            ->line('Papel: '.($s->paper === 'custom' ? 'personalizado' : $s->paper.' mm').' · '.$cols.' columnas')
            ->line('Conexión: '.$s->destination())
            ->line('Tildes: á é í ó ú ñ Ñ ¿? ¡! S/ 1,234.50')
            ->rule()
            ->align('center')
            ->line('Código EAN-13')
            ->barcode('775000000001', 'ean13')
            ->feed(1)
            ->line('Código 128')
            ->barcode('PRUEBA-01', 'code128')
            ->feed(1)
            ->line('Código QR')
            ->qr('https://example.com/prueba', 5)
            ->feed(1)
            ->line('Si lees esto completo y centrado,')
            ->line('la impresora está lista.')
            ->cut($s->cut_mode ?: 'partial', (int) $s->feed_before_cut);

        $this->send($p->get(), $s);
    }

    /**
     * Imprime el comprobante de una venta (ticket, boleta o factura) con el mismo contenido que el PDF de 80 mm.
     *
     * @return int cantidad de copias impresas
     */
    public function printReceipt(Sale $sale): int
    {
        $s = $this->settings();
        if (! $s->isConfigured()) {
            throw new PrinterException('La impresora de tickets aún no está configurada. Ve a Ajustes → Impresoras.');
        }
        if ($s->isLabelPrinter()) {
            throw new PrinterException('La impresora configurada es de stickers y no imprime comprobantes. Abre el comprobante en PDF.');
        }

        $sale->loadMissing('items', 'payments', 'customer', 'branch.company', 'user');
        $one = $this->receiptBytes($sale, $s);
        $copies = max(1, min(5, (int) $s->copies));

        $this->send(str_repeat($one, $copies), $s);

        return $copies;
    }

    /** Los bytes de un comprobante (una copia). */
    public function receiptBytes(Sale $sale, ?PrinterSetting $s = null): string
    {
        $s ??= $this->settings();
        $company = $sale->branch->company;
        $customer = $sale->customer;
        $cols = $this->builder($s)->columns();
        $p = $this->builder($s);

        $money = fn ($n) => number_format((float) $n, 2);
        $docTypes = ['1' => 'DNI', '4' => 'C.E.', '6' => 'RUC', '7' => 'PAS'];

        // Encabezado
        $p->align('center')->bold();
        $name = (string) ($company->trade_name ?: $company->legal_name);
        if (mb_strlen($name) * 2 <= $cols) {
            $p->size(2, 2)->line($name)->size(1, 1);
        } else {
            foreach (EscPos::wrap($name, $cols) as $l) {
                $p->size(1, 2)->line($l)->size(1, 1);
            }
        }
        $p->bold(false);
        if ($company->legal_name && $company->legal_name !== $name) {
            foreach (EscPos::wrap((string) $company->legal_name, $cols) as $l) {
                $p->line($l);
            }
        }
        $p->line('RUC '.$company->ruc);
        foreach (EscPos::wrap((string) $company->address, $cols) as $l) {
            $p->line($l);
        }
        if ($company->phone) {
            $p->line('Tel: '.$company->phone);
        }
        $p->rule()
            ->bold()->line(mb_strtoupper($sale->document_type->label()))->size(1, 2)->line($sale->full_number)->size(1, 1)->bold(false);
        if (! $sale->document_type->requiresSunat()) {
            foreach (EscPos::wrap('(Documento interno, no válido como comprobante de pago)', $cols) as $l) {
                $p->small()->line($l)->small(false);
            }
        }

        // Datos de la venta
        $p->rule()->align('left')
            ->line('Fecha: '.$sale->issue_date->format('d/m/Y').' '.substr((string) $sale->issue_time, 0, 5));
        foreach (EscPos::wrap('Cliente: '.$customer->name, $cols) as $l) {
            $p->line($l);
        }
        if ($customer->doc_number) {
            $p->line(($docTypes[$customer->doc_type] ?? 'Doc').': '.$customer->doc_number);
        }
        $p->line('Cajero: '.$sale->user->name)->rule();

        // Productos
        foreach ($sale->items as $i) {
            foreach (EscPos::wrap((string) $i->description, $cols) as $l) {
                $p->line($l);
            }
            $qty = $i->unit_code === 'KGM' ? number_format($i->quantity, 3).' kg' : (string) ($i->quantity + 0);
            $lineTotal = $sale->discount_amount > 0 ? round($i->quantity * $i->unit_price, 2) : $i->total;
            $p->twoCols($qty.' x '.$money($i->unit_price), $money($lineTotal));
        }
        $p->rule();

        // Totales
        if ($sale->discount_amount > 0) {
            $p->twoCols('Subtotal', $money($sale->subtotal_before_discount))
                ->twoCols('Descuento', '- '.$money($sale->discount_amount));
        }
        if ($sale->document_type->requiresSunat()) {
            if ($sale->taxable_amount > 0) {
                $p->twoCols('Op. gravadas', $money($sale->taxable_amount));
            }
            if ($sale->exonerated_amount > 0) {
                $p->twoCols('Op. exoneradas', $money($sale->exonerated_amount));
            }
            if ($sale->unaffected_amount > 0) {
                $p->twoCols('Op. inafectas', $money($sale->unaffected_amount));
            }
            $p->twoCols('IGV', $money($sale->igv_amount));
        }
        $p->bold()->size(1, 2)->twoCols('TOTAL S/', $money($sale->total))->size(1, 1)->bold(false);

        $methods = ['cash' => 'efectivo', 'card' => 'tarjeta', 'yape' => 'Yape', 'plin' => 'Plin', 'transfer' => 'transferencia', 'other' => 'otro'];
        foreach ($sale->paymentLinesForReceipt() as $line) {
            $label = $line['method'] === 'cash' && $sale->change_amount > 0 ? 'Efectivo recibido' : 'Pago '.($methods[$line['method']] ?? $line['method']);
            $p->twoCols($label, $money($line['amount']));
        }
        if ($sale->change_amount > 0) {
            $p->bold()->twoCols('Vuelto', $money($sale->change_amount))->bold(false);
        }

        // Pie
        $p->rule();
        foreach (EscPos::wrap(AmountInWords::soles((float) $sale->total), $cols) as $l) {
            $p->small()->line($l)->small(false);
        }

        $qr = app(ReceiptService::class)->qrContent($sale);
        $p->align('center');
        if ($qr !== null) {
            $p->feed(1)->qr($qr, 5)->feed(1);
            if ($sale->hash) {
                $p->small()->line('Hash: '.$sale->hash)->small(false);
            }
            foreach (EscPos::wrap('Representación impresa. Consulte en sunat.gob.pe', $cols) as $l) {
                $p->small()->line($l)->small(false);
            }
        }
        $p->feed(1)->line('¡Gracias por su compra!');
        if ($sale->status === 'voided') {
            $p->bold()->size(2, 2)->line('ANULADO')->size(1, 1)->bold(false);
        }

        return $p->cut($s->cut_mode ?: 'partial', (int) $s->feed_before_cut)->get();
    }

    /**
     * Imprime una etiqueta por unidad pedida; cada una se corta aparte.
     *
     * @param  array<int,array{product:Product,qty:int}>  $items
     * @param  array<string,mixed>  $opt  show_store, show_datetime, show_name, show_category, show_code, show_price
     * @param  array{store?:string,printed_at?:string}  $meta
     * @return int cantidad de etiquetas impresas
     */
    public function printLabels(array $items, array $opt, array $meta = []): int
    {
        $s = PrinterSetting::forLabels();
        if (! $s->isConfigured()) {
            throw new PrinterException($s->getAttribute('connection') === 'browser'
                ? 'La impresora de stickers está configurada para imprimir desde el navegador: usa «Generar PDF».'
                : 'La impresora de stickers aún no está configurada. Ve a Ajustes → Impresoras.');
        }

        $total = array_sum(array_map(fn ($i) => $i['qty'], $items));
        if ($total > LabelPdf::MAX_LABELS) {
            throw new PrinterException("Son demasiadas etiquetas ({$total}). El máximo por impresión es ".LabelPdf::MAX_LABELS.'.');
        }

        $flag = fn (string $k) => (bool) ($opt[$k] ?? true);
        $meta += ['store' => '', 'printed_at' => now()->format('d/m/Y H:i')];
        $generator = new BarcodeGeneratorSVG();

        if ($s->isLabelPrinter()) {
            $flags = array_map(fn ($k) => $flag($k), array_combine($keys = ['show_store', 'show_datetime', 'show_name', 'show_category', 'show_code', 'show_price'], $keys));
            $this->send($this->stickerBytes($s, $items, $flags, $meta, $generator), $s);

            return $total;
        }
        $cols = $this->builder($s)->columns();

        $bytes = '';
        foreach ($items as $item) {
            $product = $item['product'];
            $cfg = ['name_chars' => $cols * 2 - 3, 'category_chars' => max(6, $cols - 12), 'store_chars' => $cols];
            $label = LabelPdf::labelFor($product, $cfg, $meta, $generator);
            [$value, $type] = LabelPdf::barcodeFor($product);
            $kind = match ($type) {
                BarcodeGeneratorSVG::TYPE_EAN_13 => 'ean13',
                BarcodeGeneratorSVG::TYPE_EAN_8 => 'ean8',
                BarcodeGeneratorSVG::TYPE_UPC_A => 'upca',
                default => 'code128',
            };

            $p = $this->builder($s)->align('center');
            if ($flag('show_store') && $label['store'] !== '') {
                $p->bold()->line($label['store'])->bold(false);
            }
            if ($flag('show_datetime')) {
                $p->small()->line('Impreso: '.$label['printed_at'])->small(false);
            }
            if ($flag('show_name')) {
                // Nombre en negrita y de doble alto, hasta dos líneas
                $p->bold()->size(1, 2);
                foreach (array_slice(EscPos::wrap($label['name'], $cols), 0, 2) as $l) {
                    $p->line($l);
                }
                $p->size(1, 1)->bold(false);
            }
            if ($flag('show_category') && $label['detail'] !== '') {
                $p->bold()->line($label['detail_title'].': '.$label['detail'])->bold(false);
            }
            $p->feed(1)->barcode($value, $kind, 80, $flag('show_code'));
            if ($flag('show_price')) {
                $p->feed(1)->bold()->size(2, 2)->line($label['price'])->size(1, 1)->bold(false);
            }
            $p->cut($s->cut_mode ?: 'partial', (int) $s->feed_before_cut);
            $one = $p->get();

            $bytes .= str_repeat($one, $item['qty']);
        }

        $this->send($bytes, $s);

        return $total;
    }
}