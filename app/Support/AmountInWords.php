<?php

namespace App\Support;

/** Monto en letras para la leyenda 1000 de SUNAT: "SON CIENTO DIECIOCHO CON 00/100 SOLES". */
final class AmountInWords
{
    private const UNITS = [
        '', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ',
        'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISEIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE',
        'VEINTE', 'VEINTIUNO', 'VEINTIDOS', 'VEINTITRES', 'VEINTICUATRO', 'VEINTICINCO',
        'VEINTISEIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE',
    ];

    private const TENS = [3 => 'TREINTA', 4 => 'CUARENTA', 5 => 'CINCUENTA', 6 => 'SESENTA', 7 => 'SETENTA', 8 => 'OCHENTA', 9 => 'NOVENTA'];

    private const HUNDREDS = [
        1 => 'CIENTO', 2 => 'DOSCIENTOS', 3 => 'TRESCIENTOS', 4 => 'CUATROCIENTOS', 5 => 'QUINIENTOS',
        6 => 'SEISCIENTOS', 7 => 'SETECIENTOS', 8 => 'OCHOCIENTOS', 9 => 'NOVECIENTOS',
    ];

    public static function soles(float $amount): string
    {
        $amount = round($amount, 2);
        $int = (int) floor($amount);
        $cents = (int) round(($amount - $int) * 100);

        return sprintf('SON %s CON %02d/100 SOLES', self::integer($int), $cents);
    }

    private static function integer(int $n): string
    {
        if ($n === 0) {
            return 'CERO';
        }

        $parts = [];
        $millions = intdiv($n, 1_000_000);
        $n %= 1_000_000;
        $thousands = intdiv($n, 1000);
        $n %= 1000;

        if ($millions) {
            $parts[] = $millions === 1 ? 'UN MILLON' : self::below1000($millions, true).' MILLONES';
        }
        if ($thousands) {
            $parts[] = $thousands === 1 ? 'MIL' : self::below1000($thousands, true).' MIL';
        }
        if ($n) {
            $parts[] = self::below1000($n);
        }

        return implode(' ', $parts);
    }

    private static function below1000(int $n, bool $apocope = false): string
    {
        if ($n === 100) {
            return 'CIEN';
        }

        $out = [];
        $h = intdiv($n, 100);
        $r = $n % 100;

        if ($h) {
            $out[] = self::HUNDREDS[$h];
        }
        if ($r > 0 && $r < 30) {
            $out[] = self::UNITS[$r];
        } elseif ($r >= 30) {
            $u = $r % 10;
            $out[] = self::TENS[intdiv($r, 10)].($u ? ' Y '.self::UNITS[$u] : '');
        }

        $text = implode(' ', $out);

        return $apocope ? preg_replace('/UNO$/', 'UN', $text) : $text;
    }
}
