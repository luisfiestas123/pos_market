<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class ProductImageService
{
    private const MAX_SIDE = 600; // píxeles del lado mayor

    /**
     * Guarda la imagen en storage/app/public/products y devuelve la ruta relativa.
     * Si PHP no tiene GD (o el archivo no se puede leer), guarda el original sin reducir.
     */
    public function store(UploadedFile $file, string $name): string
    {
        $slug = preg_replace('/[^A-Za-z0-9_-]/', '', $name) ?: 'producto';
        $base = $slug . '-' . time(); // el time() evita ver una imagen vieja por la caché del navegador

        $webp = $this->toWebp($file);
        if ($webp !== null) {
            Storage::disk('public')->put("products/{$base}.webp", $webp);

            return "products/{$base}.webp";
        }

        $ext = strtolower($file->guessExtension() ?: 'jpg');

        return $file->storeAs('products', "{$base}.{$ext}", 'public');
    }

    public function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }

    private function toWebp(UploadedFile $file): ?string
    {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            return null;
        }

        $img = @imagecreatefromstring((string) file_get_contents($file->getRealPath()));
        if (! $img) {
            return null;
        }

        // Las fotos de celular traen la orientación en EXIF
        if (function_exists('exif_read_data') && in_array(strtolower((string) $file->guessExtension()), ['jpg', 'jpeg'], true)) {
            $exif = @exif_read_data($file->getRealPath());
            $angle = match ($exif['Orientation'] ?? 1) {
                3 => 180,
                6 => -90,
                8 => 90,
                default => 0,
            };
            if ($angle !== 0) {
                $img = imagerotate($img, $angle, 0) ?: $img;
            }
        }

        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        if ($scale < 1) {
            $img = imagescale($img, (int) round($w * $scale), (int) round($h * $scale)) ?: $img;
        }

        imagepalettetotruecolor($img);
        imagesavealpha($img, true);

        ob_start();
        imagewebp($img, null, 80);
        $data = ob_get_clean();
        imagedestroy($img);

        return $data !== false && $data !== '' ? $data : null;
    }
}
