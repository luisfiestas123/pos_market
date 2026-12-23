<?php

namespace App\Services\Printing;

/** EPL2: Zebra antiguas (LP/TLP 2844, 2824) y equipos en modo EPL. */
class Epl extends LabelScript
{
    /** Fuentes internas: ancho (con espacio) y alto en puntos. */
    private const FONTS_203 = ['1' => [10, 12], '2' => [12, 16], '3' => [14, 20], '4' => [16, 24], '5' => [34, 48]];
    private const FONTS_300 = ['1' => [14, 22], '2' => [18, 28], '3' => [22, 36], '4' => [26, 44], '5' => [60, 96]];

    public function setup(): static
    {
        $height = $this->dots($this->heightMm());
        $gap = $this->dots($this->gapMm());

        return $this->line('', "\n")                                   // limpia lo que quedó a medias
            ->line('q'.$this->dots($this->printWidthMm()), "\n")
            ->line(match ($this->media()) {
                'mark' => "Q{$height},B".($gap ?: $this->dots(3)),
                'continuous' => "Q{$height},0",
                default => "Q{$height},{$gap}",
            }, "\n")
            ->line('D'.$this->density(), "\n")
            ->line('S'.$this->speed(), "\n")
            ->line('Z'.($this->rotated() ? 'B' : 'T'), "\n")
            ->line(match ($this->finish()) {
                'cut' => 'OC',
                'batch' => 'OCb',
                'peel' => 'OP',
                default => 'O',
            }, "\n");
    }

    public function calibrate(): static
    {
        $this->setup();

        return $this->line('xa', "\n");
    }

    public function begin(): static
    {
        return $this->line('N', "\n");
    }

    public function end(int $copies = 1): static
    {
        return $this->line('P'.max(1, $copies), "\n");
    }

    private function fonts(): array
    {
        return $this->dpm() === 12 ? self::FONTS_300 : self::FONTS_203;
    }

    public function charWidth(int $height): int
    {
        return self::pickFont($this->fonts(), $height)[2];
    }

    public function fontHeight(int $height): int
    {
        return self::pickFont($this->fonts(), $height)[3];
    }

    public function text(int $x, int $y, int $width, int $height, string $text): int
    {
        [$font, $mul, $cw, $ch] = self::pickFont($this->fonts(), $height);
        $text = str_replace('\\', '/', substr(self::plain($text), 0, max(1, intdiv($width, $cw))));
        $x += max(0, intdiv($width - strlen($text) * $cw, 2));
        $this->line("A{$x},{$y},0,{$font},{$mul},{$mul},N,\"{$text}\"", "\n");

        return $ch;
    }

    public function barcode(int $x, int $y, int $height, int $narrow, bool $readable, string $value, string $type = 'code128'): void
    {
        if ($type === 'ean13') {
            $this->line("B{$x},{$y},0,E30,{$narrow},{$narrow},{$height},".($readable ? 'B' : 'N').',"'.substr($value, 0, 12).'"', "\n");

            return;
        }
        $value = str_replace('\\', '/', self::plain($value));
        $this->line("B{$x},{$y},0,1,{$narrow},{$narrow},{$height},".($readable ? 'B' : 'N').",\"{$value}\"", "\n");
    }
}
