<?php

namespace App\Services;

use App\Models\Product;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Validation\ValidationException;
use Picqer\Barcode\BarcodeGeneratorSVG;

/**
 * Genera el PDF de etiquetas con código de barras.
 *  - roll:    rollo de etiquetas adhesivas. Cada fila de etiquetas es una página del tamaño exacto de la etiqueta.
 *  - sheet:   hoja A4 con etiquetas autoadhesivas en cuadrícula (columnas x filas, márgenes y separaciones).
 *  - thermal: ticketera térmica (58 u 80 mm). Cada etiqueta es un ticket independiente, de una sola columna
 *             y con el largo justo para lo que lleva.
 */
class LabelPdf
{
    public const MAX_LABELS = 1000;

    private const MM_PER_PT = 0.3528;

    /** Alto (mm) de cada bloque del ticket térmico. Se usa para calcular el largo del ticket y para dibujarlo. */
    public const THERMAL = [
        'margins' => 5.0,  // aire arriba y abajo: el corte del papel no debe tocar el contenido
        'store' => 4.4,
        'datetime' => 3.6,
        'name' => 11.5,    // hasta dos líneas de 10 pt (con holgura para que no se corte la segunda)
        'category' => 5.5,    // una línea de 10 pt con aire debajo, para que no toque las barras
        'bar' => 14.0,
        'code' => 4.0,
        'price' => 7.2,
    ];

    /**
     * @param  array<int,array{product:Product,qty:int}>  $items
     * @param  array<string,mixed>  $opt  media (roll|sheet|thermal), w, h (mm), cols, rows, gap_x, gap_y, margin_x, margin_y, show_*
     * @param  array{store?:string,printed_at?:string}  $meta  nombre de la tienda y fecha/hora de impresión que llevan las etiquetas
     */
    public function render(array $items, array $opt, array $meta = []): \Barryvdh\DomPDF\PDF
    {
        $total = array_sum(array_map(fn ($i) => $i['qty'], $items));
        if ($total > self::MAX_LABELS) {
            throw ValidationException::withMessages(['items' => "Son demasiadas etiquetas ({$total}). El máximo por impresión es ".self::MAX_LABELS.'.']);
        }

        $meta += ['store' => '', 'printed_at' => now()->format('d/m/Y H:i')];

        $media = in_array($opt['media'] ?? 'roll', ['roll', 'sheet', 'thermal'], true) ? $opt['media'] : 'roll';
        $w = (float) $opt['w'];
        $h = (float) ($opt['h'] ?? 30);
        $cols = max(1, (int) ($opt['cols'] ?? 1));
        $gx = (float) ($opt['gap_x'] ?? 0);
        $gy = (float) ($opt['gap_y'] ?? 0);
        $mx = $my = 0.0;
        $rows = 1;

        // ---- Geometría de la página y tamaños internos ----
        if ($media === 'thermal') {
            $cols = 1;
            $gx = $gy = 0.0;
            $h = self::thermalHeight($opt);
            // Si el ticket es más ancho que largo, Chrome/Opera lo imprimen en horizontal y el driver de la
            // ticketera lo gira 90°. Se alarga la página (queda en blanco abajo) para que siempre sea vertical.
            // La página mide lo mismo que el papel (58 u 80 mm), igual que el ticket de venta, así el driver
            // no escala ni recorta; el contenido (ancho imprimible $w) queda centrado.
            $pageW = (float) ($opt['paper_width'] ?? ($w > 50 ? 80 : 58));
            if (($opt['force_portrait'] ?? true) && $h <= $pageW) {
                $h = round($pageW + 1.0, 1);
            }
            $paper = [0, 0, $pageW / 25.4 * 72, $h / 25.4 * 72]; // en puntos
            $cfg = $this->thermalLayout($w, $opt);
        } else {
            if ($media === 'roll') {
                $paper = [0, 0, (($cols * $w) + (($cols - 1) * $gx)) / 25.4 * 72, $h / 25.4 * 72];
            } else {
                $rows = max(1, (int) ($opt['rows'] ?? 1));
                $mx = (float) ($opt['margin_x'] ?? 0);
                $my = (float) ($opt['margin_y'] ?? 0);

                $needW = $cols * $w + ($cols - 1) * $gx + 2 * $mx;
                $needH = $rows * $h + ($rows - 1) * $gy + 2 * $my;
                if ($needW > 210.5 || $needH > 297.5) {
                    throw ValidationException::withMessages(['layout' => sprintf(
                        'Las medidas no caben en una hoja A4: necesitan %.1f x %.1f mm y la hoja mide 210 x 297 mm.', $needW, $needH,
                    )]);
                }
                $paper = 'a4';
            }
            $cfg = $this->layout($w, $h, $opt);
        }

        // ---- Etiquetas (una por unidad pedida) ----
        $generator = new BarcodeGeneratorSVG();
        $labels = [];
        foreach ($items as $item) {
            $label = self::labelFor($item['product'], $cfg, $meta, $generator);
            for ($i = 0; $i < $item['qty']; $i++) {
                $labels[] = $label;
            }
        }

        if ($media === 'thermal') {
            return Pdf::loadView('labels.thermal', ['labels' => $labels, 'cfg' => $cfg, 'sz' => self::THERMAL, 'w' => $w, 'pw' => $pageW, 'h' => $h])
                ->setPaper($paper);
        }

        $pages = self::paginate($labels, $cols, $rows);

        return Pdf::loadView('labels.pdf', compact('pages', 'cfg', 'w', 'h', 'gx', 'gy', 'mx', 'my', 'cols', 'media'))
            ->setPaper($paper);
    }

    /**
     * Los datos que se imprimen en la etiqueta de un producto.
     *
     * @param  array<string,mixed>  $cfg  usa name_chars (y store_chars si existe) para cortar los textos largos
     * @param  array{store?:string,printed_at?:string}  $meta
     * @return array<string,string>
     */
    public static function labelFor(Product $p, array $cfg, array $meta, BarcodeGeneratorSVG $generator): array
    {
        [$value, $type] = self::barcodeFor($p);
        $category = mb_strimwidth((string) ($p->category?->name ?? ''), 0, $cfg['category_chars'] ?? 30, '…');
        // En repuestos, el tipo ya va en el nombre: esa línea lleva la marca y el modelo de la moto
        $moto = config('casamarket.parts_catalog') ? mb_strimwidth($p->motorcycleLine(), 0, ($cfg['category_chars'] ?? 30) + 2, '…') : '';

        return [
            'detail' => $moto !== '' ? $moto : $category,
            'detail_title' => $moto !== '' ? 'Moto' : 'Categoría',
            'store' => mb_strimwidth((string) ($meta['store'] ?? ''), 0, $cfg['store_chars'] ?? 40, '…'),
            'printed_at' => (string) ($meta['printed_at'] ?? now()->format('d/m/Y H:i')),
            'name' => mb_strimwidth((string) $p->name, 0, $cfg['name_chars'], '…'),
            'category' => $category,
            'value' => $value,
            'svg' => base64_encode($generator->getBarcode($value, $type, 2, 60)),
            'price' => (float) $p->sale_price > 0
                ? 'S/ '.number_format((float) $p->sale_price, 2).($p->allowsDecimalQuantity() ? ' /kg' : '')
                : '—',
        ];
    }

    /**
     * Largo (mm) del ticket de la ticketera según lo que se imprima: el papel térmico es continuo,
     * así que cada ticket mide justo lo necesario.
     */
    public static function thermalHeight(array $opt): float
    {
        $sz = self::THERMAL;
        $h = $sz['margins'] + $sz['bar'];

        foreach (['store' => 'show_store', 'datetime' => 'show_datetime', 'name' => 'show_name', 'category' => 'show_category', 'code' => 'show_code', 'price' => 'show_price'] as $block => $flag) {
            if ((bool) ($opt[$flag] ?? true)) {
                $h += $sz[$block];
            }
        }

        return round($h, 1);
    }

    /**
     * Reparte las etiquetas en páginas, y cada página en filas de $cols etiquetas.
     * Las posiciones vacías de la última fila quedan en null.
     *
     * @param  array<int,array<string,mixed>>  $labels
     * @return array<int,array<int,array<int,array<string,mixed>|null>>>
     */
    public static function paginate(array $labels, int $cols, int $rows): array
    {
        return array_map(
            fn (array $chunk) => array_map(fn (array $row) => array_pad($row, $cols, null), array_chunk($chunk, $cols)),
            array_chunk($labels, $cols * $rows),
        );
    }

    /**
     * Qué se imprime como código de barras: el código de barras del producto si es un EAN/UPC válido
     * (el lector lo reconoce en cualquier tienda), o Code 128 en cualquier otro caso.
     * Sin código de barras se usa el código interno del producto.
     *
     * @return array{0:string,1:string,2:bool} valor, tipo y si se usó el código interno por falta de código de barras
     */
    public static function barcodeFor(Product $p): array
    {
        $barcode = trim((string) $p->barcode);

        if ($barcode !== '' && self::validGtin($barcode)) {
            $type = match (strlen($barcode)) {
                13 => BarcodeGeneratorSVG::TYPE_EAN_13,
                8 => BarcodeGeneratorSVG::TYPE_EAN_8,
                12 => BarcodeGeneratorSVG::TYPE_UPC_A,
                default => BarcodeGeneratorSVG::TYPE_CODE_128,
            };

            return [$barcode, $type, false];
        }

        $value = $barcode !== '' ? $barcode : trim((string) $p->code);
        if ($value === '' || ! preg_match('/^[\x20-\x7E]+$/', $value)) {
            throw ValidationException::withMessages(['items' => "«{$p->name}» no tiene un código que se pueda imprimir como código de barras."]);
        }

        return [$value, BarcodeGeneratorSVG::TYPE_CODE_128, $barcode === ''];
    }

    /** Valida el dígito verificador GS1 (EAN-8, UPC-A, EAN-13, ITF-14). */
    public static function validGtin(string $code): bool
    {
        if (! preg_match('/^(\d{8}|\d{12,14})$/', $code)) {
            return false;
        }

        $digits = array_map('intval', str_split($code));
        $check = array_pop($digits);
        $sum = 0;
        foreach (array_reverse($digits) as $i => $d) {
            $sum += $d * ($i % 2 === 0 ? 3 : 1);
        }

        return ((10 - $sum % 10) % 10) === $check;
    }

    /**
     * Rollo y hoja: reparte el alto de la etiqueta entre los bloques activos
     * y calcula los tamaños de letra para que todo quepa.
     *
     * @return array<string,mixed>
     */
    private function layout(float $w, float $h, array $opt): array
    {
        $flags = [
            'show_store' => (bool) ($opt['show_store'] ?? false),
            'show_datetime' => (bool) ($opt['show_datetime'] ?? false),
            'show_name' => (bool) ($opt['show_name'] ?? true),
            'show_category' => (bool) ($opt['show_category'] ?? false),
            'show_code' => (bool) ($opt['show_code'] ?? true),
            'show_price' => (bool) ($opt['show_price'] ?? true),
        ];

        $innerW = $w - 2.0;
        $innerH = $h - 1.6;

        $weights = array_filter([
            'store' => $flags['show_store'] ? 1.0 : 0,
            'dt' => $flags['show_datetime'] ? 1.0 : 0,
            'name' => $flags['show_name'] ? 3.0 : 0,
            'cat' => $flags['show_category'] ? 1.0 : 0,
            'bar' => 5.0,
            'code' => $flags['show_code'] ? 1.5 : 0,
            'price' => $flags['show_price'] ? 2.5 : 0,
        ]);
        $sum = array_sum($weights);
        $hs = array_map(fn ($weight) => round($innerH * $weight / $sum, 2), $weights);
        $unit = $innerH / $sum;

        $cfg = $flags + [
            'h_store' => $hs['store'] ?? 0, 'h_dt' => $hs['dt'] ?? 0, 'h_name' => $hs['name'] ?? 0, 'h_cat' => $hs['cat'] ?? 0,
            'h_bar' => $hs['bar'], 'h_code' => $hs['code'] ?? 0, 'h_price' => $hs['price'] ?? 0,
            'fs_small' => round(min(8, max(4.5, $unit / self::MM_PER_PT / 1.25)), 1),
            'fs_name' => round(min(11, max(4.5, ($hs['name'] ?? 0) / self::MM_PER_PT / 2.3)), 1),
            'fs_code' => round(min(9, max(4.5, ($hs['code'] ?? 0) / self::MM_PER_PT / 1.25)), 1),
            'fs_price' => round(min(18, max(6, ($hs['price'] ?? 0) / self::MM_PER_PT / 1.25)), 1),
            'bar_w' => round($innerW * 0.92, 2),
            'bar_h' => round($hs['bar'] * 0.9, 2),
        ];
        // El nombre ocupa hasta dos líneas: se corta lo que no quepa
        $cfg['name_chars'] = max(6, (int) floor($innerW / ($cfg['fs_name'] * self::MM_PER_PT * 0.55))) * 2;
        $cfg['store_chars'] = max(6, (int) floor($innerW / ($cfg['fs_small'] * self::MM_PER_PT * 0.6)));

        return $cfg;
    }

    /**
     * Ticketera: tamaños de letra fijos (el ticket mide lo que necesite) y barras de buen tamaño.
     *
     * @return array<string,mixed>
     */
    private function thermalLayout(float $w, array $opt): array
    {
        $innerW = $w - 4.0;

        return [
            'show_store' => (bool) ($opt['show_store'] ?? true),
            'show_datetime' => (bool) ($opt['show_datetime'] ?? true),
            'show_name' => (bool) ($opt['show_name'] ?? true),
            'show_category' => (bool) ($opt['show_category'] ?? true),
            'show_code' => (bool) ($opt['show_code'] ?? true),
            'show_price' => (bool) ($opt['show_price'] ?? true),
            'show_border' => (bool) ($opt['show_border'] ?? true),
            'bar_w' => round($innerW * 0.8, 1),
            'bar_h' => round(self::THERMAL['bar'] * 0.9, 1),
            // El nombre ocupa hasta dos líneas de 10 pt en negrita (ancho medio ~0,7 em); se descuentan
            // 3 caracteres por el corte de palabras, para que nunca pase de dos líneas
            'name_chars' => max(8, (int) floor($innerW / (10 * self::MM_PER_PT * 0.7)) * 2 - 3),
            'store_chars' => max(8, (int) floor($innerW / (10 * self::MM_PER_PT * 0.6))),
            // La categoría (o marca) va en una sola línea de 10 pt; se descuentan 7 caracteres por «Categoría: »
            'category_chars' => max(6, (int) floor($innerW / (10 * self::MM_PER_PT * 0.65)) - 8),
        ];
    }
}