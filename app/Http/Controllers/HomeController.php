<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\AccountsReport;
use App\Services\CashService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Inicio simple: lo que se hace todos los días, en botones grandes. */
class HomeController extends Controller
{
    public function __invoke(Request $request, CashService $cash, AccountsReport $report): View
    {
        $user = $request->user();
        $orders = fn () => Order::where('branch_id', $user->branch_id);
        $manager = $user->role->value !== 'cashier';

        return view('home', [
            'manager' => $manager,
            'today' => $manager ? $report->between($user->branch_id, today(), today()) : null,
            'cash' => $cash->currentFor($user),
            'late' => $orders()->whereIn('status', Order::ACTIVE)->whereDate('promised_date', '<', today())->count(),
            'forToday' => $orders()->whereIn('status', Order::ACTIVE)->whereDate('promised_date', today())->count(),
            'active' => $orders()->whereIn('status', Order::ACTIVE)->count(),
            'owed' => (float) $orders()->receivable()->selectRaw('COALESCE(SUM(owed_total - paid_amount), 0) as t')->value('t'),
            'overdue' => $orders()->receivable()->whereDate('payment_due_date', '<', today())->count(),
            'low' => $manager ? DB::table('products as p')
                ->leftJoin('product_stocks as s', fn ($j) => $j->on('s.product_id', '=', 'p.id')->where('s.branch_id', $user->branch_id))
                ->whereNull('p.deleted_at')->where('p.is_active', true)->where('p.track_stock', true)->where('p.min_stock', '>', 0)
                ->whereRaw('COALESCE(s.quantity, 0) <= p.min_stock')->count() : 0,
        ]);
    }
}
