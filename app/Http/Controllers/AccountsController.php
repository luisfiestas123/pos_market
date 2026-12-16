<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\AccountsReport;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class AccountsController extends Controller
{
    public function __invoke(Request $request, AccountsReport $report): View
    {
        $data = $request->validate(['period' => ['nullable', 'in:day,week,month'], 'date' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01']]);
        $period = $data['period'] ?? 'day';
        $date = isset($data['date']) ? Carbon::createFromFormat('Y-m-d', $data['date'])->startOfDay() : today();

        [$from, $to, $previous, $next] = match ($period) {
            'week' => [$date->copy()->startOfWeek(Carbon::MONDAY), $date->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay(), $date->copy()->subWeek(), $date->copy()->addWeek()],
            'month' => [$date->copy()->startOfMonth(), $date->copy()->endOfMonth()->startOfDay(), $date->copy()->subMonthNoOverflow(), $date->copy()->addMonthNoOverflow()],
            default => [$date->copy(), $date->copy(), $date->copy()->subDay(), $date->copy()->addDay()],
        };

        $branchId = $request->user()->branch_id;

        return view('accounts.index', [
            'period' => $period, 'from' => $from, 'to' => $to,
            'previous' => $previous->toDateString(), 'next' => $to->lt(today()) ? $next->toDateString() : null,
            'r' => $report->between($branchId, $from, $to),
            'owed' => (float) Order::where('branch_id', $branchId)->receivable()->selectRaw('COALESCE(SUM(owed_total - paid_amount), 0) as t')->value('t'),
        ]);
    }
}
