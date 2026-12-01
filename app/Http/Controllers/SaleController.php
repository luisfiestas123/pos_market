<?php

namespace App\Http\Controllers;

use App\Enums\SunatStatus;
use App\Exceptions\SaleException;
use App\Http\Requests\StoreSaleRequest;
use App\Jobs\SendSaleToSunat;
use App\Models\Sale;
use App\Services\ReceiptService;
use App\Services\SaleService;
use App\Services\SunatVoidService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class SaleController extends Controller
{
    public function __construct(
        private SaleService $sales,
        private ReceiptService $receipts,
        private SunatVoidService $voids,
    ) {}

    public function index(Request $request): View
    {
        $sales = $this->visible($request)
            ->with('customer', 'user')
            ->when($request->filled('type'), fn ($q) => $q->where('document_type', $request->type))
            ->when($request->filled('sunat'), fn ($q) => $q->where('sunat_status', $request->sunat))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('issue_date', '>=', $request->from))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('issue_date', '<=', $request->to))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('sales.index', compact('sales'));
    }

    public function store(StoreSaleRequest $request): JsonResponse
    {
        try {
            $sale = $this->sales->create($request->validated(), $request->user());
        } catch (DomainException $e) { // SaleException e InsufficientStockException
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'id' => $sale->id,
            'number' => $sale->full_number,
            'total' => $sale->total,
            'sunat_status' => $sale->sunat_status->value,
            'pdf_url' => route('sales.pdf', $sale),
        ], 201);
    }

    public function show(Request $request, Sale $sale): View
    {
        $this->authorizeView($request, $sale);

        return view('sales.show', [
            'sale' => $sale->load('items', 'payments', 'customer', 'user', 'sunatLogs', 'voidRequests'),
        ]);
    }

    public function pdf(Request $request, Sale $sale): Response
    {
        $this->authorizeView($request, $sale);

        $format = $request->query('format', $sale->document_type->value === 'factura' ? 'a4' : 'ticket');
        abort_unless(in_array($format, ['a4', 'ticket'], true), 422);

        return $this->receipts->pdf($sale, $format)->stream("{$sale->full_number}.pdf");
    }

    public function void(Request $request, Sale $sale): RedirectResponse
    {
        $this->authorizeView($request, $sale);
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        try {
            if ($sale->sunat_status === SunatStatus::Accepted) {
                $this->voids->request($sale, $request->user(), $data['reason']);

                return back()->with('status', 'Anulación enviada a SUNAT. El stock se devolverá cuando SUNAT la acepte.');
            }

            $this->sales->void($sale, $request->user(), $data['reason']);
        } catch (SaleException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'Venta anulada y stock devuelto.');
    }

    public function resend(Request $request, Sale $sale): RedirectResponse
    {
        $this->authorizeView($request, $sale);

        if (! in_array($sale->sunat_status, [SunatStatus::Pending, SunatStatus::Error], true)) {
            return back()->withErrors('Este comprobante no tiene un envío pendiente.');
        }

        SendSaleToSunat::dispatch($sale->id);

        return back()->with('status', 'Reenvío a SUNAT encolado.');
    }

    /** Ventas de mi sucursal; el cajero solo ve las suyas. */
    private function visible(Request $request): Builder
    {
        $user = $request->user();

        return Sale::query()
            ->where('branch_id', $user->branch_id)
            ->when($user->role->value === 'cashier', fn ($q) => $q->where('user_id', $user->id));
    }

    private function authorizeView(Request $request, Sale $sale): void
    {
        abort_unless($this->visible($request)->whereKey($sale->id)->exists(), 404);
    }
}
