<?php

namespace Tests\Unit;

use App\Support\PeriodResolver;
use Carbon\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PeriodResolverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-28 15:30:00'); // sábado
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[DataProvider('periods')]
    public function test_resolves_predefined_periods(string $period, string $from, string $to): void
    {
        $r = PeriodResolver::resolve($period);

        $this->assertSame([$from, $to], [$r['from'], $r['to']]);
    }

    public static function periods(): array
    {
        return [
            'hoy' => ['today', '2026-11-28', '2026-11-28'],
            'ayer' => ['yesterday', '2026-11-27', '2026-11-27'],
            'esta semana (lunes a hoy)' => ['this_week', '2026-11-23', '2026-11-28'],
            'semana pasada' => ['last_week', '2026-11-16', '2026-11-22'],
            'este mes' => ['this_month', '2026-11-01', '2026-11-28'],
            'mes pasado' => ['last_month', '2026-10-01', '2026-10-31'],
            'ultimos 7 dias' => ['last_7_days', '2026-11-22', '2026-11-28'],
            'ultimos 30 dias' => ['last_30_days', '2026-10-30', '2026-11-28'],
            'este año' => ['this_year', '2026-01-01', '2026-11-28'],
        ];
    }

    public function test_custom_range(): void
    {
        $r = PeriodResolver::resolve('custom', '2026-11-01', '2026-11-15');

        $this->assertSame(['2026-11-01', '2026-11-15'], [$r['from'], $r['to']]);
    }

    public function test_last_month_does_not_overflow_on_day_31(): void
    {
        Carbon::setTestNow('2026-03-31');

        $r = PeriodResolver::resolve('last_month');

        $this->assertSame(['2026-02-01', '2026-02-28'], [$r['from'], $r['to']]);
    }

    #[DataProvider('invalid')]
    public function test_rejects_invalid_input(string $period, ?string $from, ?string $to): void
    {
        $this->expectException(InvalidArgumentException::class);

        PeriodResolver::resolve($period, $from, $to);
    }

    public static function invalid(): array
    {
        return [
            'periodo desconocido' => ['next_year', null, null],
            'custom sin fechas' => ['custom', null, null],
            'fecha mal formada' => ['custom', '28/11/2026', '30/11/2026'],
            'rango invertido' => ['custom', '2026-11-20', '2026-11-10'],
            'rango demasiado largo' => ['custom', '2024-01-01', '2026-11-10'],
        ];
    }
}
