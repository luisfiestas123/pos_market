<?php

namespace App\Services\Printing;

/** TSPL / TSPL2: Xprinter, YHD, TSC, Gprinter, HPRT, Beeprt, iDPRT y la mayoría de impresoras de stickers. */
class Tspl extends LabelScript
{
    /** Fuentes internas: ancho y alto en puntos (iguales a 203 y 300 dpi). */
    private const FONTS = ['1' => [8, 12], '2' => [12, 20], '3' => [16, 24], '4' => [24, 32], '5' => [32, 48]];

    public function setup(): static
    {
        $mm = fn (float $v) => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
        $this->line('SIZE '.$mm($this->printWidthMm()).' mm,'.$mm($this->heightMm()).' mm');
        $this->line(match ($this->media()) {
            'mark' => 'BLINE '.$mm($this->gapMm() ?: 3).' mm,0 mm',
            'continuous' => 'GAP 0 mm,0 mm',
            default => 'GAP '.$mm($this->gapMm()).' mm,0 mm',
        });

        // Sticker que empieza más arriba: la impresora retrocede el papel
        if ($this->offsetYmm() < 0) {
            $this->line('SHIFT '.$this->dots($this->offsetYmm()));
        }

        return $this->line('DIRECTION '.($this->rotated() ? 0 : 1))
            ->line('REFERENCE 0,0')
            ->line('DENSITY '.$this->density())
            ->line('SPEED '.$this->speed())
            ->line(match ($this->finish()) {
                'cut' => 'SET CUTTER 1',
                'batch' => 'SET CUTTER BATCH',
                'peel' => 'SET PEEL ON',
                'none' => 'SET TEAR OFF',
                default => 'SET TEAR ON',
            });
    }

    public function calibrate(): static
    {
        $this->setup();

        return $this->line(match ($this->media()) {
            'mark' => 'BLINEDETECT',
            'continuous' => 'FORMFEED',
            default => 'GAPDETECT',
        });
    }

    public function begin(): static
    {
        return $this->line('CLS');
    }

    public function end(int $copies = 1): static
    {
        return $this->line('PRINT 1,'.max(1, $copies));
    }

    public function charWidth(int $height): int
    {
        return self::pickFont(self::FONTS, $height)[2];
    }

    public function fontHeight(int $height): int
    {
        return self::pickFont(self::FONTS, $height)[3];
    }

    public function text(int $x, int $y, int $width, int $height, string $text): int
    {
        [$font, $mul, $cw, $ch] = self::pickFont(self::FONTS, $height);
        $text = substr(self::plain($text), 0, max(1, intdiv($width, $cw)));
        $x += max(0, intdiv($width - strlen($text) * $cw, 2));
        $this->line("TEXT {$x},{$y},\"{$font}\",0,{$mul},{$mul},\"{$text}\"");

        return $ch;
    }

    public function barcode(int $x, int $y, int $height, int $narrow, bool $readable, string $value, string $type = 'code128'): void
    {
        if ($type === 'ean13') {
            // La impresora calcula el dígito verificador: se mandan los 12 primeros
            $this->line("BARCODE {$x},{$y},\"EAN13\",{$height},".($readable ? 1 : 0).",0,{$narrow},{$narrow},\"".substr($value, 0, 12).'"');

            return;
        }
        $value = self::plain($value);
        $this->line("BARCODE {$x},{$y},\"128\",{$height},".($readable ? 1 : 0).",0,{$narrow},{$narrow},\"{$value}\"");
    }
}
