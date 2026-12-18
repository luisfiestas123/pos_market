<?php

namespace App\Services;

use GdImage;

/**
 * Dibuja la cabecera, el fondo, los íconos y el logo de la etiqueta con los colores de la empresa.
 * Las medidas van en puntos de una hoja A4 (595 x 842), las mismas que usa orders/pdf-brand.
 */
class OrderArt
{
    /** Súbelo cuando cambie el dibujo, para que se vuelva a generar. */
    public const VERSION = 1;

    private const W = 595.28;
    private const H = 841.89;
    private const HEAD = 259.3;

    private GdImage $im;
    private float $k = 1;

    /** @param array{main:string,dark:string,pattern:string,logo_panel:bool} $design */
    public function __construct(private array $design, private ?GdImage $logo, private ?GdImage $header, private ?GdImage $photo) {}

    public static function read(string $content): ?GdImage
    {
        $im = @imagecreatefromstring($content);
        if (! $im) {
            return null;
        }
        imagepalettetotruecolor($im);
        imagesavealpha($im, true);

        return $im;
    }

    /** @return array<string,string> nombre => contenido JPG */
    public function draw(): array
    {
        return array_filter([
            'head' => $this->head(), 'page' => $this->page(), 'clock' => $this->clock(), 'notes' => $this->notes(),
            'ship-logo' => $this->logo ? $this->shipLogo() : null,
        ]);
    }

    private function head(): string
    {
        $racing = $this->design['pattern'] === 'racing';
        $this->canvas(self::W, self::HEAD, 2480);
        $this->poly([0, 0, 595.3, 0, 595.3, 260, 0, 260], '#f1f2f6');
        foreach ([-40, 60, 330, 440, 560] as $x) {
            $this->poly([$x, 260, $x + 90, 150, $x + 125, 150, $x + 35, 260], '#e3e5ec');
        }
        // El gris se pierde hacia abajo para unirse con la hoja blanca
        for ($y = 215; $y < 260; $y += 1) {
            $this->poly([0, $y, 595.3, $y, 595.3, $y + 1.1, 0, $y + 1.1], '#ffffff', 1 - min(1, ($y - 215) / 38));
        }

        if ($this->header) {
            $this->cover($this->header, 0, 0, self::W, 166);
            $this->poly([0, 166, 595.3, 166, 595.3, 170, 0, 170], $this->design['main']);
        } elseif ($racing) {
            $this->poly([0, 0, 595.3, 0, 595.3, 112, 330, 163, 180, 168, 0, 195], $this->design['dark']);
            foreach ([[20, 26], [150, 14], [265, 34], [345, 12]] as [$x, $wide]) {
                $this->poly([$x, 150, $x + 130, 0, $x + 130 + $wide, 0, $x + $wide, 150], '#ffffff', 0.93);
            }
            $this->flag(455, 8, [38, -7], [-11, 31], 5, 4);
            $this->poly([368, 58, 428, 0, 452, 0, 396, 44], $this->design['main']);
            $this->poly([0, 190, 180, 165, 330, 160, 595.3, 108, 595.3, 121, 330, 167, 180, 172, 0, 203], $this->design['main']);
            $this->poly([300, 173, 595.3, 127, 595.3, 133, 330, 173], $this->design['dark']);
        } else {
            $this->poly([0, 0, 595.3, 0, 595.3, 160, 0, 160], $this->design['dark']);
            $this->poly([0, 160, 595.3, 160, 595.3, 166, 0, 166], $this->design['main']);
        }
        $this->poly([104, 172, 535, 172, 508, 204, 76, 204], $this->design['main']);

        if ($this->logo && ! $this->header) {
            $this->logo($racing ? [26, 10, 372, 146] : [60, 10, 475, 140]);
        }

        return $this->jpg(1240);
    }

    private function page(): string
    {
        // Franjas suaves: se dibujan pequeñas y al ampliarlas quedan difuminadas
        $this->canvas(self::W, self::H, 150);
        foreach ([-250, 40, 330] as $x) {
            $this->poly([$x, 842, $x + 560, 0, $x + 600, 0, $x + 40, 842], '#ebedf3');
        }
        for ($i = 0; $i < 4; $i++) {
            imagefilter($this->im, IMG_FILTER_GAUSSIAN_BLUR);
        }
        $soft = $this->im;
        $this->canvas(self::W, self::H, 2480);
        imagecopyresampled($this->im, $soft, 0, 0, 0, 0, imagesx($this->im), imagesy($this->im), imagesx($soft), imagesy($soft));

        if ($this->design['pattern'] === 'racing') {
            $this->poly([0, 730, 330, 725, 595.3, 716, 595.3, 842, 0, 842], $this->design['main']);
            $this->poly([0, 735, 330, 731, 595.3, 724, 595.3, 842, 0, 842], $this->design['dark']);
            $this->flag(-14, 742, [26, -2], [-8, 24], 5, 5);
        } else {
            $this->poly([0, 748, 595.3, 748, 595.3, 842, 0, 842], $this->design['main']);
            $this->poly([0, 753, 595.3, 753, 595.3, 842, 0, 842], $this->design['dark']);
        }

        if ($this->photo) {
            if (self::transparent($this->photo)) {
                $this->contain($this->photo, 425, 612, 170.3, 230, 1, 1);
            } else {
                // Una foto con fondo va enmarcada
                [$w, $h] = $this->fit($this->photo, 158, 116);
                $this->poly([583 - $w - 4, 830 - $h - 4, 587, 830 - $h - 4, 587, 834, 583 - $w - 4, 834], $this->design['main']);
                $this->contain($this->photo, 583 - $w, 830 - $h, $w, $h);
            }
        }

        return $this->jpg(1240);
    }

    private function clock(): string
    {
        $this->canvas(44, 44, 704);
        $this->disc(22, 22, 43, $this->design['main']);
        $this->disc(22, 22, 39, $this->design['dark']);
        $this->disc(22, 22, 33, $this->design['main']);
        $this->disc(22, 22, 28, $this->design['dark']);
        $hands = OrderDesign::onColor($this->design['dark']);
        $this->poly([20.6, 12, 23.4, 12, 23.4, 24, 20.6, 24], $hands);
        $this->poly([20.6, 21.2, 30, 21.2, 30, 24, 20.6, 24], $hands);

        return $this->jpg(176);
    }

    private function notes(): string
    {
        $this->canvas(35, 41, 700);
        $dark = $this->design['dark'];
        $light = OrderDesign::onColor($dark);
        $this->rounded(1, 5, 33, 35, 4, $dark);
        $this->rounded(4.5, 9, 26, 27.5, 1.5, $light);
        $this->rounded(10, 1, 15, 9, 2.5, $dark);
        foreach ([[14, 18], [19, 14], [24, 8]] as [$y, $wide]) {
            $this->poly([8, $y, 8 + $wide, $y, 8 + $wide, $y + 1.8, 8, $y + 1.8], $dark);
        }
        $this->poly([14, 27, 16, 25, 19, 28.2, 26, 20, 28, 22, 19, 32.2], $dark);

        return $this->jpg(140);
    }

    private function shipLogo(): string
    {
        $this->canvas(308, 230, 1232);
        if (self::transparent($this->logo) && ! $this->design['logo_panel']) {
            $this->rounded(0, 0, 308, 230, 20, $this->design['dark']); // igual que en la cabecera, para que se note
            $this->contain($this->logo, 14, 14, 280, 202);
        } else {
            $this->contain($this->logo, 0, 0, 308, 230);
        }

        return $this->jpg(924);
    }

    /** @param array{0:float,1:float,2:float,3:float} $box */
    private function logo(array $box): void
    {
        [$x, $y, $w, $h] = $box;
        if ($this->design['logo_panel']) {
            [$lw, $lh] = $this->fit($this->logo, $w - 24, $h - 20);
            $this->rounded($x + ($w - $lw) / 2 - 12, $y + ($h - $lh) / 2 - 10, $lw + 24, $lh + 20, 10, '#ffffff');
            $this->contain($this->logo, $x + 12, $y + 10, $w - 24, $h - 20);
        } else {
            $this->contain($this->logo, $x, $y, $w, $h);
        }
    }

    /** Bandera a cuadros inclinada. */
    private function flag(float $x, float $y, array $u, array $v, int $cols, int $rows): void
    {
        for ($i = 0; $i < $cols; $i++) {
            for ($j = 0; $j < $rows; $j++) {
                $p = fn ($a, $b) => [$x + $a * $u[0] + $b * $v[0], $y + $a * $u[1] + $b * $v[1]];
                $this->poly([...$p($i, $j), ...$p($i + 1, $j), ...$p($i + 1, $j + 1), ...$p($i, $j + 1)], ($i + $j) % 2 ? '#16161a' : '#eceef4');
            }
        }
    }

    // ---- Herramientas de dibujo. Se pinta al doble o más y se reduce al final: así los bordes quedan suaves ----

    private function canvas(float $w, float $h, int $px): void
    {
        $this->k = $px / $w;
        $this->im = imagecreatetruecolor($px, (int) round($h * $this->k));
        imagefill($this->im, 0, 0, imagecolorallocate($this->im, 255, 255, 255));
        imagealphablending($this->im, true);
    }

    private function color(string $hex, float $clear = 0): int
    {
        [$r, $g, $b] = OrderDesign::rgb($hex);

        return imagecolorallocatealpha($this->im, $r, $g, $b, (int) round(127 * max(0, min(1, $clear))));
    }

    private function poly(array $points, string $hex, float $clear = 0): void
    {
        imagefilledpolygon($this->im, array_map(fn ($p) => (int) round($p * $this->k), $points), $this->color($hex, $clear));
    }

    private function disc(float $x, float $y, float $size, string $hex): void
    {
        imagefilledellipse($this->im, (int) ($x * $this->k), (int) ($y * $this->k), (int) ($size * $this->k), (int) ($size * $this->k), $this->color($hex));
    }

    private function rounded(float $x, float $y, float $w, float $h, float $r, string $hex): void
    {
        $this->poly([$x + $r, $y, $x + $w - $r, $y, $x + $w - $r, $y + $h, $x + $r, $y + $h], $hex);
        $this->poly([$x, $y + $r, $x + $w, $y + $r, $x + $w, $y + $h - $r, $x, $y + $h - $r], $hex);
        foreach ([[$x + $r, $y + $r], [$x + $w - $r, $y + $r], [$x + $r, $y + $h - $r], [$x + $w - $r, $y + $h - $r]] as [$cx, $cy]) {
            $this->disc($cx, $cy, $r * 2, $hex);
        }
    }

    /** @return array{0:float,1:float} */
    private function fit(GdImage $img, float $w, float $h): array
    {
        $scale = min($w / imagesx($img), $h / imagesy($img));

        return [imagesx($img) * $scale, imagesy($img) * $scale];
    }

    /** Entra completa. $ax y $ay: 0 = al inicio, 0.5 = al centro, 1 = al final. */
    private function contain(GdImage $img, float $x, float $y, float $w, float $h, float $ax = 0.5, float $ay = 0.5): void
    {
        [$iw, $ih] = $this->fit($img, $w, $h);
        $px = fn (float $v) => (int) round($v * $this->k);
        imagecopyresampled($this->im, $img, $px($x + ($w - $iw) * $ax), $px($y + ($h - $ih) * $ay), 0, 0, max(1, $px($iw)), max(1, $px($ih)), imagesx($img), imagesy($img));
    }

    /** Llena todo el espacio y recorta lo que sobra por los lados. */
    private function cover(GdImage $img, float $x, float $y, float $w, float $h): void
    {
        $this->poly([$x, $y, $x + $w, $y, $x + $w, $y + $h, $x, $y + $h], $this->design['dark']);
        $scale = max($w / imagesx($img), $h / imagesy($img));
        [$sw, $sh] = [$w / $scale, $h / $scale];
        $px = fn (float $v) => (int) round($v * $this->k);
        imagecopyresampled($this->im, $img, $px($x), $px($y), (int) ((imagesx($img) - $sw) / 2), (int) ((imagesy($img) - $sh) / 2), $px($w) + 1, $px($h), (int) $sw, (int) $sh);
    }

    public static function transparent(GdImage $img): bool
    {
        for ($i = 0; $i < 900; $i++) {
            $x = (int) (($i % 30) / 29 * (imagesx($img) - 1));
            $y = (int) (intdiv($i, 30) / 29 * (imagesy($img) - 1));
            if ((imagecolorat($img, $x, $y) >> 24 & 0x7F) > 40) {
                return true;
            }
        }

        return false;
    }

    /** Quita el margen transparente: sin esto, un logo con mucho aire alrededor sale diminuto. */
    public static function trim(GdImage $img): GdImage
    {
        if (! self::transparent($img)) {
            return $img;
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $step = max(1, intdiv(max($w, $h), 400));
        [$x1, $y1, $x2, $y2] = [$w, $h, 0, 0];
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                if ((imagecolorat($img, $x, $y) >> 24 & 0x7F) < 110) {
                    [$x1, $y1, $x2, $y2] = [min($x1, $x), min($y1, $y), max($x2, $x), max($y2, $y)];
                }
            }
        }
        if ($x2 <= $x1 || $y2 <= $y1) {
            return $img;
        }
        [$x1, $y1] = [max(0, $x1 - $step), max(0, $y1 - $step)];
        $cut = imagecrop($img, ['x' => $x1, 'y' => $y1, 'width' => min($w, $x2 + $step) - $x1, 'height' => min($h, $y2 + $step) - $y1]);
        if (! $cut) {
            return $img;
        }
        imagesavealpha($cut, true);

        return $cut;
    }

    private function jpg(int $width): string
    {
        $h = (int) round(imagesy($this->im) * $width / imagesx($this->im));
        $out = imagecreatetruecolor($width, $h);
        imagecopyresampled($out, $this->im, 0, 0, 0, 0, $width, $h, imagesx($this->im), imagesy($this->im));
        ob_start();
        imagejpeg($out, null, 88);

        return (string) ob_get_clean();
    }
}
