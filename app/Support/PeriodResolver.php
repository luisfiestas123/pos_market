<?php

namespace App\Support;

use Carbon\Carbon;
use InvalidArgumentException;
use Throwable;

/** Convierte periodos en lenguaje de negocio ("esta semana", "mes pasado") en rangos de fechas. */
final class PeriodResolver
{
    public const PERIODS = [
        'today', 'yesterday', 'this_week', 'last_week', 'this_month',
        'last_month', 'last_7_days', 'last_30_days', 'this_year', 'custom',
    ];

    /** @return array{from:string,to:string,label:string} */
    public static function resolve(string $period, ?string $from = null, ?string $to = null): array
    {
        $today = Carbon::today();

        [$f, $t, $label] = match ($period) {
            'today' => [$today, $today, 'Hoy'],
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay(), 'Ayer'],
            'this_week' => [$today->copy()->startOfWeek(), $today, 'Esta semana (lunes a hoy)'],
            'last_week' => [$today->copy()->subWeek()->startOfWeek(), $today->copy()->subWeek()->endOfWeek()->startOfDay(), 'Semana pasada'],
            'this_month' => [$today->copy()->startOfMonth(), $today, 'Este mes'],
            'last_month' => [
                $today->copy()->subMonthNoOverflow()->startOfMonth(),
                $today->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay(),
                'Mes pasado',
            ],
            'last_7_days' => [$today->copy()->subDays(6), $today, 'Últimos 7 días'],
            'last_30_days' => [$today->copy()->subDays(29), $today, 'Últimos 30 días'],
            'this_year' => [$today->copy()->startOfYear(), $today, 'Este año'],
            'custom' => self::custom($from, $to),
            default => throw new InvalidArgumentException("Periodo no válido: {$period}"),
        };

        return ['from' => $f->toDateString(), 'to' => $t->toDateString(), 'label' => $label];
    }

    /** @return array{0:Carbon,1:Carbon,2:string} */
    private static function custom(?string $from, ?string $to): array
    {
        if (! $from || ! $to) {
            throw new InvalidArgumentException('Con period=custom debes indicar from y to (YYYY-MM-DD).');
        }

        try {
            $f = Carbon::createFromFormat('Y-m-d', $from)->startOfDay();
            $t = Carbon::createFromFormat('Y-m-d', $to)->startOfDay();
        } catch (Throwable) {
            throw new InvalidArgumentException('Formato de fecha inválido, usa YYYY-MM-DD.');
        }

        if ($t->lt($f)) {
            throw new InvalidArgumentException('La fecha final no puede ser anterior a la inicial.');
        }
        if ($f->diffInDays($t, true) > 366) {
            throw new InvalidArgumentException('El rango máximo es de 366 días.');
        }

        return [$f, $t, "Del {$from} al {$to}"];
    }
}
