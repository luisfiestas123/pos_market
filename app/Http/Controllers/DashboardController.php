<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Sale;
use App\Services\Assistant\SalesAnalytics;
use App\Services\CashService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** Un comprobante pendiente de envío debería salir en segundos: pasado este tiempo, el trabajador probablemente no está en marcha. */
    private const STALLED_PENDING_MINUTES = 10;

    /** Los errores de envío se reintentan cada 10 minutos: si siguen así tras este tiempo, SUNAT no responde o el programador está detenido. */
    private const STALE_ERROR_MINUTES = 30;

    public function __invoke(Request $request, CashService $cash): View
    {
        if (config('casamarket.simple_mode')) {
            return app()->call(HomeController::class);
        }

        $user = $request->user();
        $isCashier = $user->role->value === 'cashier';

        // Ventas de la sucursal; el cajero solo ve las suyas
        $scope = fn () => Sale::query()
            ->where('branch_id', $user->branch_id)->where('status', 'completed')
            ->when($isCashier, fn ($q) => $q->where('user_id', $user->id));

        $today = today();
        $time = now()->toTimeString();
        $monthRange = [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()];

        $todayTotal = (float) $scope()->whereDate('issue_date', $today)->sum('total');
        $todayCount = $scope()->whereDate('issue_date', $today)->count();

        // Se compara contra ayer HASTA LA MISMA HORA: contra el día completo hoy casi siempre saldría en rojo
        $yesterdaySoFar = (float) $scope()->whereDate('issue_date', $today->copy()->subDay())
            ->where('issue_time', '<=', $time)->sum('total');

        $month = $scope()->whereBetween('issue_date', $monthRange);
        $monthTotal = (float) (clone $month)->sum('total');
        $monthCount = (clone $month)->count();

        $last7 = $scope()->whereDate('issue_date', '>=', $today->copy()->subDays(6))
            ->selectRaw('issue_date, SUM(total) as total')->groupBy('issue_date')->pluck('total', 'issue_date');

        $days = collect(range(6, 0))->map(fn ($i) => $today->copy()->subDays($i))
            ->map(fn ($d) => ['label' => $d->format('d/m'), 'total' => (float) ($last7[$d->toDateString()] ?? 0)]);

        $stats = [
            'today_total' => $todayTotal,
            'today_count' => $todayCount,
            'yesterday_so_far' => $yesterdaySoFar,
            // null cuando ayer a esta hora no hubo ventas (no se puede calcular un porcentaje)
            'vs_yesterday' => $yesterdaySoFar > 0 ? round(($todayTotal - $yesterdaySoFar) / $yesterdaySoFar * 100, 1) : null,
            'month_total' => $monthTotal,
            'month_count' => $monthCount,
            'days' => $days,
            'max_day' => max(1, $days->max('total')),
            'cash_open' => $cash->currentFor($user),
        ];

        if (! $isCashier) {
            // Las mismas consultas que usan Reportes y el asistente: las cifras coinciden
            $analytics = new SalesAnalytics($user->branch_id, (float) ($user->branch->company->igv_rate ?? 18));

            $stats['discount_today'] = $analytics->summary($today->toDateString(), $today->toDateString())['discounts_total_pen'];
            $stats['profit_today'] = $analytics->summary($today->toDateString(), $today->toDateString())['estimated_gross_profit_pen'];
            $stats['profit_month'] = $analytics->summary($monthRange[0], $monthRange[1])['estimated_gross_profit_pen'];

            $sunat = $analytics->sunatStatus();
            $stats['sunat_accepted'] = $sunat['accepted'];
            $stats['sunat_pending'] = $sunat['pending'] + $sunat['error_will_retry'];
            $stats['sunat_rejected'] = $sunat['rejected'];

            // Aviso de envíos atascados
            $stalled = Sale::query()
                ->where('branch_id', $user->branch_id)->where('status', 'completed')
                ->where('sunat_status', 'pending')
                ->where('created_at', '<=', now()->subMinutes(self::STALLED_PENDING_MINUTES));
            $stats['sunat_stalled'] = (clone $stalled)->count();
            $stats['sunat_stalled_minutes'] = 0;
            if ($stats['sunat_stalled'] > 0) {
                $oldest = Carbon::parse((clone $stalled)->min('created_at'));
                $stats['sunat_stalled_minutes'] = (int) floor(abs($oldest->diffInMinutes(now())));
            }
            $stats['sunat_error_stale'] = Sale::query()
                ->where('branch_id', $user->branch_id)->where('status', 'completed')
                ->where('sunat_status', 'error')
                // Cada reintento actualiza updated_at: también cuenta la antigüedad de la venta
                ->where(fn ($q) => $q->where('updated_at', '<=', now()->subMinutes(self::STALE_ERROR_MINUTES))
                    ->orWhere('created_at', '<=', now()->subMinutes(self::STALE_ERROR_MINUTES)))
                ->count();

            $stats['low_stock'] = Product::query()
                ->where('track_stock', true)->where('is_active', true)
                ->leftJoin('product_stocks', fn ($j) => $j->on('product_stocks.product_id', '=', 'products.id')->where('product_stocks.branch_id', $user->branch_id))
                ->whereRaw('COALESCE(product_stocks.quantity, 0) <= products.min_stock')
                ->count();
            $stats['low_stock_items'] = $analytics->lowStock(5);
        }

        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Buenos días' : ($hour < 19 ? 'Buenas tardes' : 'Buenas noches');
        $firstName = Str::before(trim($user->name), ' ');
        $dateLabel = ucfirst(now()->locale('es')->translatedFormat('l j \d\e F \d\e Y'));

        return view('dashboard', compact('stats', 'isCashier', 'greeting', 'firstName', 'dateLabel'));
    }
}