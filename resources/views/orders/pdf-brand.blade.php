@php($t = $theme)
@php($longest = max(array_map('mb_strlen', explode(' ', (string) $t['name'])) ?: [1]))
<!doctype html>
<html lang="es"><head><meta charset="utf-8">
<style>
    @page { margin: 28pt 0 124pt 0; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10.5pt; color: #111; margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    .page { position: fixed; top: -28pt; left: 0; width: 595.28pt; height: 841.89pt; z-index: -1; }
    .head { position: relative; margin-top: -28pt; height: 262pt; }
    .head img { position: absolute; top: 0; left: 0; width: 595.28pt; height: 259.3pt; }
    .title { position: absolute; top: 172pt; left: 92pt; width: 420pt; text-align: center; font-size: 19pt; font-weight: bold; font-style: italic; color: {{ $t['onMain'] }}; }
    .name { position: absolute; left: 26pt; width: 372pt; top: {{ mb_strlen((string) $t['name']) > 14 ? 34 : 58 }}pt; text-align: center; font-weight: bold; font-style: italic; line-height: 1.05; color: {{ $t['accent'] }}; font-size: {{ round(min(44, 372 / (0.82 * max(1, $longest, ceil(mb_strlen((string) $t['name']) / 2)))), 1) }}pt; }
    .foot { position: fixed; left: {{ $t['pattern'] === 'racing' ? 136 : 27 }}pt; top: {{ $t['slogan'] ? 734 : 742 }}pt; width: {{ $t['photo'] ? 285 : 430 }}pt; height: 60pt; font-weight: bold; font-style: italic; color: {{ $t['accent'] }}; }
    .info { position: absolute; top: 204pt; left: 27pt; width: 400pt; font-size: 10.5pt; font-weight: bold; }
    .info td { padding: 0 0 1pt; vertical-align: top; }
    .body { margin: 0 14pt; }
    .items { border: 2pt solid {{ $t['dark'] }}; }
    .items th { background: {{ $t['dark'] }}; color: {{ $t['accent'] }}; font-size: 12pt; padding: 5pt; border: 1pt solid {{ $t['dark'] }}; }
    .items td { background: #fff; border: 1pt solid {{ $t['dark'] }}; padding: 4pt 8pt; font-weight: bold; }
    .compact td { padding: 1.2pt 8pt; font-size: 9.5pt; }
    .compact .small { font-size: 7.5pt; }
    .items tr { page-break-inside: avoid; }
    .small { font-size: 8.5pt; font-weight: normal; color: #444; }
    .c { text-align: center; } .r { text-align: right; }
    .keep { page-break-inside: avoid; }
    .sum td { padding: 4pt 8pt; background: #fff; font-weight: bold; border-left: 2pt solid {{ $t['dark'] }}; border-right: 2pt solid {{ $t['dark'] }}; border-bottom: 1pt solid {{ $t['dark'] }}; }
    .sum .total td { background: {{ $t['main'] }}; color: {{ $t['onMain'] }}; font-size: 16pt; font-style: italic; padding: 6pt 10pt; border-bottom: 2pt solid {{ $t['dark'] }}; }
    .sum .total .money { background: {{ $t['dark'] }}; color: {{ $t['onDark'] }}; }
    .box { margin-top: 9pt; width: 420pt; border: 2pt solid {{ $t['main'] }}; border-radius: 9pt; background: #fff; padding: 6pt 8pt; }
    .tag { background: {{ $t['dark'] }}; color: {{ $t['accent'] }}; font-weight: bold; font-style: italic; padding: 3pt 10pt; border-radius: 5pt; font-size: 10.5pt; }
</style></head><body>
<img class="page" src="{{ $t['images']['page'] }}">
@if ($t['footer'])<div class="foot"><div style="font-size: {{ mb_strlen($t['footer']) > 26 ? 12 : 17 }}pt;">{{ mb_strtoupper(\Illuminate\Support\Str::limit($t['footer'], 52)) }}</div>@if ($t['slogan'])<div style="font-size: 11pt; font-weight: normal; margin-top: 3pt; color: {{ $t['onDark'] }};">{{ $t['slogan'] }}</div>@endif</div>@endif
<div class="head">
    <img src="{{ $t['images']['head'] }}">
    @if ($t['name'])<div class="name">{{ mb_strtoupper($t['name']) }}</div>@endif
    <div class="title">{{ $title }}</div>
    <table class="info">
        <tr><td style="width:62pt;">Cliente</td><td>: {{ $client }}</td></tr>
        @if ($moto)<tr><td>Moto</td><td>: {{ $moto }}</td></tr>@endif
        <tr><td>Fecha</td><td>: {{ $date }}</td></tr>
    </table>
</div>
<div class="body">
    <table class="items {{ count($lines) > 11 ? 'compact' : '' }}">
        <thead><tr><th style="width:44pt;">N°</th><th>DETALLE</th><th style="width:120pt;">PRECIO (S/)</th></tr></thead>
        <tbody>@foreach ($lines as $n => $line)
            <tr><td class="c">{{ $n + 1 }}</td><td>{{ $line['text'] }}@if ($line['note'])<div class="small">{{ $line['note'] }}</div>@endif</td><td class="r">{{ $line['amount'] > 0 ? number_format($line['amount'], 2) : 'Incluido' }}</td></tr>
        @endforeach</tbody>
    </table>
    <div class="keep">
        <table class="sum">
            <tr class="total"><td class="r">TOTAL:</td><td class="r money" style="width:170pt;">S/ {{ number_format($total, 2) }}</td></tr>
            @foreach ($payments as $p)<tr><td class="r">{{ $p['label'] }}</td><td class="r">- S/ {{ number_format($p['amount'], 2) }}</td></tr>@endforeach
            @if ($advance > 0)<tr><td class="r">ADELANTO PARA SEPARAR{{ $advancePercent ? ' ('.$advancePercent.')' : '' }}</td><td class="r">S/ {{ number_format($advance, 2) }}</td></tr>@endif
            @if ($balance !== null)<tr><td class="r" style="border-bottom:2pt solid {{ $t['dark'] }};">{{ $balance > 0 ? 'SALDO POR PAGAR'.($due ? ' (hasta el '.$due.')' : '') : 'SALDO' }}</td><td class="r" style="border-bottom:2pt solid {{ $t['dark'] }};">{{ $balance > 0 ? 'S/ '.number_format($balance, 2) : 'PAGADO' }}</td></tr>@endif
        </table>
        @if ($cancelled)<p style="font-size:18pt; font-weight:bold; color:#b00000; margin:8pt 0 0;">CANCELADO</p>@endif
    </div>
    @if ($delivery)
        <div class="box keep"><table><tr><td style="width:44pt;"><img src="{{ $t['images']['clock'] }}" style="width:36pt;"></td>
            <td><span class="tag">FECHA DE ENTREGA</span><div style="margin-top:5pt; font-size:13pt; font-weight:bold; font-style:italic;">{{ ucfirst($delivery) }}</div></td></tr></table></div>
    @endif
    @if ($remarks)
        <div class="box keep"><table><tr><td style="width:44pt; vertical-align:top;"><img src="{{ $t['images']['notes'] }}" style="width:32pt;"></td>
            <td><span class="tag">OBSERVACIONES</span>@foreach ($remarks as $t)<div style="margin-top:4pt; font-size:9.5pt;">• {{ $t }}</div>@endforeach</td></tr></table></div>
    @endif
    @if ($sign)
        <table class="keep" style="width:420pt; margin-top:40pt; font-size:9pt;"><tr><td style="width:45%; border-top:1pt solid #111; text-align:center;">Entregué mi moto conforme</td><td></td><td style="width:45%; border-top:1pt solid #111; text-align:center;">Recibió el taller</td></tr></table>
    @endif
    <p class="small" style="width:420pt; margin:8pt 0 0;">{{ $contact }}{{ $contact ? ' · ' : '' }}Documento interno. No es un comprobante de pago.</p>
</div>
</body></html>
