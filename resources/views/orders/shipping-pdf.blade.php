@php($frame = $theme['frame'] ?? '#161616')
@php($images = $theme['images'] ?? [])
<!doctype html>
<html lang="es"><head><meta charset="utf-8">
<style>
    @page { margin: 0; }
    body { font-family: Helvetica, sans-serif; color: #161616; margin: 0; }
    div, img { position: absolute; }
    .frame { left: 20pt; top: 20pt; width: 796pt; height: 549pt; border: 3pt solid {{ $frame }}; border-radius: 34pt; }
    .divider { left: 362pt; top: 22pt; width: 0; height: 551pt; border-left: 3pt solid {{ $frame }}; }
    .label { left: 384pt; width: 130pt; font-size: 25pt; font-weight: bold; }
    .value { left: 500pt; width: 300pt; height: 31pt; border-bottom: 1.5pt solid #161616; font-weight: bold; }
    .value span { position: absolute; left: 4pt; bottom: 3pt; width: 294pt; line-height: 1.1; }
</style></head><body>
{{-- Tamaño de letra según el largo, para que siempre entre --}}
@php($size = fn ($text, $lines = 1) => max(12, min(31, round($lines * 294 / (0.68 * max(1, mb_strlen($text))), 1))))
<div class="frame"></div>
<div class="divider"></div>
@if (isset($images['ship-logo']))
    <img src="{{ $images['ship-logo'] }}" style="left:38pt; top:46pt; width:308pt;">
@endif
@if (isset($images['ship-contact']))
    <img src="{{ $images['ship-contact'] }}" style="left:46pt; top:300pt; width:292pt;">
@else
    <div style="left:40pt; top:{{ isset($images['ship-logo']) ? 310 : 170 }}pt; width:305pt; text-align:center; font-size:{{ mb_strlen($company) > 26 ? 20 : (isset($images['ship-logo']) ? 24 : 34) }}pt; font-weight:bold;">{{ $company }}</div>
    <div style="left:40pt; top:{{ isset($images['ship-logo']) ? 400 : 330 }}pt; width:305pt; text-align:center; font-size:30pt; font-weight:bold;">{{ $companyPhone }}</div>
@endif
<div style="left:40pt; top:524pt; width:305pt; text-align:center; font-size:14pt;">Pedido {{ $number }}</div>
@foreach ($rows as $n => [$label, $value])
    @php($top = 50 + $n * 76)
    @php($tall = $label === 'Destino' || $label === 'Empresa')
    <div class="label" style="top:{{ $top }}pt;">{{ $label }}:</div>
    <div class="value" style="top:{{ $tall ? $top - 22 : $top }}pt; {{ $tall ? 'height:53pt;' : '' }}"><span style="font-size:{{ $size($value, $tall ? 1.7 : 1) }}pt;">{{ $value }}</span></div>
@endforeach
<div style="left:396pt; top:450pt; width:392pt; height:92pt; border:2pt solid #161616;"></div>
</body></html>
