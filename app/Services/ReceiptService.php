<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\Sale;
use App\Support\AmountInWords;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class ReceiptService
{
    /** @param 'a4'|'ticket' $format */
    public function pdf(Sale $sale, string $format = 'a4'): DomPdf
    {
        $sale->loadMissing('items', 'payments', 'customer', 'branch.company', 'user');

        $data = [
            'sale' => $sale,
            'company' => $sale->branch->company,
            'inWords' => AmountInWords::soles((float) $sale->total),
            'qr' => $this->qr($sale),
        ];

        if ($format === 'ticket') {
            // 80 mm de ancho; el alto crece con la cantidad de líneas
            $height = 330 + $sale->items->count() * 34 + $sale->payments->count() * 14 + ($sale->discount_amount > 0 ? 28 : 0);

            return Pdf::loadView('sales.pdf.ticket', $data)->setPaper([0, 0, 226.77, $height]);
        }

        return Pdf::loadView('sales.pdf.a4', $data)->setPaper('a4');
    }

    public function creditNotePdf(CreditNote $note): DomPdf
    {
        $note->loadMissing('sale.items', 'sale.customer', 'sale.branch.company');
        $sale = $note->sale;

        $content = implode('|', [
            $sale->branch->company->ruc, '07', $note->series, $note->number,
            number_format((float) $sale->igv_amount, 2, '.', ''), number_format((float) $sale->total, 2, '.', ''),
            $note->issue_date->format('Y-m-d'), $sale->customer->doc_type, $sale->customer->doc_number ?: '-',
        ]).'|';

        return Pdf::loadView('credit-notes.pdf', [
            'note' => $note, 'sale' => $sale, 'company' => $sale->branch->company,
            'inWords' => AmountInWords::soles((float) $sale->total),
            'qr' => base64_encode((string) QrCode::format('svg')->size(110)->margin(0)->generate($content)),
        ])->setPaper('a4');
    }

    /** Imagen SVG (base64) del QR del comprobante. */
    private function qr(Sale $sale): ?string
    {
        $content = $this->qrContent($sale);

        return $content === null ? null : base64_encode((string) QrCode::format('svg')->size(110)->margin(0)->generate($content));
    }

    /** Texto del QR según formato SUNAT (solo comprobantes electrónicos). También lo usa la ticketera. */
    public function qrContent(Sale $sale): ?string
    {
        if (! $sale->document_type->requiresSunat()) {
            return null;
        }

        $customer = $sale->customer;

        return implode('|', [
            $sale->branch->company->ruc,
            $sale->document_type->sunatCode(),
            $sale->series,
            $sale->number,
            number_format((float) $sale->igv_amount, 2, '.', ''),
            number_format((float) $sale->total, 2, '.', ''),
            $sale->issue_date->format('Y-m-d'),
            $customer->doc_type,
            $customer->doc_number ?: '-',
        ]).'|';
    }
}