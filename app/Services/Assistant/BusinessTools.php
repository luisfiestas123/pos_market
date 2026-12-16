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
        $role = ['type' => 'string', 'enum' => ['admin', 'manager', 'cashier'], 'description' => 'Rol: admin = administrador, manager = encargado, cashier = cajero.'];

        return [...$this->workshopDefinitions($period, $limit),
            [
                'name' => 'sales_summary',
                'description' => 'Resumen de ventas de un periodo: cantidad de comprobantes, total vendido, IGV, ticket promedio, utilidad bruta estimada, ventas anuladas y descuentos otorgados (cantidad de ventas con descuento y monto total descontado). Con include_daily=true devuelve además el detalle por día.',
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
                'description' => 'Clientes identificados (con DNI/RUC) que más compraron en un periodo, ordenados por monto o por número de compras. También informa lo vendido a clientes sin identificar. Los clientes son quienes COMPRAN; para saber cuánto vendió un cajero, encargado o administrador usa sales_by_user.',
                'input_schema' => ['type' => 'object', 'properties' => $period + ['limit' => $limit, 'sort_by' => ['type' => 'string', 'enum' => ['total', 'purchases']]], 'required' => ['period']],
            ],
            [
                'name' => 'sales_by_user',
                'description' => 'Ventas de cada USUARIO del sistema (cajeros, encargados y administradores, es decir, quienes atienden la caja y registran las ventas; NO son clientes) en un periodo: cantidad de ventas, total vendido, ticket promedio y descuentos que aplicó (cuántas ventas con descuento y monto total descontado; sirve para saber qué cajero da más descuentos). Con "user" filtra por nombre (por ejemplo "Jorge") y devuelve ceros si esa persona no vendió nada. Úsala para preguntas como "cuánto vendió Jorge ayer" o "quién vendió más esta semana".',
                'input_schema' => ['type' => 'object', 'properties' => $period + [
                    'user' => ['type' => 'string', 'description' => 'Nombre (o parte del nombre) del usuario. Si se omite, devuelve a todos.'],
                    'role' => $role,
                ], 'required' => ['period']],
            ],
            [
                'name' => 'users_list',
                'description' => 'Lista los usuarios del sistema de esta sucursal (administradores, encargados y cajeros) con su rol y si están activos. No incluye correos ni datos personales. Úsala para preguntas como "quiénes son los cajeros" o "quién es el encargado".',
                'input_schema' => ['type' => 'object', 'properties' => ['role' => $role, 'active_only' => ['type' => 'boolean', 'description' => 'true para mostrar solo usuarios activos.']]],
            ],
            [
                'name' => 'export_report',
                'description' => 'Genera un DOCUMENTO DESCARGABLE (Excel, Word o PDF) con un informe del negocio. Úsala cuando el usuario pida un archivo, documento, informe o reporte descargable, o mencione Excel, Word o PDF. Informes: sales_detail (DETALLE de cada venta: fecha, comprobante, usuario, cliente, medio de pago, total y productos; úsalo cuando pidan "todo detallado", "el detalle de las ventas" o "las ventas de" una persona, con el filtro "user"), sales (resumen de ventas por día), top_products (productos más vendidos), sales_by_user (resumen de ventas por cajero o usuario, una fila por persona), payment_methods (ventas por medio de pago) low_stock (productos con stock bajo), stock (todo el inventario con stock, precio y costo), orders (pedidos en curso con saldo), receivables (clientes que deben) y accounts (cuentas: lo que entró y salió por día). El periodo es obligatorio salvo para low_stock, stock, orders y receivables. El sistema mostrará un botón de descarga: no escribas enlaces.',
                'input_schema' => ['type' => 'object', 'properties' => $period + [
                    'report' => ['type' => 'string', 'enum' => ReportExporter::REPORTS],
                    'format' => ['type' => 'string', 'enum' => ReportExporter::FORMATS, 'description' => 'xlsx = Excel, docx = Word, pdf = PDF.'],
                    'user' => ['type' => 'string', 'description' => 'Para sales_detail y sales_by_user: nombre (o parte del nombre) del usuario cuyas ventas se listan.'],
                ], 'required' => ['report', 'format']],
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

    /** Stock de productos (siempre) y pedidos, cobros y deudas (si el negocio trabaja con pedidos). */
    private function workshopDefinitions(array $period, array $limit): array
    {
        $none = ['type' => 'object', 'properties' => new \stdClass()];
        $tools = [
            [
                'name' => 'product_search',
                'description' => 'Busca productos por nombre, tipo de pieza, moto, año, color o código y devuelve stock actual, precio, precio por mayor y costo. Úsala para "¿cuántas coletas de Bross hay?" o "¿cuánto cuesta…?". Busca con pocas palabras clave en singular (por ejemplo "coleta bross roj"); si no hay resultados, prueba con menos palabras.',
                'input_schema' => ['type' => 'object', 'properties' => ['search' => ['type' => 'string', 'description' => 'Palabras clave.'], 'limit' => $limit], 'required' => ['search']],
            ],
            [
                'name' => 'inventory_summary',
                'description' => 'Inventario completo: productos, unidades, valor a precio de venta y a costo, agotados, por agotarse y unidades por tipo de producto.',
                'input_schema' => $none,
            ],
        ];
        if (! config('casamarket.orders_enabled')) {
            return $tools;
        }
        $customer = ['type' => 'string', 'description' => 'Nombre o parte del nombre del cliente (opcional).'];

        return [
            [
                'name' => 'business_overview',
                'description' => 'Foto completa del negocio: cobrado, gastos, vendido y ganancia de hoy y del mes (comparado con los mismos días del mes pasado), pedidos en curso y atrasados, deudas, inventario y caja. Úsala PRIMERO para preguntas generales como "¿cómo va el negocio?" o "dame un resumen".',
                'input_schema' => $none,
            ],
            [
                'name' => 'money_summary',
                'description' => 'Cuentas de un periodo: dinero cobrado (ventas, adelantos y abonos) por medio de pago, gastos, lo que queda, lo vendido y entregado, y la ganancia estimada. Úsala para ingresos, gastos, ganancia, Yape o efectivo.',
                'input_schema' => ['type' => 'object', 'properties' => $period + ['include_daily' => ['type' => 'boolean']], 'required' => ['period']],
            ],
            [
                'name' => 'orders_list',
                'description' => 'Pedidos y cotizaciones con cliente, productos, fecha de entrega, total, pagado y saldo. Filtros: active (en curso), late (atrasados), today (para hoy), next_7_days, quote (cotizaciones), confirmed, in_progress (en taller), ready (listos para entregar), delivered, cancelled.',
                'input_schema' => ['type' => 'object', 'properties' => ['filter' => ['type' => 'string', 'enum' => WorkshopAnalytics::ORDER_FILTERS], 'customer' => $customer, 'limit' => $limit]],
            ],
            [
                'name' => 'receivables',
                'description' => 'Cuentas por cobrar: quién debe, cuánto y si ya venció.',
                'input_schema' => ['type' => 'object', 'properties' => ['customer' => $customer, 'limit' => $limit]],
            ],
            [
                'name' => 'customer_info',
                'description' => 'Historial de un cliente: cuánto compró, su última compra, sus pedidos, si es por mayor y cuánto debe.',
                'input_schema' => ['type' => 'object', 'properties' => ['name' => ['type' => 'string']], 'required' => ['name']],
            ],
            [
                'name' => 'to_make',
                'description' => 'Qué falta fabricar o comprar para cumplir los pedidos confirmados, descontando lo que ya hay en stock.',
                'input_schema' => ['type' => 'object', 'properties' => ['limit' => $limit]],
            ],
            [
                'name' => 'stock_entries',
                'description' => 'Lo que entró al almacén en un periodo: fabricado, comprado o ajustado, por producto.',
                'input_schema' => ['type' => 'object', 'properties' => $period + ['limit' => $limit], 'required' => ['period']],
            ],
            ...$tools,
        ];
    }

    /** @return array<string,mixed> */
    public function run(string $name, array $input, User $user, bool $shareNames = true): array
    {
        $company = $user->branch->company;
        $analytics = new SalesAnalytics($user->branch_id, (float) $company->igv_rate, $shareNames);
        // Nombres del personal: se pueden ocultar con config('assistant.share_user_names') = false
        $people = new UserAnalytics($user->branch_id, (bool) config('assistant.share_user_names', true));
        $limit = max(1, min(20, (int) ($input['limit'] ?? 5)));

        $workshop = new WorkshopAnalytics($user->branch_id, $shareNames);
        $text = fn (string $key) => isset($input[$key]) && is_scalar($input[$key]) && trim((string) $input[$key]) !== '' ? trim((string) $input[$key]) : null;
        $many = isset($input['limit']) ? $limit : 10;

        return match ($name) {
            'business_overview' => $workshop->overview(),
            'money_summary' => $this->withPeriod($input, fn ($p) => $workshop->money($p['from'], $p['to'], (bool) ($input['include_daily'] ?? false))),
            'orders_list' => $workshop->orders($text('filter') ?? 'active', $text('customer'), $many),
            'receivables' => $workshop->receivables($many, $text('customer')),
            'customer_info' => $workshop->customer($text('name') ?? throw new InvalidArgumentException('Indica el nombre del cliente.')),
            'to_make' => $workshop->toMake($many),
            'stock_entries' => $this->withPeriod($input, fn ($p) => $workshop->entries($p['from'], $p['to'], $many)),
            'product_search' => $workshop->products($text('search') ?? throw new InvalidArgumentException('Indica qué producto buscar.'), $many),
            'inventory_summary' => $workshop->inventory(),
            'sales_summary' => $this->withPeriod($input, fn ($p) => $analytics->summary($p['from'], $p['to'], (bool) ($input['include_daily'] ?? false))),
            'compare_periods' => $this->compare($analytics, (string) ($input['period_a'] ?? ''), (string) ($input['period_b'] ?? '')),
            'top_products' => $this->withPeriod($input, fn ($p) => ['products' => $analytics->topProducts($p['from'], $p['to'], $limit, (string) ($input['sort_by'] ?? 'amount'))]),
            'top_customers' => $this->withPeriod($input, fn ($p) => $analytics->topCustomers($p['from'], $p['to'], $limit, (string) ($input['sort_by'] ?? 'total'))),
            'sales_by_user' => $this->withPeriod($input, fn ($p) => $people->salesByUser($p['from'], $p['to'], $input['user'] ?? null, $input['role'] ?? null)),
            'users_list' => ['users' => $people->list($input['role'] ?? null, (bool) ($input['active_only'] ?? false))],
            'export_report' => app(ReportExporter::class)->generate((string) ($input['report'] ?? ''), (string) ($input['format'] ?? ''), $input, $user),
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