<!doctype html>
<html lang="es"><head><meta charset="utf-8">
<style>
    @page { margin: {{ $my }}mm {{ $mx }}mm; }
    html, body { margin: 0; padding: 0; }
    body { font-family: DejaVu Sans, sans-serif; color: #000; }
    table { border-collapse: collapse; table-layout: fixed; }
    td { padding: 0; vertical-align: top; }
    .label { overflow: hidden; text-align: center; }
</style></head><body>
@foreach ($pages as $page)
    <div style="{{ $loop->last ? '' : 'page-break-after: always;' }}">
        <table style="width: {{ $cols * $w + ($cols - 1) * $gx }}mm;">
            @foreach ($page as $row)
                <tr style="height: {{ $h }}mm;">
                    @foreach ($row as $label)
                        <td style="width: {{ $w }}mm; height: {{ $h }}mm;">
                            @if ($label)
                                {{-- 0.4 mm menos que la etiqueta: evita que el PDF genere una página en blanco al final --}}
                                <div class="label" style="width: {{ $w }}mm; height: {{ $h - 0.4 }}mm;">
                                    <div style="padding-top: 0.8mm;">
                                        @if ($cfg['show_store'])
                                            <div style="height: {{ $cfg['h_store'] }}mm; overflow: hidden; font-size: {{ $cfg['fs_small'] }}pt; line-height: 1.1; font-weight: bold;">{{ $label['store'] }}</div>
                                        @endif
                                        @if ($cfg['show_datetime'])
                                            <div style="height: {{ $cfg['h_dt'] }}mm; overflow: hidden; font-size: {{ $cfg['fs_small'] }}pt; line-height: 1.1;">{{ $label['printed_at'] }}</div>
                                        @endif
                                        @if ($cfg['show_name'])
                                            <div style="height: {{ $cfg['h_name'] }}mm; overflow: hidden; font-size: {{ $cfg['fs_name'] }}pt; line-height: 1.1; font-weight: bold;">{{ $label['name'] }}</div>
                                        @endif
                                        @if ($cfg['show_category'])
                                            <div style="height: {{ $cfg['h_cat'] }}mm; overflow: hidden; font-size: {{ $cfg['fs_small'] }}pt; line-height: 1.1;">{{ $label['category'] !== '' ? $label['category'] : '—' }}</div>
                                        @endif
                                        <div style="height: {{ $cfg['h_bar'] }}mm;">
                                            <img src="data:image/svg+xml;base64,{{ $label['svg'] }}" style="width: {{ $cfg['bar_w'] }}mm; height: {{ $cfg['bar_h'] }}mm;">
                                        </div>
                                        @if ($cfg['show_code'])
                                            <div style="height: {{ $cfg['h_code'] }}mm; font-size: {{ $cfg['fs_code'] }}pt; line-height: 1;">{{ $label['value'] }}</div>
                                        @endif
                                        @if ($cfg['show_price'])
                                            <div style="height: {{ $cfg['h_price'] }}mm; font-size: {{ $cfg['fs_price'] }}pt; line-height: 1.1; font-weight: bold;">{{ $label['price'] }}</div>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </td>
                        @if (! $loop->last && $gx > 0)<td style="width: {{ $gx }}mm;"></td>@endif
                    @endforeach
                </tr>
                @if (! $loop->last && $gy > 0)<tr style="height: {{ $gy }}mm;"><td colspan="{{ $cols * 2 - 1 }}"></td></tr>@endif
            @endforeach
        </table>
    </div>
@endforeach
</body></html>
