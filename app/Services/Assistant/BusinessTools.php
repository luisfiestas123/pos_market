<?php

namespace App\Services\Assistant;

use App\Models\User;
use App\Support\PeriodResolver;
use InvalidArgumentException;

/** Herramientas (function calling) que el asistente puede usar. Todas son de solo lectura. */
class BusinessTools
{
    /** @return array<int,array<string,mixed>> */
    public function definitions(): array
    {
        $period = [
            'period' => ['type' => 'string', 'enum' => PeriodResolver::PERIODS,
                'description' => 'Periodo predefinido. Usa "custom" junto con from y to para fechas específicas.'],
            'from' => ['type' => 'string', 'description' => 'Fecha inicial YYYY-MM-DD (solo con period=custom).'],
            'to' => ['type' => 'string', 'description' => 'Fecha final YYYY-MM-DD (solo con period=custom).'],
        ];
        $limit = ['type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'description' => 'Cantidad de resultados (por defecto 5).'];

        return [
            [
                'name' => 'sales_summary',
                'description' => 'Resumen de ventas de un periodo: cantidad de comprobantes, total vendido, IGV, ticket promedio, utilidad bruta estimada y ventas anuladas. Con include_daily=true devuelve además el detalle por día.',
                'input_schema' => ['type' => 'object', 'properties' => $period + ['include_daily' => ['type' => 'boolean']], 'required' => ['period']],
            ],
            [
                'name' => 'compare_periods',
                'description' => 'Compara dos periodos predefinidos (por ejemplo this_week contra last_week) y devuelve ambos resúmenes con la variación porcentual.',
                'input_schema' => ['type' => 'object', 'properties' => [
                    'period_a' => ['type' => 'string', 'enum' => array_values(array_diff(PeriodResolver::PERIODS, ['custom']))],
                    'period_b' => ['type' => 'string', 'enum' => array_values(array_diff(PeriodResolver::PERIODS, ['custom']))],
                ], 'required' => ['period_a', 'period_b']],
            ],
            [
                'name' => 'top_products',
                'description' => 'Productos más vendidos de un periodo, ordenados por monto vendido o por unidades.',
                'input_schema' => ['type' => 'object', 'properties' => $period + ['limit' => $limit, 'sort_by' => ['type' => 'string', 'enum' => ['amount', 'quantity']]], 'required' => ['period']],
            ],
            [
                'name' => 'top_customers',
                'description' => 'Clientes identificados (con DNI/RUC) que más compraron en un periodo, ordenados por monto o por número de compras. También informa lo vendido a clientes sin identificar.',
                'input_schema' => ['type' => 'object', 'properties' => $period + ['limit' => $limit, 'sort_by' => ['type' => 'string', 'enum' => ['total', 'purchases']]], 'required' => ['period']],
            ],
            [
                'name' => 'payment_methods',
                'description' => 'Ventas por medio de pago (efectivo, tarjeta, Yape, Plin, transferencia) en un periodo.',
                'input_schema' => ['type' => 'object', 'properties' => $period, 'required' => ['period']],
            ],
            [
                'name' => 'sales_by_hour',
                'description' => 'Ventas agrupadas por hora del día en un periodo; sirve para saber las horas de mayor movimiento.',
                'input_schema' => ['type' => 'object', 'properties' => $period, 'required' => ['period']],
            ],
            [
                'name' => 'low_stock',
                'description' => 'Productos con stock igual o por debajo de su mínimo (por agotarse o agotados).',
                'input_schema' => ['type' => 'object', 'properties' => ['limit' => $limit]],
            ],
            [
                'name' => 'sunat_status',
                'description' => 'Estado de los comprobantes electrónicos ante SUNAT: aceptados, pendientes, con error y rechazados (con motivo).',
                'input_schema' => ['type' => 'object', 'properties' => new \stdClass()],
            ],
            [
                'name' => 'cash_status',
                'description' => 'Cajas abiertas en este momento, con ventas y efectivo esperado por cajero.',
                'input_schema' => ['type' => 'object', 'properties' => new \stdClass()],
            ],
        ];
    }

    /** @return array<string,mixed> */
    public function run(string $name, array $input, User $user, bool $shareNames = true): array
    {
        $company = $user->branch->company;
        $analytics = new SalesAnalytics($user->branch_id, (float) $company->igv_rate, $shareNames);
        $limit = max(1, min(20, (int) ($input['limit'] ?? 5)));

        return match ($name) {
            'sales_summary' => $this->withPeriod($input, fn ($p) => $analytics->summary($p['from'], $p['to'], (bool) ($input['include_daily'] ?? false))),
            'compare_periods' => $this->compare($analytics, (string) ($input['period_a'] ?? ''), (string) ($input['period_b'] ?? '')),
            'top_products' => $this->withPeriod($input, fn ($p) => ['products' => $analytics->topProducts($p['from'], $p['to'], $limit, (string) ($input['sort_by'] ?? 'amount'))]),
            'top_customers' => $this->withPeriod($input, fn ($p) => $analytics->topCustomers($p['from'], $p['to'], $limit, (string) ($input['sort_by'] ?? 'total'))),
            'payment_methods' => $this->withPeriod($input, fn ($p) => ['methods' => $analytics->paymentMethods($p['from'], $p['to'])]),
            'sales_by_hour' => $this->withPeriod($input, fn ($p) => ['hours' => $analytics->salesByHour($p['from'], $p['to'])]),
            'low_stock' => ['products' => $analytics->lowStock($limit)],
            'sunat_status' => $analytics->sunatStatus(),
            'cash_status' => ['open_cash_registers' => $analytics->cashStatus()],
            default => throw new InvalidArgumentException("Herramienta desconocida: {$name}"),
        };
    }

    private function withPeriod(array $input, callable $fn): array
    {
        $p = PeriodResolver::resolve((string) ($input['period'] ?? ''), $input['from'] ?? null, $input['to'] ?? null);

        return ['period' => $p] + $fn($p);
    }

    private function compare(SalesAnalytics $analytics, string $a, string $b): array
    {
        $pa = PeriodResolver::resolve($a);
        $pb = PeriodResolver::resolve($b);
        $sa = $analytics->summary($pa['from'], $pa['to']);
        $sb = $analytics->summary($pb['from'], $pb['to']);

        $delta = fn (float $x, float $y) => $y != 0.0 ? round(($x - $y) / $y * 100, 1) : null;

        return [
            'period_a' => ['period' => $pa] + $sa,
            'period_b' => ['period' => $pb] + $sb,
            'change_a_vs_b_pct' => [
                'total_sales' => $delta($sa['total_sales_pen'], $sb['total_sales_pen']),
                'sales_count' => $delta($sa['sales_count'], $sb['sales_count']),
                'average_ticket' => $delta($sa['average_ticket_pen'], $sb['average_ticket_pen']),
            ],
            'note' => 'Si un periodo aún no termina (p. ej. esta semana), la comparación es contra un periodo completo.',
        ];
    }
}
