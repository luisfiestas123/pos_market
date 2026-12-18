<?php

namespace App\Services\Assistant;

use App\Models\CashSession;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Sale;
use App\Services\AccountsReport;
use App\Services\OrderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pedidos, cobros, deudas, stock y clientes de una sucursal, para el asistente y los informes.
 * Solo lectura. Nunca devuelve teléfonos, correos ni direcciones.
 */
class WorkshopAnalytics
{
    public const ORDER_FILTERS = ['active', 'late', 'today', 'next_7_days', 'quote', 'confirmed', 'in_progress', 'ready', 'delivered', 'cancelled'];

    public function __construct(private int $branchId, private bool $shareNames = true) {}

    /** Foto completa del negocio: para «¿cómo va todo?». */
    public function overview(): array
    {
        $start = today()->startOfMonth();
        $previous = today()->subMonthNoOverflow(); // el mismo tramo del mes pasado, para comparar parejo
        $month = $this->money($start->toDateString(), today()->toDateString());
        $before = $this->money($previous->copy()->startOfMonth()->toDateString(), $previous->toDateString());
        $short = fn (array $m) => collect($m)->only(['collected_pen', 'expenses_pen', 'net_pen', 'sold_delivered_pen', 'deliveries_count', 'estimated_profit_pen', 'products_sold_without_cost'])->all();

        return [
            'today' => $short($this->money(today()->toDateString(), today()->toDateString())),
            'this_month_to_date' => $short($month),
            'same_days_last_month' => $short($before),
            'collected_change_pct' => $before['collected_pen'] > 0 ? round(($month['collected_pen'] - $before['collected_pen']) / $before['collected_pen'] * 100, 1) : null,
            'orders' => $this->orderCounts(),
            'receivables' => collect($this->receivables(3))->except('note')->all(),
            'inventory' => $this->inventory(false),
            'cash_register_open' => CashSession::open()->where('branch_id', $this->branchId)->exists(),
        ];
    }

    /** Dinero del periodo, con las mismas cifras de la pantalla Cuentas. */
    public function money(string $from, string $to, bool $byDay = false): array
    {
        $r = app(AccountsReport::class)->between($this->branchId, Carbon::parse($from), Carbon::parse($to));

        return [
            'collected_pen' => $r['collected'],
            'collected_by_method' => collect($r['methods'])->mapWithKeys(fn ($v, $m) => [\App\Models\OrderPayment::METHODS[$m] => $v])->all(),
            'collected_by_account' => $r['accounts'],
            'other_income_pen' => $r['other_income'],
            'expenses_pen' => $r['expenses'],
            'main_expenses' => $r['expense_rows']->take(8)->map(fn ($e) => ['date' => $e->day, 'concept' => $e->concept, 'amount_pen' => (float) $e->amount])->values()->all(),
            'net_pen' => $r['net'],
            'sold_delivered_pen' => $r['sold'],
            'deliveries_count' => $r['sold_count'],
            'estimated_profit_pen' => $r['margin'],
            'extra_works' => array_map(fn ($x) => ['work' => $x['name'], 'times' => $x['qty'], 'amount_pen' => $x['total']], $r['works']),
            'products_sold_without_cost' => $r['without_cost'],
            'note' => 'Cobrado = dinero recibido (ventas, adelantos y abonos). Vendido = lo ya entregado. La ganancia es vendido menos costo, antes de gastos; si products_sold_without_cost es mayor que 0, está inflada.',
        ] + ($byDay ? ['by_day' => collect($r['days'])->map(fn ($d) => ['date' => $d['date']->toDateString(), 'in_pen' => $d['in'], 'out_pen' => $d['out']])->all()] : []);
    }

    public function orderCounts(): array
    {
        $q = fn () => Order::where('branch_id', $this->branchId);
        $by = $q()->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        return [
            'active' => (int) collect(Order::ACTIVE)->sum(fn ($s) => $by[$s] ?? 0),
            'confirmed' => (int) ($by['confirmed'] ?? 0),
            'in_workshop' => (int) ($by['in_progress'] ?? 0),
            'customer_motorcycles_in_workshop' => $q()->whereIn('status', Order::ACTIVE)->whereNotNull('bike')->whereNotNull('bike_arrived_on')->count(),
            'ready_to_deliver' => (int) ($by['ready'] ?? 0),
            'quotes_without_answer' => (int) ($by['quote'] ?? 0),
            'late' => $q()->whereIn('status', Order::ACTIVE)->whereDate('promised_date', '<', today())->count(),
            'due_today' => $q()->whereIn('status', Order::ACTIVE)->whereDate('promised_date', today())->count(),
            'pending_balance_of_active_orders_pen' => round((float) $q()->whereIn('status', Order::ACTIVE)->selectRaw('COALESCE(SUM(owed_total - paid_amount), 0) as t')->value('t'), 2),
        ];
    }

    public function orders(string $filter = 'active', ?string $customer = null, int $limit = 10): array
    {
        $q = Order::where('branch_id', $this->branchId)->with('customer', 'items');
        match ($filter) {
            'late' => $q->whereIn('status', Order::ACTIVE)->whereDate('promised_date', '<', today()),
            'today' => $q->whereIn('status', Order::ACTIVE)->whereDate('promised_date', today()),
            'next_7_days' => $q->whereIn('status', Order::ACTIVE)->whereBetween('promised_date', [today()->toDateString(), today()->addDays(7)->toDateString()]),
            'quote', 'confirmed', 'in_progress', 'ready', 'delivered', 'cancelled' => $q->where('status', $filter),
            default => $q->whereIn('status', Order::ACTIVE),
        };
        if (filled($customer)) {
            $q->whereHas('customer', fn ($c) => $this->byName($c, $customer));
        }
        $total = (clone $q)->count();
        in_array($filter, ['quote', 'delivered', 'cancelled'], true) ? $q->latest('id') : $q->orderByRaw('promised_date IS NULL, promised_date')->orderBy('id');

        return [
            'total_found' => $total,
            'orders' => $q->limit($limit)->get()->map(fn (Order $o) => [
                'order' => $o->number,
                'customer' => $this->name($o->customer),
                'status' => $o->status_label,
                'created' => $o->created_at->toDateString(),
                'promised_date' => $o->promised_date?->toDateString(),
                'customer_motorcycle' => $o->bike ? $o->bike.($o->bike_arrived_on ? ' (en el taller desde '.$o->bike_arrived_on->toDateString().')' : ' (aún no llega)') : null,
                'ship_to' => $o->ship_to,
                'is_urgent' => (bool) $o->is_urgent,
                'is_late' => $o->isActive() && $o->promised_date !== null && $o->promised_date->lt(today()),
                'products' => $o->items->map(fn ($i) => ($i->quantity + 0)." x {$i->fullDescription()}".($i->delivered_quantity > 0 ? ' (entregado '.($i->delivered_quantity + 0).')' : ''))->all(),
                'total_pen' => (float) $o->total, 'paid_pen' => (float) $o->paid_amount, 'balance_pen' => $o->balance(), 'agreed_advance_not_paid_pen' => $o->advancePending(),
            ])->all(),
        ];
    }

    /** Quién debe por algo que ya recibió (o que canceló y se le sigue cobrando). */
    public function receivables(int $limit = 10, ?string $customer = null): array
    {
        $orders = Order::where('branch_id', $this->branchId)->receivable()->with('customer')
            ->when(filled($customer), fn ($q) => $q->whereHas('customer', fn ($c) => $this->byName($c, $customer)))->get();

        return [
            'total_owed_pen' => round($orders->sum(fn (Order $o) => $o->balance()), 2),
            'overdue_pen' => round($orders->filter->isOverdue()->sum(fn (Order $o) => $o->balance()), 2),
            'debtors_count' => $orders->groupBy('customer_id')->count(),
            'debtors' => $orders->groupBy('customer_id')->map(fn (Collection $g) => [
                'customer' => $this->name($g->first()->customer),
                'owes_pen' => round($g->sum(fn (Order $o) => $o->balance()), 2),
                'orders' => $g->map->number->implode(', '),
                'oldest_due_date' => $g->pluck('payment_due_date')->filter()->min()?->toDateString(),
                'overdue' => $g->contains->isOverdue(),
            ])->sortByDesc('owes_pen')->take($limit)->values()->all(),
            'note' => 'Solo lo que ya se entregó o se canceló con cobro. El saldo de pedidos aún no entregados no es deuda vencida.',
        ];
    }

    /** Busca productos por nombre, pieza, moto, año, color o código, con su stock y precios. */
    public function products(string $search, int $limit = 10): array
    {
        $q = Product::query()->active()->search($search);

        return [
            'total_found' => (clone $q)->count(),
            'products' => $q->with(['fitments', 'stocks' => fn ($s) => $s->where('branch_id', $this->branchId)])->bestMatchFirst($search)->orderBy('name')->limit($limit)->get()
                ->map(fn (Product $p) => [
                    'product' => $p->name, 'code' => $p->code, 'motorcycles' => $p->fitmentLabel() ?: null,
                    'stock' => $p->track_stock ? (float) ($p->stocks->first()->quantity ?? 0) : 'no se controla', 'minimum' => (float) $p->min_stock,
                    'price_pen' => (float) $p->sale_price, 'wholesale_price_pen' => $p->hasWholesalePrice() ? (float) $p->wholesale_price : null,
                    'cost_pen' => (float) $p->cost_price > 0 ? (float) $p->cost_price : 'sin registrar',
                ])->all(),
        ];
    }

    private function stockQuery()
    {
        return DB::table('products as p')
            ->leftJoin('product_stocks as s', fn ($j) => $j->on('s.product_id', '=', 'p.id')->where('s.branch_id', $this->branchId))
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->whereNull('p.deleted_at')->where('p.is_active', true)->where('p.track_stock', true);
    }

    /** Cuánto hay en el almacén y cuánto vale. */
    public function inventory(bool $byCategory = true): array
    {
        $t = $this->stockQuery()->selectRaw('COUNT(*) as products, COALESCE(SUM(GREATEST(COALESCE(s.quantity, 0), 0)), 0) as units,
            COALESCE(SUM(GREATEST(COALESCE(s.quantity, 0), 0) * p.sale_price), 0) as sale_value, COALESCE(SUM(GREATEST(COALESCE(s.quantity, 0), 0) * COALESCE(p.cost_price, 0)), 0) as cost_value,
            COALESCE(SUM(CASE WHEN COALESCE(s.quantity, 0) <= 0 THEN 1 ELSE 0 END), 0) as empty_count,
            COALESCE(SUM(CASE WHEN COALESCE(s.quantity, 0) > 0 AND p.min_stock > 0 AND s.quantity <= p.min_stock THEN 1 ELSE 0 END), 0) as low_count,
            COALESCE(SUM(CASE WHEN COALESCE(s.quantity, 0) > 0 AND COALESCE(p.cost_price, 0) <= 0 THEN 1 ELSE 0 END), 0) as no_cost')->first();

        return [
            'products' => (int) $t->products, 'units_in_stock' => (float) $t->units,
            'value_at_sale_price_pen' => round((float) $t->sale_value, 2), 'value_at_cost_pen' => round((float) $t->cost_value, 2),
            'products_without_cost' => (int) $t->no_cost, 'out_of_stock_products' => (int) $t->empty_count, 'low_stock_products' => (int) $t->low_count,
        ] + ($byCategory ? ['by_type' => $this->stockQuery()->selectRaw('c.name, COUNT(*) as products, SUM(GREATEST(COALESCE(s.quantity, 0), 0)) as units')
            ->groupBy('c.id', 'c.name')->orderByDesc('units')->limit(15)->get()
            ->map(fn ($r) => ['type' => $r->name ?? 'Sin tipo', 'products' => (int) $r->products, 'units' => (float) $r->units])->all()] : []);
    }

    /** Filas para el informe de stock. */
    public function stockRows(int $limit): array
    {
        return $this->stockQuery()->selectRaw("p.name, p.code, COALESCE(c.name, '-') as type, COALESCE(s.quantity, 0) as stock, p.min_stock, p.sale_price, COALESCE(p.cost_price, 0) as cost")
            ->orderBy('p.name')->limit($limit)->get()->map(fn ($r) => [$r->name, $r->code, $r->type, (float) $r->stock, (float) $r->min_stock, (float) $r->sale_price, (float) $r->cost])->all();
    }

    /** Lo que entró al almacén: fabricado, comprado o ajustado. */
    public function entries(string $from, string $to, int $limit): array
    {
        $labels = ['production' => 'Fabricado', 'purchase' => 'Comprado', 'adjustment_in' => 'Ajuste de entrada'];
        $base = fn () => DB::table('inventory_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')
            ->where('m.branch_id', $this->branchId)->whereIn('m.type', array_keys($labels))
            ->whereBetween('m.created_at', [$from.' 00:00:00', $to.' 23:59:59']);

        return [
            'units_by_origin' => $base()->selectRaw('m.type, SUM(m.quantity) as units')->groupBy('m.type')->get()->mapWithKeys(fn ($r) => [$labels[$r->type] => (float) $r->units])->all(),
            'products' => $base()->selectRaw('p.name, m.type, SUM(m.quantity) as units')->groupBy('p.id', 'p.name', 'm.type')->orderByDesc('units')->limit($limit)->get()
                ->map(fn ($r) => ['product' => $r->name, 'origin' => $labels[$r->type], 'units' => (float) $r->units])->all(),
        ];
    }

    /** Historial de un cliente: cuánto compró, qué pidió y cuánto debe. */
    public function customer(string $name): array
    {
        $found = Customer::query()->where(fn ($q) => $this->byName($q, $name))->orderBy('name')->limit(5)->get();

        return ['customers' => $found->map(function (Customer $c) {
            $sales = Sale::where('branch_id', $this->branchId)->where('customer_id', $c->id)->where('status', 'completed');
            $orders = Order::where('branch_id', $this->branchId)->where('customer_id', $c->id)->with('items')->latest('id')->limit(5)->get();

            return [
                'customer' => $this->name($c), 'is_wholesale' => (bool) $c->is_wholesale,
                'purchases_count' => (clone $sales)->count(), 'purchased_pen' => round((float) (clone $sales)->sum('total'), 2),
                'last_purchase' => ($last = (clone $sales)->max('issue_date')) ? substr((string) $last, 0, 10) : null,
                'owes_pen' => round(Order::where('branch_id', $this->branchId)->where('customer_id', $c->id)->receivable()->get()->sum(fn (Order $o) => $o->balance()), 2),
                'last_orders' => $orders->map(fn (Order $o) => [
                    'order' => $o->number, 'status' => $o->status_label, 'date' => $o->created_at->toDateString(), 'promised_date' => $o->promised_date?->toDateString(),
                    'total_pen' => (float) $o->total, 'balance_pen' => $o->balance(), 'products' => $o->items->map(fn ($i) => ($i->quantity + 0)." x {$i->fullDescription()}")->all(),
                ])->all(),
            ];
        })->all()] + ($found->isEmpty() ? ['note' => 'No hay clientes con ese nombre.'] : []);
    }

    /** Qué falta fabricar o comprar para cumplir los pedidos confirmados. */
    public function toMake(int $limit): array
    {
        $rows = app(OrderService::class)->toMake($this->branchId)->filter(fn ($r) => $r->missing > 0)->values();

        return ['products_count' => $rows->count(), 'units_missing' => (float) $rows->sum('missing'), 'products' => $rows->take($limit)->map(fn ($r) => [
            'product' => $r->name, 'missing' => $r->missing, 'ordered' => (float) $r->pending, 'in_stock' => (float) $r->stock, 'first_delivery_date' => $r->first_date,
        ])->all()];
    }

    private function name(?Customer $c): string
    {
        return $c ? ($this->shareNames ? $c->name : 'Cliente '.$c->id) : '-';
    }

    private function byName($query, string $name)
    {
        foreach (array_filter(preg_split('/\s+/', trim($name)) ?: []) as $word) {
            $query->where('name', 'like', '%'.addcslashes($word, '%_\\').'%');
        }

        return $query;
    }
}
