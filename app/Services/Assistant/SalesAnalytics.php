<?php

namespace App\Services\Assistant;

use App\Models\CashSession;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Services\CashService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Consultas de solo lectura, limitadas a una sucursal, que alimentan al asistente.
 * Devuelve solo agregados: nunca teléfonos, correos ni direcciones.
 */
class SalesAnalytics
{
    /** Venta sin IGV menos costo sin IGV (el costo se guarda con IGV). */
    private const PROFIT = "sale_items.taxable_base - sale_items.quantity * sale_items.unit_cost / (CASE WHEN sale_items.igv_affectation = '10' THEN ? ELSE 1 END)";

    private float $factor;

    public function __construct(private int $branchId, float $igvRate = 18.0, private bool $shareNames = true)
    {
        $this->factor = 1 + $igvRate / 100;
    }

    /** Con pedidos, la ganancia se calcula igual que en Cuentas: vendido menos costo, sin separar el IGV. */
    private function profitSql(): string
    {
        return config('casamarket.orders_enabled')
            ? 'sale_items.total - sale_items.quantity * COALESCE(NULLIF(sale_items.unit_cost, 0), (SELECT p.cost_price FROM products p WHERE p.id = sale_items.product_id), 0)'
            : self::PROFIT;
    }

    private function profitBindings(): array
    {
        return config('casamarket.orders_enabled') ? [] : [$this->factor];
    }

    private function completed(string $from, string $to): Builder
    {
        return Sale::query()->where('branch_id', $this->branchId)->where('status', 'completed')
            ->whereBetween('issue_date', [$from, $to]);
    }

    private function items(string $from, string $to): Builder
    {
        return SaleItem::query()->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.branch_id', $this->branchId)->where('sales.status', 'completed')
            ->whereBetween('sales.issue_date', [$from, $to]);
    }

    public function summary(string $from, string $to, bool $byDay = false): array
    {
        $t = $this->completed($from, $to)
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(total),0) as total, COALESCE(SUM(igv_amount),0) as igv')->first();

        $v = Sale::query()->where('branch_id', $this->branchId)->where('status', 'voided')
            ->whereBetween('issue_date', [$from, $to])
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(total),0) as total')->first();

        $d = $this->completed($from, $to)->where('discount_amount', '>', 0)
            ->selectRaw('COUNT(*) as c, COALESCE(SUM(discount_amount),0) as total')->first();

        $profit = (float) $this->items($from, $to)
            ->selectRaw('COALESCE(SUM('.$this->profitSql().'),0) as profit', $this->profitBindings())->value('profit');

        $count = (int) $t->c;
        $total = (float) $t->total;

        $out = [
            'sales_count' => $count,
            'total_sales_pen' => round($total, 2),
            'igv_pen' => round((float) $t->igv, 2),
            'average_ticket_pen' => $count ? round($total / $count, 2) : 0.0,
            'estimated_gross_profit_pen' => round($profit, 2),
            'sales_with_discount_count' => (int) $d->c,
            'discounts_total_pen' => round((float) $d->total, 2),
            'voided_count' => (int) $v->c,
            'voided_total_pen' => round((float) $v->total, 2),
        ];

        if ($byDay) {
            $out['by_day'] = $this->completed($from, $to)
                ->selectRaw('issue_date as day, COUNT(*) as sales, SUM(total) as total')
                ->groupBy('issue_date')->orderBy('issue_date')->limit(100)->get()
                ->map(fn ($r) => ['date' => substr((string) $r->day, 0, 10), 'sales' => (int) $r->sales, 'total_pen' => round((float) $r->total, 2)])
                ->all();
        }

        return $out;
    }

    public function topProducts(string $from, string $to, int $limit, string $sortBy): array
    {
        // En los pedidos la descripción lleva los trabajos extra: se agrupa por la pieza
        $byOrder = (bool) config('casamarket.orders_enabled');
        $name = $byOrder ? 'COALESCE((SELECT p.name FROM products p WHERE p.id = sale_items.product_id), MAX(sale_items.description))' : 'sale_items.description';

        return $this->items($from, $to)
            ->selectRaw($name.' as name, SUM(sale_items.quantity) as quantity, SUM(sale_items.total) as amount, SUM('.$this->profitSql().') as profit', $this->profitBindings())
            ->groupBy($byOrder ? ['sale_items.product_id'] : ['sale_items.product_id', 'sale_items.description'])
            ->orderByDesc($sortBy === 'quantity' ? 'quantity' : 'amount')
            ->limit($limit)->get()
            ->map(fn ($r) => [
                'product' => $r->name,
                'units_sold' => round((float) $r->quantity, 3),
                'amount_pen' => round((float) $r->amount, 2),
                'estimated_profit_pen' => round((float) $r->profit, 2),
            ])->all();
    }

    public function topCustomers(string $from, string $to, int $limit, string $sortBy): array
    {
        $base = Sale::query()->join('customers', 'customers.id', '=', 'sales.customer_id')
            ->where('sales.branch_id', $this->branchId)->where('sales.status', 'completed')
            ->whereBetween('sales.issue_date', [$from, $to]);

        // Quien trabaja con pedidos registra a sus clientes por nombre, muchas veces sin DNI: solo «CLIENTES VARIOS» es anónimo
        $byName = (bool) config('casamarket.orders_enabled');

        $rows = (clone $base)->where(fn ($q) => $byName
            ? $q->whereNotNull('customers.doc_number')->orWhere('customers.name', '!=', 'CLIENTES VARIOS')
            : $q->whereNotNull('customers.doc_number'))
            ->selectRaw('customers.id, customers.name, customers.doc_type, customers.doc_number, COUNT(*) as purchases, SUM(sales.total) as total')
            ->groupBy('customers.id', 'customers.name', 'customers.doc_type', 'customers.doc_number')
            ->orderByDesc($sortBy === 'purchases' ? 'purchases' : 'total')
            ->limit($limit)->get();

        $anon = (clone $base)->whereNull('customers.doc_number')->when($byName, fn ($q) => $q->where('customers.name', 'CLIENTES VARIOS'))
            ->selectRaw('COUNT(*) as purchases, COALESCE(SUM(sales.total),0) as total')->first();

        $types = ['1' => 'DNI', '6' => 'RUC', '4' => 'CE', '7' => 'Pasaporte'];

        return [
            'identified_customers' => $rows->map(fn ($r) => [
                'customer' => $this->shareNames ? $r->name : 'Cliente '.$r->id,
                'document' => filled($r->doc_number) ? ($types[$r->doc_type] ?? 'Doc').' ***'.substr((string) $r->doc_number, -3) : 'sin documento',
                'purchases' => (int) $r->purchases,
                'total_pen' => round((float) $r->total, 2),
            ])->all(),
            'unidentified_sales' => [
                'purchases' => (int) $anon->purchases,
                'total_pen' => round((float) $anon->total, 2),
            ],
        ];
    }

    public function paymentMethods(string $from, string $to): array
    {
        $names = ['cash' => 'Efectivo', 'card' => 'Tarjeta', 'yape' => 'Yape', 'plin' => 'Plin', 'transfer' => 'Transferencia', 'other' => 'Otro'];

        $rows = SalePayment::query()->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->where('sales.branch_id', $this->branchId)->where('sales.status', 'completed')
            ->whereBetween('sales.issue_date', [$from, $to])
            ->selectRaw('sale_payments.method, COUNT(*) as payments, SUM(sale_payments.amount) as total')
            ->groupBy('sale_payments.method')->orderByDesc('total')->get()
            ->map(function ($r) use ($names) {
                // SalePayment convierte "method" en enum: hay que tomar su valor antes de usarlo como clave
                $method = $r->method instanceof \BackedEnum ? $r->method->value : (string) $r->method;

                return ['key' => $method, 'payments' => (int) $r->payments, 'total' => (float) $r->total];
            });

        // Los adelantos y abonos de pedidos también son dinero cobrado
        if (config('casamarket.orders_enabled')) {
            $rows = $rows->toBase()->concat(DB::table('order_payments as p')->join('orders as o', 'o.id', '=', 'p.order_id')
                ->where('o.branch_id', $this->branchId)->whereNull('p.voided_at')->whereBetween('p.created_at', [$from.' 00:00:00', $to.' 23:59:59'])
                ->selectRaw('p.method, COUNT(*) as payments, SUM(p.amount) as total')->groupBy('p.method')->get()
                ->map(fn ($r) => ['key' => $r->method, 'payments' => (int) $r->payments, 'total' => (float) $r->total]));
        }

        return $rows->groupBy('key')->map(fn ($g, $key) => ['method' => $names[$key] ?? $key, 'payments' => $g->sum('payments'), 'total_pen' => round($g->sum('total'), 2)])
            ->sortByDesc('total_pen')->values()->all();
    }

    public function salesByHour(string $from, string $to): array
    {
        return $this->completed($from, $to)
            ->selectRaw('HOUR(issue_time) as hour, COUNT(*) as sales, SUM(total) as total')
            ->groupBy('hour')->orderBy('hour')->get()
            ->map(fn ($r) => ['hour' => sprintf('%02d:00', $r->hour), 'sales' => (int) $r->sales, 'total_pen' => round((float) $r->total, 2)])
            ->all();
    }

    public function lowStock(int $limit): array
    {
        return Product::query()->where('products.track_stock', true)->where('products.is_active', true)
            ->leftJoin('product_stocks', fn ($j) => $j->on('product_stocks.product_id', '=', 'products.id')->where('product_stocks.branch_id', $this->branchId))
            ->whereRaw('COALESCE(product_stocks.quantity, 0) <= products.min_stock')
            ->selectRaw('products.name, COALESCE(product_stocks.quantity, 0) as stock, products.min_stock')
            ->orderByRaw('COALESCE(product_stocks.quantity, 0) asc')
            ->limit($limit)->get()
            ->map(fn ($r) => ['product' => $r->name, 'stock' => (float) $r->stock, 'minimum' => (float) $r->min_stock])
            ->all();
    }

    public function sunatStatus(): array
    {
        $counts = Sale::query()->where('branch_id', $this->branchId)->where('status', 'completed')
            ->whereIn('document_type', ['boleta', 'factura'])
            ->selectRaw('sunat_status, COUNT(*) as c')->groupBy('sunat_status')->pluck('c', 'sunat_status');

        $rejected = Sale::query()->where('branch_id', $this->branchId)->where('sunat_status', 'rejected')->where('status', 'completed')
            ->latest('id')->limit(5)->get()
            ->map(fn ($s) => ['document' => $s->full_number, 'date' => $s->issue_date->toDateString(), 'reason' => $s->sunat_message]);

        return [
            'accepted' => (int) ($counts['accepted'] ?? 0),
            'pending' => (int) ($counts['pending'] ?? 0),
            'error_will_retry' => (int) ($counts['error'] ?? 0),
            'rejected' => (int) ($counts['rejected'] ?? 0),
            'recent_rejected' => $rejected->all(),
        ];
    }

    public function cashStatus(): array
    {
        $cash = app(CashService::class);

        return CashSession::open()->where('branch_id', $this->branchId)->with('user')->get()
            ->map(function ($s) use ($cash) {
                $sum = $cash->summary($s);

                return [
                    'cashier' => $s->user->name,
                    'opened_at' => $s->opened_at->format('d/m H:i'),
                    'sales_count' => $sum['sales_count'],
                    'cash_sales_pen' => $sum['cash_sales'],
                    'expected_cash_pen' => $sum['expected'],
                ];
            })->all();
    }
}