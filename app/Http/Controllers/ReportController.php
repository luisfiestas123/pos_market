<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function sales(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $branchId = $request->user()->branch_id;
        $factor = 1 + (float) ($request->user()->branch->company->igv_rate ?? 18) / 100;

        $base = fn () => Sale::query()->where('branch_id', $branchId)->where('status', 'completed')
            ->whereBetween('issue_date', [$from, $to]);

        $totals = $base()->selectRaw('COUNT(*) as count, COALESCE(SUM(total),0) as total, COALESCE(SUM(igv_amount),0) as igv')->first();

        // Descuentos otorgados en el periodo, en total y por usuario (quién los aplicó)
        $discounts = $base()->where('discount_amount', '>', 0)
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(discount_amount),0) as total')->first();

        $byUserRows = $base()->where('discount_amount', '>', 0)
            ->selectRaw('user_id, COUNT(*) as count, SUM(total + discount_amount) as gross, SUM(discount_amount) as total')
            ->groupBy('user_id')->orderByDesc('total')->get();
        $names = User::whereIn('id', $byUserRows->pluck('user_id'))->pluck('name', 'id');
        $discountsByUser = $byUserRows->map(function ($r) use ($names) {
            $r->name = $names[$r->user_id] ?? '—';

            return $r;
        });

        $daily = $base()->selectRaw('issue_date, COUNT(*) as count, SUM(total) as total, SUM(igv_amount) as igv')
            ->groupBy('issue_date')->orderBy('issue_date')->get();

        $byType = $base()->selectRaw('document_type, COUNT(*) as count, SUM(total) as total')
            ->groupBy('document_type')->get();

        $byPayment = SalePayment::query()
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->where('sales.branch_id', $branchId)->where('sales.status', 'completed')
            ->whereBetween('sales.issue_date', [$from, $to])
            ->selectRaw('sale_payments.method, SUM(sale_payments.amount) as total')
            ->groupBy('sale_payments.method')->get();

        // Utilidad bruta referencial: venta sin IGV menos costo sin IGV (el costo se guarda con IGV)
        $profitExpr = 'sale_items.taxable_base - sale_items.quantity * sale_items.unit_cost / (CASE WHEN sale_items.igv_affectation = \'10\' THEN ? ELSE 1 END)';

        $itemsBase = fn () => SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.branch_id', $branchId)->where('sales.status', 'completed')
            ->whereBetween('sales.issue_date', [$from, $to]);

        $profit = (float) $itemsBase()->selectRaw("COALESCE(SUM($profitExpr),0) as profit", [$factor])->value('profit');

        $top = $itemsBase()
            ->selectRaw("sale_items.description, SUM(sale_items.quantity) as qty, SUM(sale_items.total) as total, SUM($profitExpr) as profit", [$factor])
            ->groupBy('sale_items.product_id', 'sale_items.description')
            ->orderByDesc('total')->limit(10)->get();

        return view('reports.sales', compact('from', 'to', 'totals', 'daily', 'byType', 'byPayment', 'top', 'profit', 'discounts', 'discountsByUser'));
    }

    /** Registro de ventas en CSV (compatible con Excel). */
    public function salesCsv(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $branchId = $request->user()->branch_id;

        return response()->streamDownload(function () use ($from, $to, $branchId) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para que Excel lea las tildes
            fputcsv($out, ['Fecha', 'Tipo', 'Comprobante', 'Doc. cliente', 'Cliente', 'Gravado', 'Exonerado', 'Inafecto', 'IGV', 'Total', 'Estado', 'SUNAT', 'Descuento', 'Motivo del descuento']);

            Sale::with('customer')
                ->where('branch_id', $branchId)->whereBetween('issue_date', [$from, $to])
                ->orderBy('id')
                ->chunk(500, function ($sales) use ($out) {
                    foreach ($sales as $s) {
                        fputcsv($out, [
                            $s->issue_date->format('Y-m-d'), $s->document_type->value, $s->full_number,
                            $s->customer?->doc_number, $s->customer?->name,
                            $s->taxable_amount, $s->exonerated_amount, $s->unaffected_amount, $s->igv_amount, $s->total,
                            $s->status === 'voided' ? 'anulada' : 'emitida', $s->sunat_status->value,
                            $s->discount_amount, $s->discount_reason,
                        ]);
                    }
                });
            fclose($out);
        }, "ventas_{$from}_{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0:string,1:string} */
    private function range(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return [
            Carbon::parse($data['from'] ?? now()->startOfMonth())->toDateString(),
            Carbon::parse($data['to'] ?? now())->toDateString(),
        ];
    }
}