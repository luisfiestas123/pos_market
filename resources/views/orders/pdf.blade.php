<!doctype html>
<html lang="es"><head><meta charset="utf-8">
<style>
    @page { margin: 32px 36px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
    table { width: 100%; border-collapse: collapse; }
    .items th { background: #eee; border-bottom: 1px solid #999; padding: 6px; text-align: left; }
    .items td { border-bottom: 1px solid #ddd; padding: 6px; }
    tr { page-break-inside: avoid; }
    .items .r, .r { text-align: right; }
</style></head><body>
<table><tr>
    <td style="width:60%; vertical-align:top;">
        <div style="font-size:17px; font-weight:bold;">{{ $company->trade_name ?: $company->legal_name }}</div>
        <div>{{ $company->address }}</div>
        @if ($company->phone)<div>Tel: {{ $company->phone }}</div>@endif
    </td>
    <td class="r" style="vertical-align:top;">
        <div style="font-size:15px; font-weight:bold;">{{ $order->status === 'quote' ? 'COTIZACIÓN' : 'PEDIDO' }} {{ $order->number }}</div>
        <div>Fecha: {{ $order->created_at->format('d/m/Y') }}</div>
        @if ($order->promised_date)<div>Entrega: {{ $order->promised_date->format('d/m/Y') }}</div>@endif
    </td>
</tr></table>
<p><b>Cliente:</b> {{ $order->customer->name }}@if ($order->customer->phone) · {{ $order->customer->phone }}@endif</p>
<table class="items">
    <thead><tr><th style="width:12%">Cant.</th><th>Descripción</th><th class="r" style="width:18%">Precio</th><th class="r" style="width:18%">Importe</th></tr></thead>
    <tbody>@foreach ($order->items as $i)
        <tr><td>{{ $i->quantity + 0 }}</td><td>{{ $i->description }}@if ($i->notes)<br><span style="color:#555;">{{ $i->notes }}</span>@endif</td><td class="r">{{ number_format($i->unit_price, 2) }}</td><td class="r">{{ number_format(round($i->quantity * $i->unit_price, 2), 2) }}</td></tr>
    @endforeach</tbody>
</table>
<table style="margin-top:10px;"><tr><td style="width:60%; vertical-align:top;">@if ($order->notes)<b>Notas:</b> {!! nl2br(e($order->notes)) !!}@endif</td><td><table>
    <tr><td style="font-size:14px;"><b>TOTAL</b></td><td class="r" style="font-size:14px;"><b>S/ {{ number_format($order->total, 2) }}</b></td></tr>
    @if ($order->status !== 'quote')
        @foreach ($order->payments->whereNull('voided_at') as $p)
            <tr><td>{{ $p->created_at->format('d/m/Y') }} {{ \App\Models\OrderPayment::METHODS[$p->method->value] }}</td><td class="r">- S/ {{ number_format($p->amount, 2) }}</td></tr>
        @endforeach
        <tr><td><b>Saldo</b></td><td class="r"><b>S/ {{ number_format($order->balance(), 2) }}</b></td></tr>
        @if ($order->payment_due_date && $order->balance() > 0)<tr><td>Pagar hasta</td><td class="r">{{ $order->payment_due_date->format('d/m/Y') }}</td></tr>@endif
    @endif
</table></td></tr></table>
@if ($order->status === 'cancelled')<p style="font-size:15px; font-weight:bold;">CANCELADO</p>@endif
@if (filled(config('casamarket.order_terms')))<p style="margin-top:22px;">{{ config('casamarket.order_terms') }}</p>@endif
<p style="font-size:9px; color:#555;">Documento interno. No es un comprobante de pago.</p>
</body></html>
