<?php

namespace App\Services\Printing;

/** ZPL / ZPL II: Zebra y las impresoras que la emulan (Honeywell, Datamax, Godex…). */
class Zpl extends LabelScript
{
    public function setup(): static
    {
        // Oscuridad 0-30 (aquí 0-15 × 2); se manda fuera del formato
        return $this->line('~SD'.str_pad((string) ($this->density() * 2), 2, '0', STR_PAD_LEFT));
    }

    public function calibrate(): static
    {
        $this->setup();

        return $this->line('~JC');
    }

    public function begin(): static
    {
        $media = match ($this->media()) {
            'mark' => 'M',
            'continuous' => 'N',
            default => 'Y',
        };

        return $this->line('^XA')
            ->line('^CI28')                                            // UTF-8: tildes y ñ
            ->line('^PW'.$this->dots($this->printWidthMm()))
            ->line('^LT'.min(0, $this->dots($this->offsetYmm())))
            ->line('^LL'.$this->dots($this->heightMm()))
            ->line('^LH0,0')
            ->line('^MN'.$media)
            ->line('^PR'.min(12, $this->speed() + 1))
            ->line('^PO'.($this->rotated() ? 'I' : 'N'))
            ->line('^MM'.match ($this->finish()) {
                'cut', 'batch' => 'C',
                'peel' => 'P',
                default => 'T',
            });
    }

    public function end(int $copies = 1): static
    {
        $copies = max(1, $copies);
        // Con «al terminar cada producto» corta una sola vez, después de todas las copias
        $cut = $this->finish() === 'batch' ? ','.$copies.',0,N' : '';

        return $this->line('^PQ'.$copies.$cut)->line('^XZ');
    }

    public function charWidth(int $height): int
    {
        return max(1, (int) round($height * 0.62));
    }

    public function fontHeight(int $height): int
    {
        return $height;
    }

    public function text(int $x, int $y, int $width, int $height, string $text): int
    {
        // Fuente 0 escalable; ^FB centra el texto en la franja
        $text = mb_strimwidth(self::escape($text), 0, max(1, intdiv($width, $this->charWidth($height))), '');
        $this->line("^FO{$x},{$y}^A0N,{$height},{$height}^FB{$width},1,0,C^FD{$text}^FS");

        return $height;
    }

    public function barcode(int $x, int $y, int $height, int $narrow, bool $readable, string $value, string $type = 'code128'): void
    {
        if ($type === 'ean13') {
            $this->line("^FO{$x},{$y}^BY{$narrow}^BEN,{$height},".($readable ? 'Y' : 'N').',N^FD'.substr($value, 0, 12).'^FS');

            return;
        }
        $value = self::escape(self::plain($value));
        $this->line("^FO{$x},{$y}^BY{$narrow}^BCN,{$height},".($readable ? 'Y' : 'N').",N,N,A^FD{$value}^FS");
    }

    /** ^ y ~ son comandos en ZPL: no pueden ir dentro del texto. */
    private static function escape(string $text): string
    {
        return trim(str_replace(['^', '~'], ['', '-'], $text));
    }
}
