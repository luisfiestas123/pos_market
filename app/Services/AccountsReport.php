<?php

namespace App\Services;

use App\Models\CashSession;
use App\Models\OrderPayment;
use App\Models\PaymentAccount;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Cuentas de un período: lo que entró, lo que salió y lo que se vendió. */
class AccountsReport
{
    public function between(int $branchId, Carbon $from, Carbon $to): array
    {
        $dates = [$from->toDateString(), $to->toDateString()];
        $times = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];

        // Cobrado: ventas directas + adelantos y abonos. La entrega de un pedido no suma aquí, porque su dinero está en los abonos
        $money = DB::table('sale_payments as p')->join('sales as s', 's.id', '=', 'p.sale_id')
            ->where('s.branch_id', $branchId)->where('s.status', 'completed')->whereBetween('s.issue_date', $dates)
            ->selectRaw('DATE(s.issue_date) as day, p.method, SUM(p.amount) as total')->groupByRaw('DATE(s.issue_date), p.method')->get()
            ->concat(DB::table('order_payments as p')->join('orders as o', 'o.id', '=', 'p.order_id')
                ->where('o.branch_id', $branchId)->whereNull('p.voided_at')->whereBetween('p.created_at', $times)
                ->selectRaw('DATE(p.created_at) as day, p.method, SUM(p.amount) as total')->groupByRaw('DATE(p.created_at), p.method')->get());

        // Las devoluciones por anulación no son gastos: esa venta o abono ya no está en «Cobrado»
        $movements = DB::table('cash_movements as m')->join('cash_sessions as c', 'c.id', '=', 'm.cash_session_id')
            ->where('c.branch_id', $branchId)->whereBetween('m.created_at', $times)
            ->where('m.concept', 'not like', 'Devolución por anulación de %')->where('m.concept', 'not like', 'Anulación de un abono del pedido %')
            ->selectRaw('DATE(m.created_at) as day, m.type, m.amount, m.concept')->orderBy('m.id')->get();

        $sales = DB::table('sales')->where('branch_id', $branchId)->where('status', 'completed')->whereBetween('issue_date', $dates);
        $items = DB::table('sale_items as i')->join('sales as s', 's.id', '=', 'i.sale_id')->leftJoin('products as p', 'p.id', '=', 'i.product_id')
            ->where('s.branch_id', $branchId)->where('s.status', 'completed')->whereBetween('s.issue_date', $dates);

        $collected = round((float) $money->sum('total'), 2);
        $expenses = round((float) $movements->where('type', 'expense')->sum('amount'), 2);
        $otherIncome = round((float) $movements->where('type', 'income')->sum('amount'), 2);
        $sold = round((float) (clone $sales)->sum('total'), 2);

        // A qué Yape o cuenta llegó cada pago de los pedidos, para compararlo con el celular y el banco
        $accounts = DB::table('order_payments as p')->join('orders as o', 'o.id', '=', 'p.order_id')->join('payment_accounts as a', 'a.id', '=', 'p.payment_account_id')
            ->where('o.branch_id', $branchId)->whereNull('p.voided_at')->whereBetween('p.created_at', $times)
            ->selectRaw('a.id, a.method, a.label, a.number, a.holder, SUM(p.amount) as total')->groupBy('a.id', 'a.method', 'a.label', 'a.number', 'a.holder')->orderByDesc('total')->get()
            ->map(fn ($a) => ['name' => (new PaymentAccount(['method' => $a->method, 'label' => $a->label, 'number' => $a->number]))->short, 'holder' => $a->holder, 'total' => round((float) $a->total, 2)])->all();
        $digital = (float) $money->whereIn('method', ['yape', 'plin', 'transfer'])->sum('total');

        // Pintado, stickers, instalación… de lo ya entregado
        $works = [];
        foreach ((clone $items)->whereNotNull('i.extras')->select('i.extras', 'i.quantity')->get() as $row) {
            foreach (json_decode($row->extras, true) ?: [] as $x) {
                $key = mb_strtolower($x['name']);
                $works[$key] ??= ['name' => $x['name'], 'qty' => 0.0, 'total' => 0.0];
                $works[$key]['qty'] += (float) $row->quantity;
                $works[$key]['total'] = round($works[$key]['total'] + (float) $row->quantity * (float) $x['price'], 2);
            }
        }

        $days = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $key = $d->toDateString();
            $in = round((float) $money->where('day', $key)->sum('total') + (float) $movements->where('day', $key)->where('type', 'income')->sum('amount'), 2);
            $out = round((float) $movements->where('day', $key)->where('type', 'expense')->sum('amount'), 2);
            if ($in > 0 || $out > 0) {
                $days[] = ['date' => $d->copy(), 'in' => $in, 'out' => $out];
            }
        }

        return [
            'collected' => $collected,
            'methods' => collect(OrderPayment::METHODS)->map(fn ($label, $m) => round((float) $money->where('method', $m)->sum('total'), 2))->filter()->sortDesc()->all(),
            'other_income' => $otherIncome,
            'expenses' => $expenses,
            'expense_rows' => $movements->where('type', 'expense')->sortByDesc('amount')->values(),
            'net' => round($collected + $otherIncome - $expenses, 2),
            'sold' => $sold,
            'sold_count' => (clone $sales)->count(),
            'margin' => round($sold - (float) (clone $items)->selectRaw('COALESCE(SUM(i.quantity * COALESCE(NULLIF(i.unit_cost, 0), p.cost_price, 0)), 0) as c')->value('c'), 2),
            'without_cost' => (clone $items)->whereRaw('COALESCE(NULLIF(i.unit_cost, 0), p.cost_price, 0) <= 0')->whereRaw("COALESCE(p.code, '') <> ?", [\App\Models\Product::SERVICE_CODE])->distinct()->count('i.product_id'),
            'accounts' => $accounts,
            'without_account' => max(0.0, round($digital - array_sum(array_column($accounts, 'total')), 2)),
            'works' => collect($works)->sortByDesc('total')->values()->all(),
            'top' => (clone $items)->selectRaw('COALESCE(MAX(p.name), MAX(i.description)) as description, SUM(i.quantity) as qty, SUM(i.total) as total')->groupBy('i.product_id')->orderByDesc('qty')->limit(5)->get(),
            'days' => $days,
            'closings' => CashSession::with('user')->where('branch_id', $branchId)->whereBetween('closed_at', $times)->orderByDesc('closed_at')->limit(60)->get(),
        ];
    }
}
