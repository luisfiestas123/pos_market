<?php

namespace Tests\Unit;

use App\Support\AmountInWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AmountInWordsTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_converts_amount_to_sunat_legend(float $amount, string $expected): void
    {
        $this->assertSame($expected, AmountInWords::soles($amount));
    }

    public static function cases(): array
    {
        return [
            'cero soles con centimos' => [0.50, 'SON CERO CON 50/100 SOLES'],
            'monto con IGV' => [118.00, 'SON CIENTO DIECIOCHO CON 00/100 SOLES'],
            'veintitres con 60' => [23.60, 'SON VEINTITRES CON 60/100 SOLES'],
            'cien exacto' => [100.00, 'SON CIEN CON 00/100 SOLES'],
            'ciento uno' => [101.00, 'SON CIENTO UNO CON 00/100 SOLES'],
            'mil' => [1000.00, 'SON MIL CON 00/100 SOLES'],
            'mil uno' => [1001.00, 'SON MIL UNO CON 00/100 SOLES'],
            'apocope veintiun mil' => [21000.00, 'SON VEINTIUN MIL CON 00/100 SOLES'],
            'miles y centimos' => [2500.99, 'SON DOS MIL QUINIENTOS CON 99/100 SOLES'],
            'cien mil' => [100000.00, 'SON CIEN MIL CON 00/100 SOLES'],
            'un millon' => [1000000.00, 'SON UN MILLON CON 00/100 SOLES'],
        ];
    }
}
