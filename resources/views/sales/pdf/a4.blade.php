<!doctype html>
<html lang="es"><head><meta charset="utf-8">
<style>
    @page { margin: 28px 32px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #222; }
    table { width: 100%; border-collapse: collapse; }
    .box { border: 1.5px solid #222; padding: 10px; text-align: center; }
    .items th { background: #eee; border: 1px solid #999; padding: 4px; text-align: left; }
    .items td { border-bottom: 1px solid #ddd; padding: 4px; }
    .r { text-align: right; } .muted { color: #666; }
</style></head><body>
<table><tr>
    <td style="width:60%; vertical-align: top;">
        <div style="font-size:15px; font-weight:bold;">{{ $company->trade_name ?: $company->legal_name }}</div>
        <div>{{ $company->legal_name }}</div>
        <div>{{ $company->address }}</div>
        <div>{{ implode(' - ', array_filter([$company->district, $company->province, $company->department])) }}</div>
        @if ($company->phone)<div>Tel: {{ $company->phone }}</div>@endif
    </td>
    <td style="width:40%;">
        <div class="box">
            <div style="font-size:12px;">R.U.C. {{ $company->ruc }}</div>
            <div style="font-size:12px; font-weight:bold; margin:4px 0;">{{ mb_strtoupper($sale->document_type->label()) }}</div>
            <div style="font-size:12px;">{{ $sale->full_number }}</div>
        </div>
    </td>
</tr></table>

<table style="margin-top:12px;">
    <tr><td style="width:15%"><b>Fecha emisión</b></td><td>{{ $sale->issue_date->format('d/m/Y') }} {{ substr($sale->issue_time, 0, 5) }}</td></tr>
    <tr><td><b>Cliente</b></td><td>{{ $sale->customer->name }}</td></tr>
    <tr><td><b>{{ ['0'=>'Doc.','1'=>'DNI','4'=>'C.E.','6'=>'RUC','7'=>'Pasaporte'][$sale->customer->doc_type] ?? 'Doc.' }}</b></td><td>{{ $sale->customer->doc_number ?: '-' }}</td></tr>
    @if ($sale->customer->address)<tr><td><b>Dirección</b></td><td>{{ $sale->customer->address }}</td></tr>@endif
    <tr><td><b>Moneda</b></td><td>SOLES (PEN)</td></tr>
</table>

<table class="items" style="margin-top:12px;">
    <thead><tr><th style="width:8%">Cant.</th><th style="width:8%">Unid.</th><th>Descripción</th><th class="r" style="width:14%">P. unit.</th><th class="r" style="width:14%">Importe</th></tr></thead>
    <tbody>
    @foreach ($sale->items as $i)
        <tr><td>{{ $i->unit_code === 'KGM' ? number_format($i->quantity, 3) : $i->quantity + 0 }}</td><td>{{ $i->unit_code }}</td><td>{{ $i->description }}</td><td class="r">{{ number_format($i->unit_price, 2) }}</td><td class="r">{{ number_format($sale->discount_amount > 0 ? round($i->quantity * $i->unit_price, 2) : $i->total, 2) }}</td></tr>
    @endforeach
    </tbody>
</table>

<table style="margin-top:10px;"><tr>
    <td style="width:60%; vertical-align: top;">
        <div><b>{{ $inWords }}</b></div>
        @if ($qr)<img src="data:image/svg+xml;base64,{{ $qr }}" style="width:90px; margin-top:8px;">@endif
        @if ($sale->hash)<div class="muted" style="font-size:8px; margin-top:4px;">Hash: {{ $sale->hash }}</div>@endif
        @if ($sale->document_type->requiresSunat())<div class="muted" style="font-size:8px;">Representación impresa de la {{ $sale->document_type->label() }}. Consulte su validez en sunat.gob.pe</div>@endif
    </td>
    <td style="width:40%;">
        <table>
            @if ($sale->discount_amount > 0)
                <tr><td>Subtotal</td><td class="r">S/ {{ number_format($sale->subtotal_before_discount, 2) }}</td></tr>
                <tr><td>Descuento</td><td class="r">- S/ {{ number_format($sale->discount_amount, 2) }}</td></tr>
            @endif
            @if ($sale->taxable_amount > 0)<tr><td>Op. gravadas</td><td class="r">S/ {{ number_format($sale->taxable_amount, 2) }}</td></tr>@endif
            @if ($sale->exonerated_amount > 0)<tr><td>Op. exoneradas</td><td class="r">S/ {{ number_format($sale->exonerated_amount, 2) }}</td></tr>@endif
            @if ($sale->unaffected_amount > 0)<tr><td>Op. inafectas</td><td class="r">S/ {{ number_format($sale->unaffected_amount, 2) }}</td></tr>@endif
            <tr><td>IGV ({{ $company->igv_rate + 0 }}%)</td><td class="r">S/ {{ number_format($sale->igv_amount, 2) }}</td></tr>
            <tr><td style="font-size:12px;"><b>TOTAL</b></td><td class="r" style="font-size:12px;"><b>S/ {{ number_format($sale->total, 2) }}</b></td></tr>
        </table>
    </td>
</tr></table>
@if ($sale->status === 'voided')<div style="margin-top:12px; color:#c00; font-size:16px; font-weight:bold;">ANULADO</div>@endif
</body></html>