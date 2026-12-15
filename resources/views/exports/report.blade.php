<!doctype html>
<html lang="es"><head><meta charset="utf-8">
<style>
    @page { margin: 28px 32px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #222; }
    table { width: 100%; border-collapse: collapse; }
    .items th { background: #eee; border: 1px solid #999; padding: 4px; text-align: left; }
    .items td { border-bottom: 1px solid #ddd; padding: 4px; }
    .r { text-align: right; }
    .muted { color: #666; }
    .sum td { padding: 2px 0; }
</style></head><body>
<div style="font-size:15px; font-weight:bold;">{{ $d['company'] }}</div>
<div style="font-size:12px; font-weight:bold; margin-top:4px;">{{ $d['title'] }} · {{ $d['period'] }}</div>
<div class="muted">Generado el {{ $d['generated'] }}</div>

@if ($d['fmt_summary'])
    <table class="sum" style="margin-top:12px; width:55%;">
        @foreach ($d['fmt_summary'] as [$label, $value])
            <tr><td><b>{{ $label }}</b></td><td class="r">{{ $value }}</td></tr>
        @endforeach
    </table>
@endif

<table class="items" style="margin-top:12px;">
    <thead><tr>
        @foreach ($d['headings'] as [$label, $type])
            <th class="{{ $type === 'text' ? '' : 'r' }}">{{ $label }}</th>
        @endforeach
    </tr></thead>
    <tbody>
    @forelse ($d['fmt_rows'] as $values)
        <tr>
            @foreach ($values as $i => $value)
                <td class="{{ $d['headings'][$i][1] === 'text' ? '' : 'r' }}">{{ $value }}</td>
            @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ count($d['headings']) }}" class="muted">Sin datos en este periodo.</td></tr>
    @endforelse
    </tbody>
</table>
</body></html>
