<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use App\Services\CashService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, CashService $cash): View
    {
        $user = $request->user();
        $isCashier = $user->role->value === 'cashier';

        $scope = fn () => Sale::query()
            ->where('branch_id', $user->branch_id)->where('status', 'completed')
            ->when($isCashier, fn ($q) => $q->where('user_id', $user->id));

        $today = $scope()->whereDate('issue_date', today());

        $last7 = $scope()->whereDate('issue_date', '>=', today()->subDays(6))
            ->selectRaw('issue_date, SUM(total) as total')->groupBy('issue_date')->pluck('total', 'issue_date');

        $days = collect(range(6, 0))->map(fn ($i) => today()->subDays($i))
            ->map(fn ($d) => ['label' => $d->format('d/m'), 'total' => (float) ($last7[$d->toDateString()] ?? 0)]);

        $stats = [
            'today_total' => (float) (clone $today)->sum('total'),
            'today_count' => (clone $today)->count(),
            'days' => $days,
            'max_day' => max(1, $days->max('total')),
            'cash_open' => $cash->currentFor($user),
        ];

        if (! $isCashier) {
            $stats['sunat_pending'] = Sale::where('branch_id', $user->branch_id)->whereIn('sunat_status', ['pending', 'error'])->where('status', 'completed')->count();
            $stats['sunat_rejected'] = Sale::where('branch_id', $user->branch_id)->where('sunat_status', 'rejected')->where('status', 'completed')->count();
            $stats['low_stock'] = Product::query()
                ->where('track_stock', true)->where('is_active', true)
                ->leftJoin('product_stocks', fn ($j) => $j->on('product_stocks.product_id', '=', 'products.id')->where('product_stocks.branch_id', $user->branch_id))
                ->whereRaw('COALESCE(product_stocks.quantity, 0) <= products.min_stock')
                ->count();
        }

        return view('dashboard', compact('stats', 'isCashier'));
    }
}
