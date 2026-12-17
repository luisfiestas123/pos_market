<!doctype html>
<html lang="es"><head><meta charset="utf-8">
<style>
    @page { margin: 30px 34px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #000; }
    table { width: 100%; border-collapse: collapse; }
    h2 { font-size: 14px; margin: 16px 0 6px; border-bottom: 2px solid #000; padding-bottom: 3px; }
    .order { border: 1.5px solid #000; margin-bottom: 10px; page-break-inside: avoid; }
    .head td { background: #eee; padding: 6px 8px; border-bottom: 1px solid #000; }
    .item td { padding: 7px 8px; border-bottom: 1px solid #bbb; vertical-align: top; }
    .box { width: 14px; height: 14px; border: 1.5px solid #000; }
    .tag { background: #000; color: #fff; font-weight: bold; padding: 2px 6px; }
    .small { font-size: 10.5px; color: #333; }
    .notes { padding: 7px 8px; }
    .sum td { border-bottom: 1px solid #bbb; padding: 5px; }
    .r { text-align: right; }
</style></head><body>
@php($num = fn ($v) => $v + 0)
<table><tr>
    <td><div style="font-size:18px; font-weight:bold;">PEDIDOS PARA EL TALLER</div><div>{{ $title }}</div></td>
    <td class="r"><b>{{ $company }}</b><div class="small">Impreso el {{ now()->format('d/m/Y H:i') }}</div><div>{{ $total }} {{ $total === 1 ? 'pedido' : 'pedidos' }}</div></td>
</tr></table>
@forelse ($groups as $name => $orders)
    <h2>{{ $name }} ({{ count($orders) }})</h2>
    @foreach ($orders as $o)
        <div class="order">
            <table class="head"><tr>
                <td style="font-size:13px;"><b>{{ $o['number'] }}</b> · {{ $o['customer'] }}<div class="small">{{ $o['status'] }}</div></td>
                <td class="r" style="font-size:13px; width:42%;">@if ($o['urgent'])<span class="tag">URGENTE</span> @endif @if ($o['late'])<span class="tag">ATRASADO</span>@endif
                    <div style="{{ $o['urgent'] || $o['late'] ? 'margin-top:7px;' : '' }}">Entrega: <b>{{ $o['date'] ? $o['date']->locale('es')->translatedFormat('D d/m/Y') : 'sin fecha' }}</b></div></td>
            </tr></table>
            <table>
                @foreach ($o['items'] as $i)
                    <tr class="item">
                        <td style="width:18px;"><div class="box"></div></td>
                        <td style="width:34px; font-size:17px; font-weight:bold;">{{ $num($i['pending']) }}</td>
                        <td><b style="font-size:13px;">{{ $i['name'] }}</b>
                            @if ($i['motorcycles'])<div class="small">Moto: {{ $i['motorcycles'] }}</div>@endif
                            @if ($i['color'])<div class="small">Color: {{ $i['color'] }}</div>@endif
                            @if ($i['notes'])<div style="margin-top:3px;"><b>Detalle:</b> {{ $i['notes'] }}</div>@endif
                            @foreach ($i['works'] as $x)<table style="margin-top:4px;"><tr><td style="width:16px; padding:0; border:0;"><div class="box" style="width:10px; height:10px;"></div></td><td style="padding:0; border:0;"><b>{{ $x['name'] }}</b>{{ $x['detail'] ? ': '.$x['detail'] : '' }}</td></tr></table>@endforeach</td>
                        <td class="r" style="width:24%;">{{ $i['service'] ? 'Solo trabajo' : ($i['make'] > 0 ? 'Hacer '.$num($i['make']) : ($i['works'] ? 'Hay en almacén, falta el trabajo' : 'Ya hay en almacén')) }}@if (! $i['service'] && $i['ready'] > 0 && $i['make'] > 0)<div class="small">{{ $num($i['ready']) }} en almacén</div>@endif</td>
                    </tr>
                @endforeach
            </table>
            @if ($o['bike'])<div class="notes"><b>Moto del cliente:</b> {{ $o['bike'] }}{{ $o['bike_plate'] ? ' · Placa '.$o['bike_plate'] : '' }} · <b>{{ $o['bike_arrived_on'] ? 'EN EL TALLER desde el '.$o['bike_arrived_on']->format('d/m/Y') : 'AÚN NO LLEGA' }}</b>@if ($o['bike_notes'])<br>Cómo llegó: {!! nl2br(e($o['bike_notes'])) !!}@endif</div>@endif
            @if ($o['ship_to'])<div class="notes"><b>Enviar a:</b> {{ $o['ship_to'] }}</div>@endif
            @if ($o['notes'])<div class="notes"><b>Indicaciones:</b> {!! nl2br(e($o['notes'])) !!}</div>@endif
        </div>
    @endforeach
@empty
    <p>No hay pedidos por hacer.</p>
@endforelse
@if ($total > 1)
    <div style="page-break-inside: avoid;">
        <h2>Total de piezas</h2>
        <table class="sum">
            <tr><td><b>Pieza</b></td><td class="r" style="width:90px;"><b>Hacer</b></td><td class="r" style="width:110px;"><b>En almacén</b></td></tr>
            @foreach ($summary as $s)<tr><td>{{ $s['name'] }}</td><td class="r"><b>{{ $num($s['make']) }}</b></td><td class="r">{{ $num($s['ready']) }}</td></tr>@endforeach
        </table>
    </div>
@endif
</body></html>
