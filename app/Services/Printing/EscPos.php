<?php

namespace App\Services\Printing;

/**
 * Generador de comandos ESC/POS (el lenguaje de casi todas las ticketeras térmicas: Epson, Xprinter, Bixolon, etc.).
 * Solo arma los bytes; enviarlos a la impresora es trabajo de PrinterTransport.
 */
final class EscPos
{
    private const ESC = "\x1B";
    private const GS = "\x1D";

    /** codepage => [número de tabla ESC t, codificación de iconv] */
    private const PAGES = [
        'cp858' => [19, 'CP850'],  // CP858 = CP850 con el símbolo € (iguales para el español)
        'cp850' => [2, 'CP850'],
        'cp437' => [0, 'CP437'],
        'cp1252' => [16, 'CP1252'],
        'ascii' => [0, 'ASCII'],
    ];

    private string $buf = '';

    public function __construct(
        private readonly int $columns = 48,
        private readonly int $dots = 576,
        private readonly string $codepage = 'cp858',
    ) {
    }

    public function columns(): int
    {
        return $this->columns;
    }

    public function init(): self
    {
        [$table] = self::PAGES[$this->codepage] ?? self::PAGES['cp858'];
        $this->buf .= self::ESC.'@'.self::ESC.'t'.chr($table);

        return $this;
    }

    public function align(string $where): self
    {
        $this->buf .= self::ESC.'a'.chr(['left' => 0, 'center' => 1, 'right' => 2][$where] ?? 0);

        return $this;
    }

    public function bold(bool $on = true): self
    {
        $this->buf .= self::ESC.'E'.chr($on ? 1 : 0);

        return $this;
    }

    /** Tamaño de letra: ancho y alto de 1 a 4 veces. */
    public function size(int $w = 1, int $h = 1): self
    {
        $w = max(1, min(4, $w));
        $h = max(1, min(4, $h));
        $this->buf .= self::GS.'!'.chr((($w - 1) << 4) | ($h - 1));

        return $this;
    }

    /** Letra pequeña (fuente B) para datos secundarios como la fecha. */
    public function small(bool $on = true): self
    {
        $this->buf .= self::ESC.'M'.chr($on ? 1 : 0);

        return $this;
    }

    public function text(string $s): self
    {
        $this->buf .= $this->encode($s);

        return $this;
    }

    public function line(string $s = ''): self
    {
        return $this->text($s."\n");
    }

    public function feed(int $n = 1): self
    {
        $this->buf .= self::ESC.'d'.chr(max(0, min(20, $n)));

        return $this;
    }

    public function rule(string $char = '-'): self
    {
        return $this->line(str_repeat($char, $this->columns));
    }

    /** Dos textos en una línea: uno a la izquierda y otro a la derecha. */
    public function twoCols(string $left, string $right, ?int $width = null): self
    {
        $width ??= $this->columns;
        $space = $width - mb_strlen($right) - 1;
        if (mb_strlen($left) > $space) {
            $left = mb_substr($left, 0, max(0, $space - 1)).'.';
        }

        return $this->line($left.str_repeat(' ', max(1, $width - mb_strlen($left) - mb_strlen($right))).$right);
    }

    /**
     * Parte un texto en líneas de $width caracteres sin cortar palabras (salvo que una sola palabra no quepa).
     *
     * @return array<int,string>
     */
    public static function wrap(string $s, int $width): array
    {
        $lines = [];
        $current = '';
        foreach (preg_split('/\s+/u', trim($s)) ?: [] as $word) {
            while (mb_strlen($word) > $width) {
                if ($current !== '') {
                    $lines[] = $current;
                    $current = '';
                }
                $lines[] = mb_substr($word, 0, $width);
                $word = mb_substr($word, $width);
            }
            if ($current === '') {
                $current = $word;
            } elseif (mb_strlen($current) + 1 + mb_strlen($word) <= $width) {
                $current .= ' '.$word;
            } else {
                $lines[] = $current;
                $current = $word;
            }
        }
        if ($current !== '') {
            $lines[] = $current;
        }

        return $lines;
    }

    /**
     * Código de barras que dibuja la propia impresora (nítido y legible para cualquier lector).
     *
     * @param  'ean13'|'ean8'|'upca'|'code128'  $type
     */
    public function barcode(string $value, string $type, int $height = 80, bool $hri = true): self
    {
        switch ($type) {
            case 'ean13': // 12 dígitos: la impresora calcula el dígito verificador
                $m = 67; $data = substr($value, 0, 12); $modules = 95; $width = 3;
                break;
            case 'ean8':
                $m = 68; $data = substr($value, 0, 7); $modules = 67; $width = 3;
                break;
            case 'upca':
                $m = 65; $data = substr($value, 0, 11); $modules = 95; $width = 3;
                break;
            default: // Code 128 (juego B): "{B" + texto, con "{" duplicada
                $m = 73;
                $data = '{B'.str_replace('{', '{{', $value);
                $modules = 35 + 11 * strlen($value);
                $width = 3;
        }

        // Se usa el módulo más ancho que quepa en el papel (con zona de silencio a los lados)
        while ($width > 2 && ($modules + 20) * $width > $this->dots) {
            $width--;
        }
        if (($modules + 20) * $width > $this->dots) {
            $width = 1;
        }

        $this->buf .= self::GS.'h'.chr(max(24, min(255, $height)))
            .self::GS.'w'.chr($width)
            .self::GS.'H'.chr($hri ? 2 : 0)
            .self::GS.'f'.chr(0)
            .self::GS.'k'.chr($m).chr(strlen($data)).$data;

        return $this;
    }

    /** Código QR que dibuja la propia impresora. $size: 1 a 16 (tamaño de cada punto). */
    public function qr(string $data, int $size = 5): self
    {
        $len = strlen($data) + 3;
        $this->buf .= self::GS."(k\x04\x00\x31\x41\x32\x00"                                // modelo 2
            .self::GS."(k\x03\x00\x31\x43".chr(max(1, min(16, $size)))                    // tamaño
            .self::GS."(k\x03\x00\x31\x45\x31"                                            // corrección de errores M
            .self::GS.'(k'.chr($len % 256).chr(intdiv($len, 256))."\x31\x50\x30".$data   // datos
            .self::GS."(k\x03\x00\x31\x51\x30";                                           // imprimir

        return $this;
    }

    /** Avanza el papel y corta. */
    public function cut(string $mode = 'partial', int $feed = 3): self
    {
        $this->feed($feed);
        if ($mode !== 'none') {
            $this->buf .= self::GS.'V'.chr($mode === 'full' ? 0 : 1);
        }

        return $this;
    }

    public function raw(string $bytes): self
    {
        $this->buf .= $bytes;

        return $this;
    }

    public function get(): string
    {
        return $this->buf;
    }

    /** Convierte el texto a la tabla de caracteres de la impresora (tildes y ñ incluidas). */
    private function encode(string $s): string
    {
        $s = strtr($s, [
            '…' => '...', '“' => '"', '”' => '"', '‘' => "'", '’' => "'", '–' => '-', '—' => '-', '•' => '*', "\u{00A0}" => ' ',
        ]);

        if (($this->codepage) === 'ascii') {
            return $this->ascii($s);
        }

        [, $charset] = self::PAGES[$this->codepage] ?? self::PAGES['cp858'];
        $out = function_exists('iconv') ? @iconv('UTF-8', $charset.'//TRANSLIT//IGNORE', $s) : false;

        return $out === false ? $this->ascii($s) : $out;
    }

    private function ascii(string $s): string
    {
        $s = strtr($s, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
            '¿' => '?', '¡' => '!', '°' => 'o', '€' => 'EUR', '·' => '.',
        ]);

        return preg_replace('/[^\x09\x0A\x20-\x7E]/', '?', $s) ?? '';
    }
}