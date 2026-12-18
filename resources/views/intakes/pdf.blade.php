@php($brought = $intake->brought())
@php($absent = $intake->absent())
@php($order = $intake->order)
<!doctype html>
<html lang="es"><head><meta charset="utf-8">
<style>
    @page { margin: 30px 34px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 11.5px; color: #000; }
    table { width: 100%; border-collapse: collapse; }
    h2 { font-size: 13px; margin: 13px 0 5px; }
    .data td { border: 1px solid #000; padding: 5px 7px; vertical-align: top; }
    .list th { background: #000; color: #fff; padding: 5px; font-size: 10.5px; border: 1px solid #000; }
    .list td { border: 1px solid #000; padding: {{ $brought->count() > 12 ? '2.5px 6px' : '6px' }}; vertical-align: middle; }
    .list tr, .keep { page-break-inside: avoid; }
    .box { width: 15px; height: 15px; border: 1.5px solid #000; margin: 0 auto; }
    .c { text-align: center; } .r { text-align: right; }
    .small { font-size: 9.5px; color: #333; }
    .tag { background: #000; color: #fff; font-weight: bold; padding: 2px 6px; }
</style></head><body>
<table><tr>
    <td><div style="font-size:18px; font-weight:bold;">INGRESO AL TALLER {{ $intake->number }}</div><div>{{ $company }}</div></td>
    <td class="r">@if ($intake->status === 'voided')<span class="tag">ANULADO</span>@elseif ($order?->is_urgent)<span class="tag">URGENTE</span>@endif<div class="small" style="margin-top:6px;">Impreso el {{ now()->format('d/m/Y H:i') }}</div></td>
</tr></table>
<table class="data" style="margin-top:8px;">
    <tr><td style="width:50%;"><span class="small">{{ $intake->kind === 'bike' ? 'Moto' : 'Ingresó' }}</span><br><b style="font-size:14px;">{{ $intake->title }}</b></td><td><span class="small">Cliente</span><br><b style="font-size:13px;">{{ $intake->customer->name }}</b></td></tr>
    <tr><td><span class="small">Ingresó</span><br>{{ $intake->created_at->format('d/m/Y H:i') }} · recibió {{ $intake->user->name }}</td><td><span class="small">Pedido</span><br>{{ $order ? $order->number.' · '.($order->promised_date ? 'entrega '.$order->promised_date->format('d/m/Y') : 'sin fecha de entrega') : 'Sin pedido todavía' }}</td></tr>
</table>

<h2>Lo que ingresó ({{ $brought->count() }})</h2>
<table class="list">
    <thead><tr><th style="width:24px;">N°</th><th style="width:34px;">Cant.</th><th>Pieza o accesorio</th><th style="width:30%;">Cómo llegó</th><th style="width:52px;">Taller</th><th style="width:52px;">Salida</th></tr></thead>
    <tbody>
    @foreach ($brought as $n => $i)
        <tr><td class="c">{{ $n + 1 }}</td><td class="c" style="font-size:14px;"><b>{{ $i->quantity }}</b></td><td><b>{{ $i->name }}</b></td><td>{{ $i->state() }}</td><td><div class="box"></div></td><td><div class="box"></div></td></tr>
    @endforeach
    {{-- Filas libres por si aparece algo más --}}
    @foreach ([1, 2] as $n)<tr><td style="height:15px;"></td><td></td><td></td><td></td><td><div class="box"></div></td><td><div class="box"></div></td></tr>@endforeach
    </tbody>
</table>
<p class="small" style="margin:4px 0 0;"><b>Taller:</b> marca al recibir la pieza para trabajarla. <b>Salida:</b> marca al embalar o entregar.</p>
@if ($absent->isNotEmpty())<p class="keep" style="border:1.5px solid #000; padding:6px 8px; margin:9px 0 0;"><b>LLEGÓ SIN:</b> {{ $absent->pluck('name')->implode(', ') }}</p>@endif
@if ($notes)<p class="keep" style="margin:9px 0 0;"><b>Observaciones:</b> {!! nl2br(e($notes)) !!}</p>@endif
@if ($works)
    <div class="keep"><h2>Trabajo pedido</h2>
        @foreach ($works as $w)
            <div style="margin-bottom:4px;">@if ($w['name'])<b>{{ $w['name'] }}</b>@endif{{ $w['notes'] ? ' ('.$w['notes'].')' : '' }}@foreach ($w['works'] as $x)<div style="padding-left:12px;">- {{ $x }}</div>@endforeach</div>
        @endforeach</div>
@endif
<table class="keep" style="margin-top:44px; font-size:10px;"><tr>
    @foreach (['Cliente: entregué conforme', 'Recibió en el taller', 'Revisó la salida'] as $s)<td style="width:30%; border-top:1px solid #000; text-align:center; padding-top:4px;">{{ $s }}<br><span class="small">Nombre y fecha</span></td>@if (! $loop->last)<td style="width:5%;"></td>@endif @endforeach
</tr></table>
@if ($photos)
    <h2 style="page-break-before: always;">Fotos al ingresar · {{ $intake->number }} · {{ $intake->title }}</h2>
    <table>@foreach (array_chunk($photos, 2) as $pair)<tr style="page-break-inside: avoid;">@foreach ($pair as $p)<td style="width:50%; height:235px; padding:4px; text-align:center; vertical-align:middle;"><img src="{{ $p }}" style="max-width:250px; max-height:225px;"></td>@endforeach @if (count($pair) === 1)<td></td>@endif</tr>@endforeach</table>
@endif
</body></html>
