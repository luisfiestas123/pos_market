<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Códigos de barras de uso interno para productos que no traen uno.
 * EAN-13 con prefijo 2000 (rango reservado a uso interno: no choca con productos reales)
 * + contador de 8 dígitos + dígito verificador.
 */
class InternalBarcode
{
    public const PREFIX = '2000';

    /** Siguiente código libre (ni en barcode ni en code, incluso de productos eliminados). */
    public static function next(): string
    {
        $last = DB::table('products')
            ->where('barcode', 'like', self::PREFIX.'%')
            ->whereRaw('LENGTH(barcode) = 13')
            ->max('barcode');

        $counter = $last ? (int) substr($last, 4, 8) : 0;

        for ($tries = 0; $tries < 1000; $tries++) {
            $counter++;
            if ($counter > 99999999) {
                throw new RuntimeException('Se agotaron los códigos internos.');
            }
            $candidate = self::withCheckDigit(self::PREFIX.str_pad((string) $counter, 8, '0', STR_PAD_LEFT));

            $taken = DB::table('products')
                ->where(fn ($q) => $q->where('barcode', $candidate)->orWhere('code', $candidate))
                ->exists();

            if (! $taken) {
                return $candidate;
            }
        }

        throw new RuntimeException('No se pudo generar un código libre.');
    }

    /** Recibe 12 dígitos y devuelve el EAN-13 completo. */
    public static function withCheckDigit(string $body): string
    {
        $sum = 0;
        foreach (str_split($body) as $i => $d) {
            $sum += (int) $d * ($i % 2 === 0 ? 1 : 3);
        }

        return $body.((10 - $sum % 10) % 10);
    }
}