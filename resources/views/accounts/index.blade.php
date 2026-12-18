<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Cuentas</h2></x-slot>
    @php($money = fn ($v) => 'S/ '.number_format((float) $v, 2))
    <div class="mx-auto max-w-3xl space-y-4 p-4">
        @include('partials.flash')

        <nav class="grid grid-cols-3 gap-2" aria-label="Período">
            @foreach (['day' => 'Día', 'week' => 'Semana', 'month' => 'Mes'] as $key => $label)
                <a href="{{ route('accounts.index', ['period' => $key]) }}" @if ($period === $key) aria-current="page" @endif
                   class="rounded-xl border py-3 text-center font-semibold {{ $period === $key ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white' }}">{{ $label }}</a>
            @endforeach
        </nav>
        <div class="flex items-center justify-between gap-2">
            <a href="{{ route('accounts.index', ['period' => $period, 'date' => $previous]) }}" class="rounded-lg border border-gray-300 bg-white px-4 py-2">← Anterior</a>
            <b class="text-center">{{ $period === 'day' ? ($from->isToday() ? 'Hoy, ' : '').$from->format('d/m/Y') : $from->format('d/m').' al '.$to->format('d/m/Y') }}</b>
            @if ($next)<a href="{{ route('accounts.index', ['period' => $period, 'date' => $next]) }}" class="rounded-lg border border-gray-300 bg-white px-4 py-2">Siguiente →</a>@else<span class="w-24"></span>@endif
        </div>

        <section class="rounded-xl bg-white p-4 shadow">
            <dl class="space-y-2">
                <div class="flex justify-between"><dt>Cobrado</dt><dd class="font-semibold">{{ $money($r['collected']) }}</dd></div>
                @foreach ($r['methods'] as $m => $v)
                    <div class="flex justify-between pl-4 text-sm text-gray-600"><dt>{{ \App\Models\OrderPayment::METHODS[$m] }}</dt><dd>{{ $money($v) }}</dd></div>
                @endforeach
                @if ($r['other_income'] > 0)<div class="flex justify-between"><dt>Otros ingresos</dt><dd class="font-semibold">{{ $money($r['other_income']) }}</dd></div>@endif
                <div class="flex justify-between"><dt>Gastos</dt><dd class="font-semibold">− {{ $money($r['expenses']) }}</dd></div>
                <div class="flex justify-between border-t pt-2 text-xl"><dt class="font-semibold">Queda</dt><dd class="font-bold {{ $r['net'] < 0 ? 'text-red-700' : '' }}">{{ $money($r['net']) }}</dd></div>
            </dl>
            @if ($owed > 0)<a href="{{ route('orders.index', ['tab' => 'receivable']) }}" class="mt-3 block rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">Además te deben {{ $money($owed) }}. Ver quién</a>@endif
        </section>

        @if ($r['accounts'])
            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="mb-2 font-semibold">A qué cuenta llegó</h3>
                @foreach ($r['accounts'] as $a)<p class="flex justify-between gap-3 border-t py-2 text-sm first:border-0"><span class="min-w-0">{{ $a['name'] }}<span class="block text-xs text-gray-600">{{ $a['holder'] }}</span></span><b class="flex-none">{{ $money($a['total']) }}</b></p>@endforeach
                @if ($r['without_account'] > 0)<p class="flex justify-between gap-3 border-t py-2 text-sm"><span>Sin indicar la cuenta</span><b class="flex-none">{{ $money($r['without_account']) }}</b></p>@endif
                <p class="text-xs text-gray-600">Compáralo con tu Yape y tu banco. Las ventas rápidas no indican la cuenta.</p>
            </section>
        @endif

        <section class="rounded-xl bg-white p-4 shadow">
            <h3 class="mb-2 font-semibold">Vendido y entregado</h3>
            <p>{{ $r['sold_count'] }} {{ $r['sold_count'] === 1 ? 'entrega' : 'entregas' }} por <b>{{ $money($r['sold']) }}</b></p>
            @if ($r['sold'] > 0)
                <p class="mt-1 text-sm text-gray-600">Ganancia aproximada antes de otros gastos: <b>{{ $money($r['margin']) }}</b>@if ($r['without_cost'] > 0). Está inflada: {{ $r['without_cost'] }} {{ $r['without_cost'] === 1 ? 'producto no tiene' : 'productos no tienen' }} costo registrado.@else.@endif</p>
            @endif
            @if ($r['works'])
                <p class="mt-3 text-sm font-semibold">Trabajos extra</p>
                @foreach ($r['works'] as $x)<p class="flex justify-between gap-3 border-t py-2 text-sm"><span>{{ $x['name'] }} ({{ $x['qty'] + 0 }})</span><b class="flex-none">{{ $money($x['total']) }}</b></p>@endforeach
                <p class="text-xs text-gray-600">La ganancia no descuenta lo que gastaste en pintura, vinilos o envío: anótalo como gasto en Caja.</p>
            @endif
            @if ($r['top']->isNotEmpty())
                <p class="mt-3 text-sm font-semibold">Lo que más salió</p>
                @foreach ($r['top'] as $t)<p class="flex justify-between gap-3 border-t py-2 text-sm"><span class="min-w-0">{{ $t->description }}</span><b class="flex-none">{{ $t->qty + 0 }}</b></p>@endforeach
            @endif
        </section>

        @if ($period !== 'day' && $r['days'])
            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="mb-2 font-semibold">Día por día</h3>
                <table class="w-full text-sm"><thead class="text-left text-gray-600"><tr><th class="py-1">Día</th><th class="text-right">Entró</th><th class="text-right">Salió</th><th class="text-right">Queda</th></tr></thead>
                    <tbody>@foreach ($r['days'] as $d)
                        <tr class="border-t"><td class="py-2"><a class="text-indigo-600 underline" href="{{ route('accounts.index', ['period' => 'day', 'date' => $d['date']->toDateString()]) }}">{{ $d['date']->format('d/m') }}</a></td>
                            <td class="text-right">{{ number_format($d['in'], 2) }}</td><td class="text-right">{{ number_format($d['out'], 2) }}</td><td class="text-right font-semibold">{{ number_format($d['in'] - $d['out'], 2) }}</td></tr>
                    @endforeach</tbody></table>
            </section>
        @endif

        @if ($r['expense_rows']->isNotEmpty())
            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="mb-2 font-semibold">En qué se gastó</h3>
                @foreach ($r['expense_rows']->take(30) as $e)<p class="flex justify-between gap-3 border-t py-2 text-sm first:border-0"><span class="min-w-0">{{ \Illuminate\Support\Carbon::parse($e->day)->format('d/m') }} · {{ $e->concept }}</span><b class="flex-none">{{ $money($e->amount) }}</b></p>@endforeach
            </section>
        @endif

        @if ($r['closings']->isNotEmpty())
            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="mb-2 font-semibold">Cierres de caja</h3>
                @foreach ($r['closings'] as $c)<p class="flex justify-between gap-3 border-t py-2 text-sm first:border-0"><span>{{ $c->closed_at->format('d/m H:i') }} · contado {{ $money($c->closing_amount) }}</span><b class="{{ $c->difference != 0 ? 'text-red-700' : 'text-green-700' }}">{{ $c->difference == 0 ? 'Cuadró' : ($c->difference > 0 ? 'Sobró ' : 'Faltó ').$money(abs((float) $c->difference)) }}</b></p>@endforeach
            </section>
        @endif
        <p class="text-center text-xs text-gray-600">Los gastos se registran en <a class="text-indigo-600 underline" href="{{ route('cash.index') }}">Caja</a>, como egreso.</p>
    </div>
</x-app-layout>
