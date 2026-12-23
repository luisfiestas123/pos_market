<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Configuración de una impresora. Hay dos, una por uso:
 *  - receipt: la ticketera de los comprobantes (ESC/POS, papel continuo).
 *  - label:   la impresora de stickers (TSPL, ZPL, EPL) o una ticketera que imprime etiquetas en papel continuo.
 */
class PrinterSetting extends Model
{
    public const PURPOSES = ['receipt' => 'Impresora de tickets', 'label' => 'Impresora de stickers'];

    public const CONNECTIONS = [
        'network' => 'Red (IP del equipo, puerto 9100)',
        'windows' => 'USB: impresora instalada en Windows y compartida',
        'serial' => 'Puerto COM / Bluetooth de la PC / LPT / archivo',
        'rawbt' => 'Bluetooth de la tablet o celular (app RawBT)',
        'browser' => 'Sin conexión directa: imprimir el PDF desde el navegador',
    ];

    /** Solo para la impresora de stickers: usar la misma ticketera de los comprobantes. */
    public const SAME_AS_RECEIPT = 'receipt';

    /** Lenguajes de las impresoras de stickers, con modelos de ejemplo. */
    public const LANGUAGES = [
        'tspl' => ['TSPL', 'Xprinter (XP-360B, 365B, 420B, 460B, 470B), YHD-420B, TSC, Gprinter, HPRT, Beeprt, iDPRT, Munbyn y casi todas las chinas'],
        'zpl' => ['ZPL', 'Zebra (ZD, GK, GC, GX, ZT, ZQ), Honeywell, Datamax, Godex y otras en modo ZPL'],
        'epl' => ['EPL', 'Zebra antiguas (LP 2844, TLP 2844, LP 2824) y equipos en modo EPL'],
        'escpos' => ['Ticketera', 'Una ticketera de papel continuo: cada etiqueta sale como un ticket corto'],
    ];

    /** Tipo de rollo: cómo detecta la impresora dónde empieza cada sticker. */
    public const MEDIA = [
        'gap' => 'Stickers con espacio entre ellos (lo más común)',
        'mark' => 'Con marca negra atrás',
        'continuous' => 'Papel continuo sin separación',
    ];

    /**
     * Rollos de stickers más vendidos: nombre, ancho y alto en mm, stickers por fila y separación entre columnas (mm).
     * La clave se guarda como referencia; las medidas quedan en los campos y se pueden ajustar.
     */
    public const ROLLS = [
        '30x20' => ['30 × 20 mm', 30, 20, 1, 0],
        '32x25' => ['32 × 25 mm', 32, 25, 1, 0],
        '40x25' => ['40 × 25 mm', 40, 25, 1, 0],
        '40x30' => ['40 × 30 mm', 40, 30, 1, 0],
        '50x25' => ['50 × 25 mm', 50, 25, 1, 0],
        '50x30' => ['50 × 30 mm', 50, 30, 1, 0],
        '50x40' => ['50 × 40 mm', 50, 40, 1, 0],
        '57x32' => ['57 × 32 mm', 57, 32, 1, 0],
        '60x40' => ['60 × 40 mm', 60, 40, 1, 0],
        '76x50' => ['76 × 50 mm', 76, 50, 1, 0],
        '80x50' => ['80 × 50 mm', 80, 50, 1, 0],
        '100x50' => ['100 × 50 mm', 100, 50, 1, 0],
        '100x100' => ['100 × 100 mm', 100, 100, 1, 0],
        '100x150' => ['100 × 150 mm (envíos)', 100, 150, 1, 0],
        '33x25x2' => ['33 × 25 mm, 2 por fila', 33, 25, 2, 2],
        '40x30x2' => ['40 × 30 mm, 2 por fila', 40, 30, 2, 2],
        '50x25x2' => ['50 × 25 mm, 2 por fila', 50, 25, 2, 2],
        '30x20x3' => ['30 × 20 mm, 3 por fila', 30, 20, 3, 2],
        '32x25x3' => ['32 × 25 mm, 3 por fila', 32, 25, 3, 2],
        '25x15x4' => ['25 × 15 mm, 4 por fila', 25, 15, 4, 1],
    ];

    /** Qué hace la impresora de stickers al terminar. El corte solo funciona si la impresora trae cuchilla (cutter). */
    public const FINISHES = [
        'tear' => 'Dejar listo para arrancar (sin cuchilla)',
        'cut' => 'Cortar cada sticker (impresora con cuchilla)',
        'batch' => 'Cortar al terminar cada producto (con cuchilla)',
        'peel' => 'Despegar el sticker (con despegador)',
        'none' => 'Nada',
    ];

    /** Dónde queda el rollo dentro de la impresora. */
    public const ALIGNS = [
        'left' => 'Pegado al lado izquierdo',
        'center' => 'Centrado con las guías',
    ];

    /** Ancho que imprime el cabezal: depende del tamaño de la impresora. */
    public const HEADS = [104 => '4 pulgadas (104 mm, la más común)', 72 => '3 pulgadas (72 mm)', 48 => '2 pulgadas (48 mm)'];

    public const DPIS = [203 => '203 dpi (8 puntos por mm, la mayoría)', 300 => '300 dpi (12 puntos por mm)'];

    public const PAPERS = ['58' => '58 mm (32 columnas)', '80' => '80 mm (48 columnas)', 'custom' => 'Personalizado'];

    public const CODEPAGES = [
        'cp858' => 'CP858 (español, recomendado)',
        'cp850' => 'CP850',
        'cp437' => 'CP437',
        'cp1252' => 'Windows-1252',
        'ascii' => 'Sin tildes (si salen símbolos raros)',
    ];

    public const CUTS = ['partial' => 'Corte parcial', 'full' => 'Corte total', 'none' => 'Sin corte'];

    // Ojo: «connection» es también una propiedad interna de Eloquent (la conexión de base de datos).
    // Dentro de esta clase se lee siempre con getAttribute('connection') para obtener el valor de la columna.
    protected $fillable = [
        'purpose', 'connection', 'host', 'port', 'share_name', 'device', 'baud', 'paper', 'columns', 'dots',
        'codepage', 'cut_mode', 'feed_before_cut', 'copies', 'auto_print_receipt', 'pdf_sheet_mm',
        'language', 'roll', 'label_width', 'label_height', 'label_gap', 'label_cols', 'label_col_gap', 'media_type',
        'dpi', 'density', 'speed', 'offset_x', 'offset_y', 'label_rotate', 'label_finish', 'media_align', 'head_width',
    ];

    protected $casts = ['auto_print_receipt' => 'boolean', 'label_rotate' => 'boolean'];

    public const DEFAULTS = [
        'connection' => 'network', 'port' => 9100, 'baud' => 9600, 'paper' => '80', 'columns' => 48, 'dots' => 576,
        'codepage' => 'cp858', 'cut_mode' => 'partial', 'feed_before_cut' => 3, 'copies' => 1, 'auto_print_receipt' => false,
        'pdf_sheet_mm' => 210, 'language' => 'escpos', 'roll' => '50x30', 'label_width' => 50, 'label_height' => 30, 'label_gap' => 2,
        'label_cols' => 1, 'label_col_gap' => 0, 'media_type' => 'gap', 'dpi' => 203, 'density' => 8, 'speed' => 4,
        'offset_x' => 0, 'offset_y' => 0, 'label_rotate' => false, 'label_finish' => 'tear', 'media_align' => 'left', 'head_width' => 104,
    ];

    /** La impresora de los comprobantes (si no se configuró, valores por defecto). */
    public static function forReceipts(): self
    {
        return static::query()->where('purpose', 'receipt')->first() ?? new static(['purpose' => 'receipt'] + self::DEFAULTS);
    }

    /** Lo guardado para la impresora de stickers, sin resolver «la misma de tickets». */
    public static function labelProfile(): self
    {
        return static::query()->where('purpose', 'label')->first()
            ?? new static(['purpose' => 'label', 'connection' => self::SAME_AS_RECEIPT, 'language' => 'tspl'] + self::DEFAULTS);
    }

    /** La impresora que imprime los stickers: la propia o, si así se eligió, la ticketera de los comprobantes. */
    public static function forLabels(): self
    {
        $profile = static::labelProfile();

        return $profile->getAttribute('connection') === self::SAME_AS_RECEIPT ? static::forReceipts() : $profile;
    }

    /** Compatibilidad: la impresora de comprobantes. */
    public static function current(): self
    {
        return static::forReceipts();
    }

    /** Columnas y puntos reales según el papel elegido (ticketera). */
    public function layout(): array
    {
        return match ($this->paper) {
            '58' => ['columns' => 32, 'dots' => 384],
            '80' => ['columns' => 48, 'dots' => 576],
            default => ['columns' => (int) $this->columns ?: 48, 'dots' => (int) $this->dots ?: 576],
        };
    }

    /** Ancho imprimible en mm: las ticketeras trabajan a 8 puntos por mm (80 mm imprime 72; 58 mm imprime 48). */
    public function printableWidthMm(): float
    {
        return $this->layout()['dots'] / 8;
    }

    /** Largo de la hoja elegida en Windows para imprimir el ticket en PDF. */
    public function pdfSheetMm(): int
    {
        return (int) $this->pdf_sheet_mm ?: 210;
    }

    /** Impresora de stickers con lenguaje propio (TSPL, ZPL o EPL): no imprime comprobantes. */
    public function isLabelPrinter(): bool
    {
        return in_array($this->language, ['tspl', 'zpl', 'epl'], true);
    }

    public function isConfigured(): bool
    {
        return match ($this->getAttribute('connection')) {
            'network' => filled($this->host),
            'windows' => filled($this->share_name),
            'serial' => filled($this->device),
            'rawbt' => true,
            default => false,
        };
    }

    /** Texto corto para mostrar a dónde se imprime. */
    public function destination(): string
    {
        return match ($this->getAttribute('connection')) {
            'network' => "{$this->host}:{$this->port}",
            'windows' => (string) $this->share_name,
            'serial' => (string) $this->device,
            'rawbt' => 'App RawBT del equipo que imprime',
            default => '—',
        };
    }
}
