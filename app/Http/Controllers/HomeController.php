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
            'charts' => $manager ? $this->charts($report, $user->branch_id) : null,
            'upcoming' => $orders()->whereIn('status', Order::ACTIVE)->with('customer', 'items')->orderByDesc('is_urgent')->orderByRaw('promised_date IS NULL, promised_date')->orderBy('id')->limit(6)->get(),
            'today' => $manager ? $report->between($user->branch_id, today(), today()) : null,
            'cash' => $cash->currentFor($user),
            'late' => $orders()->whereIn('status', Order::ACTIVE)->whereDate('promised_date', '<', today())->count(),
            'forToday' => $orders()->whereIn('status', Order::ACTIVE)->whereDate('promised_date', today())->count(),
            'active' => $orders()->whereIn('status', Order::ACTIVE)->count(),
            'owed' => (float) $orders()->receivable()->selectRaw('COALESCE(SUM(owed_total - paid_amount), 0) as t')->value('t'),
            'overdue' => $orders()->receivable()->whereDate('payment_due_date', '<', today())->count(),
            'bikes' => $orders()->whereIn('status', Order::ACTIVE)->whereNotNull('bike')->whereNotNull('bike_arrived_on')->count(),
            'inside' => config('casamarket.orders_enabled') ? \App\Models\WorkshopIntake::where('branch_id', $user->branch_id)->where('status', 'inside')->count() : 0,
            'low' => $manager ? DB::table('products as p')
                ->leftJoin('product_stocks as s', fn ($j) => $j->on('s.product_id', '=', 'p.id')->where('s.branch_id', $user->branch_id))
                ->whereNull('p.deleted_at')->where('p.is_active', true)->where('p.track_stock', true)->where('p.min_stock', '>', 0)
                ->whereRaw('COALESCE(s.quantity, 0) <= p.min_stock')->count() : 0,
        ]);
    }

    private function charts(AccountsReport $report, int $branchId): array
    {
        $recent = $report->between($branchId, today()->subDays(13), today());
        $byDay = collect($recent['days'])->keyBy(fn ($d) => $d['date']->toDateString());
        $days = collect(range(13, 0))->map(function ($n) use ($byDay) {
            $date = today()->subDays($n);

            return ['label' => $date->locale('es')->translatedFormat('D d/m'), 'short' => $date->format('d'), 'value' => (float) ($byDay[$date->toDateString()]['in'] ?? 0)];
        })->all();

        // El mes hasta hoy contra los mismos días del mes pasado
        $previous = today()->subMonthNoOverflow();
        $month = $report->between($branchId, today()->startOfMonth(), today());
        $before = $report->between($branchId, $previous->copy()->startOfMonth(), $previous);

        return [
            'days' => $days, 'daysTotal' => round(array_sum(array_column($days, 'value')), 2), 'top' => self::niceMax(max(array_column($days, 'value'))),
            'month' => $month, 'before' => $before['collected'],
            'change' => $before['collected'] > 0 ? (int) round(($month['collected'] - $before['collected']) / $before['collected'] * 100) : null,
        ];
    }

    /** Tope redondo para la escala del gráfico: 870 → 1000, 1300 → 2000. */
    public static function niceMax(float $max): float
    {
        if ($max <= 0) {
            return 100;
        }
        $unit = 10 ** floor(log10($max));
        foreach ([1, 2, 4, 5, 10] as $step) {
            if ($max <= $step * $unit) {
                return $step * $unit;
            }
        }

        return 10 * $unit;
    }
}
