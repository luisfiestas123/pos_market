<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Str;

/** Crea códigos cortos y legibles: Carenado completo + Bross 125 + Rojo → CC-BROSS125-ROJ. */
class ProductCode
{
    /** @param array<int,string> $reserved códigos que se van a usar en el mismo guardado */
    public static function make(?string $type, string $subject, ?string $color, array $reserved = []): string
    {
        $base = implode('-', array_filter([self::initials($type), self::compact($subject), self::color($color)])) ?: 'PROD';
        $taken = array_map('mb_strtoupper', $reserved);

        for ($n = 1; ; $n++) {
            $code = $n === 1 ? $base : "{$base}-{$n}";
            // withTrashed: el código de un producto eliminado sigue ocupado
            if (! in_array($code, $taken, true) && ! Product::withTrashed()->where(fn ($q) => $q->where('code', $code)->orWhere('barcode', $code))->exists()) {
                return $code;
            }
        }
    }

    /** @return array<int,string> */
    private static function words(?string $text): array
    {
        return array_values(array_filter(preg_split('/[^A-Z0-9]+/', strtoupper(Str::ascii((string) $text))) ?: []));
    }

    /** «Carenado completo» → CC; «Coleta» → COL. */
    private static function initials(?string $text): string
    {
        $words = self::words($text);

        return count($words) > 1 ? implode('', array_map(fn ($w) => $w[0], array_slice($words, 0, 4))) : substr($words[0] ?? '', 0, 3);
    }

    /** «Bross 125» → BROSS125. */
    private static function compact(string $text): string
    {
        return substr(implode('', self::words($text)), 0, 14);
    }

    /** «Rojo» → ROJ; «Negro mate» → NEGM; «Sin pintar» → SINP. */
    private static function color(?string $text): string
    {
        $words = self::words($text);

        return $words ? substr($words[0], 0, 3).implode('', array_map(fn ($w) => $w[0], array_slice($words, 1, 3))) : '';
    }
}
