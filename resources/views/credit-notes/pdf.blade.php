<!doctype html>
<html lang="es"><head><meta charset="utf-8">
<style>
    @page { margin: 28px 32px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #222; }
    table { width: 100%; border-collapse: collapse; }
    .box { border: 1.5px solid #222; padding: 10px; text-align: center; font-size: 12px; }
    .items th { background: #eee; border: 1px solid #999; padding: 4px; text-align: left; }
    .items td { border-bottom: 1px solid #ddd; padding: 4px; }
    .items .r, .r { text-align: right; } .muted { color: #666; font-size: 8px; }
</style></head><body>
<table><tr>
    <td style="width:60%; vertical-align: top;">
        <div style="font-size:15px; font-weight:bold;">{{ $company->trade_name ?: $company->legal_name }}</div>
        <div>{{ $company->legal_name }}</div>
        <div>{{ $company->address }}</div>
        <div>{{ implode(' - ', array_filter([$company->district, $company->province, $company->department])) }}</div>
    </td>
    <td style="width:40%;"><div class="box">
        <div>R.U.C. {{ $company->ruc }}</div>
        <div style="font-weight:bold; margin:4px 0;">NOTA DE CRÉDITO ELECTRÓNICA</div>
        <div>{{ $note->full_number }}</div>
    </div></td>
</tr></table>

<table style="margin-top:12px;">
    <tr><td style="width:22%"><b>Fecha de emisión</b></td><td>{{ $note->issue_date->format('d/m/Y') }} {{ substr($note->issue_time, 0, 5) }}</td></tr>
    <tr><td><b>Cliente</b></td><td>{{ $sale->customer->name }}</td></tr>
    <tr><td><b>{{ ['1'=>'DNI','4'=>'C.E.','6'=>'RUC','7'=>'Pasaporte'][$sale->customer->doc_type] ?? 'Doc.' }}</b></td><td>{{ $sale->customer->doc_number ?: '-' }}</td></tr>
    <tr><td><b>Documento que modifica</b></td><td>{{ $sale->document_type->label() }} {{ $sale->full_number }} del {{ $sale->issue_date->format('d/m/Y') }}</td></tr>
    <tr><td><b>Motivo</b></td><td>{{ \App\Models\CreditNote::REASONS[$note->reason_code] ?? '' }}: {{ $note->reason }}</td></tr>
    <tr><td><b>Moneda</b></td><td>SOLES (PEN)</td></tr>
</table>

<table class="items" style="margin-top:12px;">
    <thead><tr><th style="width:10%">Cant.</th><th style="width:8%">Unid.</th><th>Descripción</th><th class="r" style="width:18%">Importe</th></tr></thead>
    <tbody>
    @foreach ($sale->items as $i)
        <tr><td>{{ $i->quantity + 0 }}</td><td>{{ $i->unit_code }}</td><td>{{ $i->description }}</td><td class="r">{{ number_format($i->total, 2) }}</td></tr>
    @endforeach
    </tbody>
</table>

<table style="margin-top:10px;"><tr>
    <td style="width:60%; vertical-align: top;">
        <div><b>{{ $inWords }}</b></div>
        <img src="data:image/svg+xml;base64,{{ $qr }}" style="width:90px; margin-top:8px;">
        @if ($note->hash)<div class="muted">Hash: {{ $note->hash }}</div>@endif
        <div class="muted">Representación impresa de la nota de crédito electrónica. Consulte su validez en sunat.gob.pe</div>
    </td>
    <td style="width:40%;"><table>
        @if ($sale->taxable_amount > 0)<tr><td>Op. gravadas</td><td class="r">S/ {{ number_format($sale->taxable_amount, 2) }}</td></tr>@endif
        @if ($sale->exonerated_amount > 0)<tr><td>Op. exoneradas</td><td class="r">S/ {{ number_format($sale->exonerated_amount, 2) }}</td></tr>@endif
        @if ($sale->unaffected_amount > 0)<tr><td>Op. inafectas</td><td class="r">S/ {{ number_format($sale->unaffected_amount, 2) }}</td></tr>@endif
        <tr><td>IGV</td><td class="r">S/ {{ number_format($sale->igv_amount, 2) }}</td></tr>
        <tr><td><b>TOTAL</b></td><td class="r"><b>S/ {{ number_format($sale->total, 2) }}</b></td></tr>
    </table></td>
</tr></table>
@if ($note->status !== 'accepted')<div style="margin-top:12px; color:#c00; font-size:14px; font-weight:bold;">{{ $note->status === 'rejected' ? 'RECHAZADA POR SUNAT - SIN VALIDEZ' : 'PENDIENTE DE ACEPTACIÓN DE SUNAT' }}</div>@endif
</body></html>
