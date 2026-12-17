<!doctype html>
<html lang="es"><head><meta charset="utf-8">
<style>
    @page { margin: 0; }
    html, body { margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; color: #000; }
    /* 0.4 mm menos que la página: evita que el PDF genere una hoja en blanco al final de cada ticket */
    .ticket { width: {{ $pw }}mm; height: {{ $h - 0.4 }}mm; overflow: hidden; text-align: center; }
    .box { width: {{ $w - 2.4 }}mm; margin: 1mm auto 0 auto; padding: 1mm 0; @if ($cfg['show_border']) border: 0.2mm dotted #555; @endif }
    .row { overflow: hidden; }
</style></head><body>
@foreach ($labels as $label)
    <div class="ticket" style="{{ $loop->last ? '' : 'page-break-after: always;' }}">
        <div class="box">
            @if ($cfg['show_store'])
                <div class="row" style="height: {{ $sz['store'] }}mm; font-size: 10pt; font-weight: bold; line-height: 1.2;">{{ $label['store'] }}</div>
            @endif
            @if ($cfg['show_datetime'])
                <div class="row" style="height: {{ $sz['datetime'] }}mm; font-size: 8pt; line-height: 1.2;">Impreso: {{ $label['printed_at'] }}</div>
            @endif
            @if ($cfg['show_name'])
                <div class="row" style="height: {{ $sz['name'] }}mm; font-size: 10pt; font-weight: bold; line-height: 1.15;">{{ $label['name'] }}</div>
            @endif
            @if ($cfg['show_category'])
                <div class="row" style="height: {{ $sz['category'] }}mm; font-size: 10pt; font-weight: bold; line-height: 1.3; white-space: nowrap;">{{ $label['detail_title'] }}: {{ $label['detail'] !== '' ? $label['detail'] : '—' }}</div>
            @endif
            <div class="row" style="height: {{ $sz['bar'] }}mm;">
                <img src="data:image/svg+xml;base64,{{ $label['svg'] }}" style="width: {{ $cfg['bar_w'] }}mm; height: {{ $cfg['bar_h'] }}mm;">
            </div>
            @if ($cfg['show_code'])
                <div class="row" style="height: {{ $sz['code'] }}mm; font-size: 9pt; line-height: 1.2;">{{ $label['value'] }}</div>
            @endif
            @if ($cfg['show_price'])
                <div class="row" style="height: {{ $sz['price'] }}mm; font-size: 16pt; font-weight: bold; line-height: 1.1;">{{ $label['price'] }}</div>
            @endif
        </div>
    </div>
@endforeach
</body></html>