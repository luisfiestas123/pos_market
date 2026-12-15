<?php

namespace App\Http\Controllers;

use App\Exceptions\SaleException;
use App\Jobs\SendCreditNote;
use App\Models\CreditNote;
use App\Models\Sale;
use App\Services\CreditNoteService;
use App\Services\ReceiptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class CreditNoteController extends Controller
{
    public function __construct(private CreditNoteService $notes) {}

    public function store(Request $request, Sale $sale): RedirectResponse
    {
        $this->authorizeBranch($request, $sale);
        $data = $request->validate([
            'reason_code' => ['required', Rule::in(array_map('strval', array_keys(CreditNote::REASONS)))],
            'reason' => ['required', 'string', 'max:200'],
        ]);

        try {
            $note = $this->notes->issue($sale, $request->user(), $data['reason_code'], $data['reason']);
        } catch (SaleException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', "Nota de crédito {$note->full_number} en envío. La venta se anulará y el stock volverá cuando SUNAT la acepte.");
    }

    public function resend(Request $request, CreditNote $creditNote): RedirectResponse
    {
        $this->authorizeBranch($request, $creditNote->sale);
        if (! $creditNote->isOpen()) {
            return back()->withErrors('Esta nota de crédito no tiene un envío pendiente.');
        }
        SendCreditNote::dispatch($creditNote->id);

        return back()->with('status', 'Reenvío de la nota de crédito encolado.');
    }

    public function confirm(Request $request, CreditNote $creditNote): RedirectResponse
    {
        $this->authorizeBranch($request, $creditNote->sale);
        $data = $request->validate(['result' => ['required', 'in:accepted,not_found']]);

        try {
            $this->notes->confirm($creditNote, $data['result'] === 'accepted', $request->user());
        } catch (SaleException $e) {
            return back()->withErrors($e->getMessage());
        }

        return back()->with('status', 'Estado de la nota de crédito actualizado.');
    }

    public function pdf(Request $request, CreditNote $creditNote, ReceiptService $receipts): Response
    {
        $this->authorizeBranch($request, $creditNote->sale);

        return $receipts->creditNotePdf($creditNote)->stream("{$creditNote->full_number}.pdf");
    }

    private function authorizeBranch(Request $request, Sale $sale): void
    {
        abort_unless($sale->branch_id === $request->user()->branch_id, 404);
    }
}
