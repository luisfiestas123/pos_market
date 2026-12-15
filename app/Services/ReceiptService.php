<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\PrinterSetting;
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
            // Ancho que de verdad imprime la ticketera (Ajustes → Impresora): si el PDF es más ancho, se cortan los importes
            $setting = PrinterSetting::current();
            $width = $setting->printableWidthMm();
            $height = min($this->ticketHeight($sale, $width), $setting->pdfSheetMm() * 72 / 25.4);
            $points = fn (float $value): float => floor($value * 100) / 100; // hacia abajo: nunca más grande que el papel

            return Pdf::loadView('sales.pdf.ticket', $data)->setPaper([0, 0, $points($width * 72 / 25.4), $points($height)]);
        }

        return Pdf::loadView('sales.pdf.a4', $data)->setPaper('a4');
    }

    /** Alto del ticket en puntos según su contenido, contando los textos que ocupan más de una línea en ese ancho. */
    private function ticketHeight(Sale $sale, float $widthMm): float
    {
        $perLine = max(15, (int) floor(($widthMm - 4) * 0.62)); // caracteres que entran con la letra del ticket
        $extraLines = fn (?string $text, float $scale = 1): int => max(0, (int) ceil(mb_strlen((string) $text) * $scale / $perLine) - 1);
        $company = $sale->branch->company;

        $lines = $extraLines($company->trade_name, 1.4) + $extraLines($company->legal_name) + $extraLines($company->address)
            + $extraLines($sale->document_type->label(), 1.1) + $extraLines('Cliente: '.$sale->customer->name)
            + $extraLines('Cajero: '.$sale->user->name) + ($company->phone ? 1 : 0)
            + $extraLines(AmountInWords::soles((float) $sale->total), 0.9)
            + ($sale->document_type->requiresSunat() ? $extraLines(str_repeat('x', 50), 0.75) : $extraLines(str_repeat('x', 60), 0.8))
            + $sale->items->sum(fn ($item) => $extraLines($item->description, 1.2));

        return 330 + $sale->items->count() * 26 + $sale->payments->count() * 14
            + ($sale->discount_amount > 0 ? 28 : 0) + ($sale->change_amount > 0 ? 14 : 0) + $lines * 11;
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