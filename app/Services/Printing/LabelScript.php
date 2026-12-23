<?php

namespace App\Services\Printing;

use App\Models\PrinterSetting;

/**
 * Base de los lenguajes de impresoras de stickers (TSPL, ZPL, EPL).
 * Trabaja en puntos de la impresora: 8 por mm a 203 dpi y 12 por mm a 300 dpi.
 * El diseño de cada sticker lo arma LabelLayout; aquí solo se traduce a comandos.
 */
abstract class LabelScript
{
    protected string $out = '';

    public function __construct(protected readonly PrinterSetting $s)
    {
    }

    public static function for(PrinterSetting $s): self
    {
        return match ($s->language) {
            'zpl' => new Zpl($s),
            'epl' => new Epl($s),
            default => new Tspl($s),
        };
    }

    /** Puntos por milímetro. */
    public function dpm(): int
    {
        return (int) $this->s->dpi === 300 ? 12 : 8;
    }

    public function dots(float $mm): int
    {
        return (int) round($mm * $this->dpm());
    }

    public function widthMm(): float
    {
        return max(10.0, (float) ($this->s->label_width ?: 50));
    }

    public function heightMm(): float
    {
        return max(10.0, (float) ($this->s->label_height ?: 30));
    }

    public function gapMm(): float
    {
        return max(0.0, (float) ($this->s->label_gap ?? 2));
    }

    public function cols(): int
    {
        return max(1, min(4, (int) ($this->s->label_cols ?: 1)));
    }

    public function colGapMm(): float
    {
        return max(0.0, (float) ($this->s->label_col_gap ?? 0));
    }

    /** Ancho total del rollo impreso: todas las columnas y sus separaciones. */
    public function pageWidthMm(): float
    {
        return $this->cols() * $this->widthMm() + ($this->cols() - 1) * $this->colGapMm();
    }

    /** Corrección de posición en mm (puede ser negativa) para un sticker que sale corrido. */
    public function offsetXmm(): float
    {
        return $this->alignMm() + max(-50.0, min(50.0, (float) ($this->s->offset_x ?? 0)));
    }

    public function offsetYmm(): float
    {
        return max(-20.0, min(20.0, (float) ($this->s->offset_y ?? 0)));
    }

    /**
     * Con el rollo centrado, la impresora igual empieza a imprimir desde el borde izquierdo del cabezal:
     * hay que correr todo la mitad de lo que sobra a los lados.
     */
    public function alignMm(): float
    {
        if ($this->s->media_align !== 'center') {
            return 0.0;
        }
        $head = (float) ($this->s->head_width ?: 104);

        return max(0.0, ($head - $this->pageWidthMm()) / 2);
    }

    /** Ancho del área de impresión: el rollo más lo que se corrió a la derecha (si no, lo corrido se recorta). */
    public function printWidthMm(): float
    {
        return $this->pageWidthMm() + max(0.0, $this->offsetXmm());
    }

    /** Comandos para que la impresora mida sola el sticker y el espacio entre stickers. */
    abstract public function calibrate(): static;

    public function density(): int
    {
        return max(0, min(15, (int) ($this->s->density ?? 8)));
    }

    public function speed(): int
    {
        return max(1, min(6, (int) ($this->s->speed ?: 4)));
    }

    public function media(): string
    {
        return in_array($this->s->media_type, ['gap', 'mark', 'continuous'], true) ? $this->s->media_type : 'gap';
    }

    public function finish(): string
    {
        return in_array($this->s->label_finish, ['tear', 'cut', 'batch', 'peel', 'none'], true) ? $this->s->label_finish : 'tear';
    }

    public function rotated(): bool
    {
        return (bool) $this->s->label_rotate;
    }

    /** Configuración de la impresora, una vez por trabajo. */
    abstract public function setup(): static;

    /** Empieza una fila de stickers. */
    abstract public function begin(): static;

    /** Termina la fila y la imprime $copies veces. */
    abstract public function end(int $copies = 1): static;

    /**
     * Texto centrado en una franja de $width puntos que empieza en $x, con letra de unos $height puntos de alto.
     *
     * @return int alto real que ocupó
     */
    abstract public function text(int $x, int $y, int $width, int $height, string $text): int;

    /** Ancho aproximado de un carácter con esa altura de letra, para saber cuánto texto entra. */
    abstract public function charWidth(int $height): int;

    /** Alto real de la letra que se usará al pedir $height (las fuentes internas tienen tamaños fijos). */
    abstract public function fontHeight(int $height): int;

    /** Código 128 empezando en $x. */
    /** Código de barras: $type ean13 (13 dígitos, el más compacto) o code128 (cualquier texto). */
    abstract public function barcode(int $x, int $y, int $height, int $narrow, bool $readable, string $value, string $type = 'code128'): void;

    /** Alto del número que va debajo de las barras. */
    public function readableHeight(): int
    {
        return (int) round(3.2 * $this->dpm());
    }

    public function get(): string
    {
        return $this->out;
    }

    protected function line(string $line, string $eol = "\r\n"): static
    {
        $this->out .= $line.$eol;

        return $this;
    }

    /** Ancho aproximado de un Código 128 en puntos (los números van de a dos por símbolo). */
    /** Ancho del código en puntos, sin los márgenes en blanco. */
    public static function symbolWidth(string $value, int $narrow, string $type): int
    {
        return $type === 'ean13' ? 95 * $narrow : self::code128Width($value, $narrow);
    }

    /** Margen en blanco que necesita el lector a cada lado (zona de silencio). */
    public static function quietZone(int $narrow, string $type): int
    {
        return ($type === 'ean13' ? 9 : 10) * $narrow;
    }

    public static function code128Width(string $value, int $narrow): int
    {
        $symbols = ctype_digit($value) ? (int) ceil(strlen($value) / 2) + 1 : strlen($value);

        return (11 * $symbols + 35) * $narrow;
    }

    /** Texto sin tildes ni comillas, para las fuentes internas que no las tienen. */
    public static function plain(string $text): string
    {
        $text = strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
            '¿' => '', '¡' => '', '…' => '...', '—' => '-', '·' => '-', '×' => 'x', '"' => "'"]);

        return trim((string) preg_replace('/[^\x20-\x7E]/', '', $text));
    }

    /**
     * Fuente interna y multiplicador que dan la letra más grande sin pasar de $height.
     *
     * @param  array<string,array{0:int,1:int}>  $fonts  nombre => [ancho, alto] en puntos
     * @return array{0:string,1:int,2:int,3:int} fuente, multiplicador, ancho y alto del carácter
     */
    protected static function pickFont(array $fonts, int $height): array
    {
        $best = null;
        foreach ($fonts as $name => [$w, $h]) {
            for ($mul = 1; $mul <= 8; $mul++) {
                if ($h * $mul <= $height && (! $best || $h * $mul > $best[3] || ($h * $mul === $best[3] && $mul < $best[1]))) {
                    $best = [(string) $name, $mul, $w * $mul, $h * $mul];
                }
            }
        }

        if (! $best) {
            $name = array_key_first($fonts);
            $best = [(string) $name, 1, $fonts[$name][0], $fonts[$name][1]];
        }

        return $best;
    }
}
