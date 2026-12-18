<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Presentación del pedido y de la etiqueta de envío de cada empresa. Se cambia en Ajustes → Diseño del pedido.
 *
 * special: imágenes hechas a medida (carpeta ORDER_BRAND_PATH). color: se dibuja con su logo y sus colores. simple: sin color.
 */
class OrderDesign
{
    public const STYLES = ['special' => 'Diseño a medida', 'color' => 'Con tu logo y tus colores', 'simple' => 'Sencillo, casi sin tinta'];
    public const PATTERNS = ['racing' => 'Carreras (bandera a cuadros)', 'plain' => 'Liso'];
    public const FILES = ['logo', 'header', 'photo'];
    private const MAX_SIDE = 2000;

    /** @return array{style:string,main:string,dark:string,pattern:string,logo_panel:bool,slogan:string,terms:string,logo:?string,header:?string,photo:?string} */
    public function settings(Company $company): array
    {
        $saved = $company->order_design ?? [];
        $special = $this->special() !== null;
        $style = $saved['style'] ?? ($special ? 'special' : 'color');

        return [
            'style' => $style === 'special' && ! $special ? 'color' : $style,
            'main' => $saved['main'] ?? '#ffd500', 'dark' => $saved['dark'] ?? '#111111', 'pattern' => $saved['pattern'] ?? 'racing',
            'logo_panel' => (bool) ($saved['logo_panel'] ?? false), 'slogan' => (string) ($saved['slogan'] ?? ''),
            'terms' => (string) (array_key_exists('terms', $saved) ? $saved['terms'] : config('casamarket.order_terms')),
            'logo' => $saved['logo'] ?? null, 'header' => $saved['header'] ?? null, 'photo' => $saved['photo'] ?? null,
        ];
    }

    /** ¿Esta instalación trae imágenes hechas a medida? */
    public function hasSpecial(): bool
    {
        return $this->special() !== null;
    }

    /** Colores, textos e imágenes para las vistas, o null si la empresa usa la presentación sencilla. */
    public function theme(Company $company): ?array
    {
        $s = $this->settings($company);
        if ($s['style'] === 'simple') {
            return null;
        }
        if ($s['style'] === 'special') {
            return ['images' => $this->special(), 'main' => '#ffd500', 'dark' => '#111111', 'onMain' => '#111111', 'onDark' => '#ffffff', 'accent' => '#ffd500', 'name' => null, 'footer' => null, 'slogan' => null, 'photo' => true, 'pattern' => 'racing', 'frame' => '#7a3b1d'];
        }
        if (! $images = $this->art($s)) {
            return null; // PHP sin GD: no se puede dibujar
        }
        $name = $company->trade_name ?: $company->legal_name;

        return [
            'images' => $images, 'main' => $s['main'], 'dark' => $s['dark'],
            'onMain' => self::onColor($s['main']), 'onDark' => self::onColor($s['dark']),
            'accent' => self::contrast($s['main'], $s['dark']) >= 4 ? $s['main'] : self::onColor($s['dark']),
            'name' => $s['logo'] || $s['header'] ? null : $name, 'footer' => $name, 'slogan' => $s['slogan'], 'photo' => (bool) $s['photo'], 'pattern' => $s['pattern'],
            'frame' => $s['dark'],
        ];
    }

    /** Guarda los datos del formulario y las imágenes nuevas. @param array<string,mixed> $data @param array<string,UploadedFile> $files @param array<int,string> $remove */
    public function save(Company $company, array $data, array $files, array $remove): bool
    {
        $old = $this->settings($company);
        $new = array_merge($old, $data);
        $gone = [];
        foreach (self::FILES as $key) {
            if (isset($files[$key])) {
                $image = OrderArt::read((string) $files[$key]->get());
                if (! $image) {
                    return false;
                }
                // Se vuelve a guardar como PNG: conserva el fondo transparente y descarta lo que no sea imagen
                $image = $key === 'header' ? $image : OrderArt::trim($image);
                $scale = min(1, self::MAX_SIDE / max(imagesx($image), imagesy($image)));
                if ($scale < 1) {
                    imagealphablending($image, false);
                    $image = imagescale($image, (int) round(imagesx($image) * $scale), (int) round(imagesy($image) * $scale), IMG_BICUBIC) ?: $image;
                    imagesavealpha($image, true);
                }
                ob_start();
                imagepng($image);
                $path = "brand/{$company->id}/{$key}-".Str::lower(Str::random(10)).'.png';
                $this->disk()->put($path, (string) ob_get_clean());
                $new[$key] = $path;
                $gone[] = $old[$key];
            } elseif (in_array($key, $remove, true)) {
                $new[$key] = null;
                $gone[] = $old[$key];
            }
        }
        $cache = $this->cacheFolder($old);
        $company->update(['order_design' => $new]);
        $this->disk()->delete(array_values(array_filter($gone)));
        if ($cache !== $this->cacheFolder($new)) {
            $this->disk()->deleteDirectory($cache);
        }

        return true;
    }

    /** Las imágenes se dibujan una vez y se guardan; al cambiar el diseño se dibujan de nuevo. @return array<string,string>|null */
    private function art(array $s): ?array
    {
        if (! extension_loaded('gd')) {
            return null;
        }
        $disk = $this->disk();
        $folder = $this->cacheFolder($s);
        if (! $disk->exists("{$folder}/head.jpg")) {
            $read = fn (string $key) => $s[$key] && $disk->exists($s[$key]) ? OrderArt::read((string) $disk->get($s[$key])) : null;
            $drawn = (new OrderArt($s, $read('logo'), $read('header'), $read('photo')))->draw();
            foreach (array_reverse($drawn) as $name => $jpg) { // head al final: si existe, están todas
                $disk->put("{$folder}/{$name}.jpg", $jpg);
            }
        }
        $images = [];
        foreach ($disk->files($folder) as $file) {
            $images[basename($file, '.jpg')] = 'data:image/jpeg;base64,'.base64_encode((string) $disk->get($file));
        }

        return $images;
    }

    private function cacheFolder(array $s): string
    {
        return 'brand-cache/'.md5(json_encode([OrderArt::VERSION, $s['main'], $s['dark'], $s['pattern'], $s['logo_panel'], $s['logo'], $s['header'], $s['photo']]));
    }

    /** @return array<string,string>|null */
    private function special(): ?array
    {
        $folder = config('casamarket.order_brand_path');
        if (blank($folder)) {
            return null;
        }
        $images = [];
        foreach (['page', 'head', 'clock', 'notes', 'ship-logo', 'ship-contact'] as $name) {
            $file = base_path("{$folder}/{$name}.jpg");
            if (is_file($file)) {
                $images[$name] = 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($file));
            } elseif (! str_starts_with($name, 'ship-')) {
                return null;
            }
        }

        return $images;
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }

    /** @return array{0:int,1:int,2:int} */
    public static function rgb(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    /** Texto negro o blanco, el que mejor se lea sobre ese color. */
    public static function onColor(string $hex): string
    {
        return self::contrast($hex, '#111111') >= self::contrast($hex, '#ffffff') ? '#111111' : '#ffffff';
    }

    /** Contraste entre dos colores (1 = iguales, 21 = negro y blanco). */
    public static function contrast(string $a, string $b): float
    {
        $light = function (string $hex) {
            [$r, $g, $b] = array_map(fn ($c) => ($c /= 255) <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4, self::rgb($hex));

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        };
        [$x, $y] = [$light($a), $light($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}
