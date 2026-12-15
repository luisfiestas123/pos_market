<!doctype html>
<html lang="es"><head><meta charset="utf-8">
<style>
    @page { margin: 8px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #000; }
    table { width: 100%; border-collapse: collapse; }
    td { vertical-align: bottom; } td.r { white-space: nowrap; padding-left: 6px; }
    tr, .keep { page-break-inside: avoid; }
    .c { text-align: center; } .r { text-align: right; }
    .line { border-top: 1px dashed #000; margin: 5px 0; }
</style></head><body>
<div class="c">
    <div style="font-size:11px; font-weight:bold;">{{ $company->trade_name ?: $company->legal_name }}</div>
    <div>{{ $company->legal_name }}</div>
    <div>RUC {{ $company->ruc }}</div>
    <div>{{ $company->address }}</div>
    @if ($company->phone)<div>Tel: {{ $company->phone }}</div>@endif
    <div class="line"></div>
    <div style="font-weight:bold;">{{ mb_strtoupper($sale->document_type->label()) }}</div>
    <div style="font-weight:bold;">{{ $sale->full_number }}</div>
    @unless ($sale->document_type->requiresSunat())<div style="font-size:7px;">(Documento interno, no válido como comprobante de pago)</div>@endunless
</div>
<div class="line"></div>
<div>Fecha: {{ $sale->issue_date->format('d/m/Y') }} {{ substr($sale->issue_time, 0, 5) }}</div>
<div>Cliente: {{ $sale->customer->name }}</div>
@if ($sale->customer->doc_number)<div>{{ ['1'=>'DNI','4'=>'C.E.','6'=>'RUC','7'=>'PAS'][$sale->customer->doc_type] ?? 'Doc' }}: {{ $sale->customer->doc_number }}</div>@endif
<div>Cajero: {{ $sale->user->name }}</div>
@if ($sale->order_id && $sale->order)<div>Pedido: {{ $sale->order->number }} · Saldo del pedido: S/ {{ number_format($sale->order->balance(), 2) }}</div>@endif
<div class="line"></div>
<table>
    @foreach ($sale->items as $i)
        <tr><td>{{ $i->description }}<br>{{ $i->unit_code === 'KGM' ? number_format($i->quantity, 3).' kg' : ($i->quantity + 0) }} x {{ number_format($i->unit_price, 2) }}</td><td class="r">{{ number_format($sale->discount_amount > 0 ? round($i->quantity * $i->unit_price, 2) : $i->total, 2) }}</td></tr>
    @endforeach
</table>
<div class="keep">
<div class="line"></div>
<table>
    @if ($sale->discount_amount > 0)
        <tr><td>Subtotal</td><td class="r">{{ number_format($sale->subtotal_before_discount, 2) }}</td></tr>
        <tr><td>Descuento</td><td class="r">- {{ number_format($sale->discount_amount, 2) }}</td></tr>
    @endif
    @if ($sale->document_type->requiresSunat())
        @if ($sale->taxable_amount > 0)<tr><td>Op. gravadas</td><td class="r">{{ number_format($sale->taxable_amount, 2) }}</td></tr>@endif
        @if ($sale->exonerated_amount > 0)<tr><td>Op. exoneradas</td><td class="r">{{ number_format($sale->exonerated_amount, 2) }}</td></tr>@endif
        @if ($sale->unaffected_amount > 0)<tr><td>Op. inafectas</td><td class="r">{{ number_format($sale->unaffected_amount, 2) }}</td></tr>@endif
        <tr><td>IGV</td><td class="r">{{ number_format($sale->igv_amount, 2) }}</td></tr>
    @endif
    <tr><td style="font-size:11px;"><b>TOTAL S/</b></td><td class="r" style="font-size:11px;"><b>{{ number_format($sale->total, 2) }}</b></td></tr>
    @foreach ($sale->paymentLinesForReceipt() as $line)
        <tr><td>{{ $line['method'] === 'cash' && $sale->change_amount > 0 ? 'Efectivo recibido' : 'Pago '.['cash'=>'efectivo','card'=>'tarjeta','yape'=>'Yape','plin'=>'Plin','transfer'=>'transferencia','other'=>'otro'][$line['method']] }}</td><td class="r">{{ number_format($line['amount'], 2) }}</td></tr>
    @endforeach
    @if ($sale->change_amount > 0)
        <tr><td><b>Vuelto</b></td><td class="r"><b>{{ number_format($sale->change_amount, 2) }}</b></td></tr>
    @endif
</table>
<div class="line"></div>
<div style="font-size:7.5px;">{{ $inWords }}</div>
</div>
<div class="keep">
@if ($qr)
    <div class="c" style="margin-top:6px;"><img src="data:image/svg+xml;base64,{{ $qr }}" style="width:80px;"></div>
    @if ($sale->hash)<div class="c" style="font-size:6px; word-break: break-all;">Hash: {{ $sale->hash }}</div>@endif
    <div class="c" style="font-size:6.5px;">Representación impresa. Consulte en sunat.gob.pe</div>
@endif
<div class="c" style="margin-top:6px;">¡Gracias por su compra!</div>
@if ($sale->status === 'voided')<div class="c" style="font-size:14px; font-weight:bold;">ANULADO</div>@endif
</div>
</body></html>