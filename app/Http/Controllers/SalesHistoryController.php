<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Historial del modo simple: lo vendido y entregado, y aparte todo el dinero recibido (incluye adelantos). */
class SalesHistoryController extends Controller
{
    public function __invoke(Request $request): View
    {
        $f = $request->validate([
            'tab' => ['nullable', 'in:sales,payments'], 'period' => ['nullable', 'in:today,week,month'], 'q' => ['nullable', 'string', 'max:80'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $tab = $f['tab'] ?? 'sales';
        [$from, $to] = match ($f['period'] ?? null) {
            'today' => [today()->toDateString(), today()->toDateString()],
            'week' => [today()->startOfWeek()->toDateString(), today()->toDateString()],
            'month' => [today()->startOfMonth()->toDateString(), today()->toDateString()],
            default => [$f['from'] ?? null, $f['to'] ?? null],
        };
        $q = trim($f['q'] ?? '');
        $user = $request->user();
        $own = $user->role->value === 'cashier' ? $user->id : null; // el vendedor solo ve lo suyo

        $data = $tab === 'payments' ? $this->payments($user->branch_id, $own, $from, $to, $q) : $this->sales($user->branch_id, $own, $from, $to, $q);

        return view('sales.history', $data + [
            'tab' => $tab, 'period' => $f['period'] ?? null, 'q' => $q, 'from' => $f['from'] ?? null, 'to' => $f['to'] ?? null,
            'electronic' => Sale::where('branch_id', $user->branch_id)->whereIn('document_type', ['boleta', 'factura'])->exists(),
        ]);
    }

    private function sales(int $branchId, ?int $own, ?string $from, ?string $to, string $q): array
    {
        $like = '%'.addcslashes($q, '%_\\').'%';
        $query = Sale::where('branch_id', $branchId)
            ->when($own, fn ($w) => $w->where('user_id', $own))
            ->when($from, fn ($w) => $w->whereDate('issue_date', '>=', $from))
            ->when($to, fn ($w) => $w->whereDate('issue_date', '<=', $to))
            ->when($q !== '', fn ($w) => $w->where(fn ($o) => $o
                ->whereHas('customer', fn ($c) => $c->where('name', 'like', $like))
                ->orWhereHas('items', fn ($i) => $i->where('description', 'like', $like))
                ->when(preg_replace('/\D/', '', $q) !== '', fn ($n) => $n->orWhere('number', (int) preg_replace('/\D/', '', $q))->orWhere('order_id', (int) preg_replace('/\D/', '', $q)))));

        return [
            'total' => (float) (clone $query)->where('status', 'completed')->sum('total'),
            'rows' => $query->with('customer', 'user', 'items', 'payments', 'order')->latest('id')->paginate(25)->withQueryString(),
        ];
    }

    private function payments(int $branchId, ?int $own, ?string $from, ?string $to, string $q): array
    {
        $sales = DB::table('sale_payments as p')->join('sales as s', 's.id', '=', 'p.sale_id')
            ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')->join('users as u', 'u.id', '=', 's.user_id')
            ->where('s.branch_id', $branchId)->where('s.status', 'completed')->when($own, fn ($w) => $w->where('s.user_id', $own))
            ->selectRaw('p.id as id, s.id as sale_id, NULL as order_id, TIMESTAMP(s.issue_date, s.issue_time) as paid_at, c.name as customer, u.name as seller, p.method as method, p.amount as amount');
        $orders = DB::table('order_payments as p')->join('orders as o', 'o.id', '=', 'p.order_id')
            ->leftJoin('customers as c', 'c.id', '=', 'o.customer_id')->join('users as u', 'u.id', '=', 'p.user_id')
            ->where('o.branch_id', $branchId)->whereNull('p.voided_at')->when($own, fn ($w) => $w->where('p.user_id', $own))
            ->selectRaw('p.id as id, NULL as sale_id, o.id as order_id, p.created_at as paid_at, c.name as customer, u.name as seller, p.method as method, p.amount as amount');

        $query = DB::query()->fromSub($sales->unionAll($orders), 'x')
            ->when($from, fn ($w) => $w->where('paid_at', '>=', $from.' 00:00:00'))
            ->when($to, fn ($w) => $w->where('paid_at', '<=', $to.' 23:59:59'))
            ->when($q !== '', fn ($w) => $w->where('customer', 'like', '%'.addcslashes($q, '%_\\').'%'));

        return [
            'total' => (float) (clone $query)->sum('amount'),
            'rows' => $query->orderByDesc('paid_at')->orderByDesc('id')->paginate(25)->withQueryString(),
        ];
    }
}
