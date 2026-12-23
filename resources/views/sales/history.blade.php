<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Historial</h2></x-slot>
    @php($money = fn ($v) => 'S/ '.number_format((float) $v, 2))
    @php($methods = \App\Models\OrderPayment::METHODS)
    <div class="mx-auto max-w-7xl space-y-4 p-4">
        @include('partials.flash')

        <nav class="grid max-w-xl grid-cols-2 gap-2" aria-label="Qué ver">
            @foreach (['sales' => 'Ventas entregadas', 'payments' => 'Cobros y adelantos'] as $key => $label)
                <a href="{{ route('sales.index', ['tab' => $key] + request()->except('tab', 'page')) }}" @if ($tab === $key) aria-current="page" @endif
                   class="rounded-xl border py-3 text-center font-semibold {{ $tab === $key ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white' }}">{{ $label }}</a>
            @endforeach
        </nav>

        <form class="flex flex-wrap items-end gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            @foreach (['' => 'Todo', 'today' => 'Hoy', 'week' => 'Esta semana', 'month' => 'Este mes'] as $key => $label)
                <a href="{{ route('sales.index', array_filter(['tab' => $tab, 'q' => $q, 'period' => $key])) }}"
                   class="rounded-full border px-4 py-2 text-sm {{ (string) $period === $key && ($key !== '' || (! $from && ! $to)) ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white' }}">{{ $label }}</a>
            @endforeach
            <label class="text-sm">Desde<input type="date" name="from" value="{{ $from }}" class="block rounded-lg border-gray-300"></label>
            <label class="text-sm">Hasta<input type="date" name="to" value="{{ $to }}" class="block rounded-lg border-gray-300"></label>
            <input type="search" name="q" value="{{ $q }}" maxlength="80" placeholder="{{ $tab === 'sales' ? 'Cliente, producto o número' : 'Cliente' }}" aria-label="Buscar" class="min-w-0 flex-1 rounded-lg border-gray-300">
            <button class="rounded-lg bg-ink px-4 py-2 text-white">Buscar</button>
        </form>

        <p class="text-sm text-gray-700">{{ $rows->total() }} {{ $tab === 'sales' ? 'ventas' : 'cobros' }} por <b>{{ $money($total) }}</b>.
            @if ($tab === 'sales') Aquí sale lo que el cliente ya se llevó. Lo pendiente está en <a class="text-indigo-600 underline" href="{{ route('orders.index') }}">Pedidos</a>.@else Todo el dinero recibido: ventas, adelantos y abonos.@endif</p>

        <div class="overflow-x-auto rounded-xl bg-white shadow">
            @if ($tab === 'sales')
                <table class="cards w-full text-sm">
                    <thead class="bg-gray-50 text-left"><tr><th class="p-3">Fecha</th><th class="p-3">Cliente</th><th class="p-3">Qué llevó</th><th class="p-3">Origen</th><th class="p-3">Pago</th><th class="p-3 text-right">Total</th><th class="p-3"></th></tr></thead>
                    <tbody>
                    @forelse ($rows as $s)
                        <tr class="border-t align-top {{ $s->status === 'voided' ? 'text-gray-500' : '' }}">
                            <td class="whitespace-nowrap p-3" data-label="Fecha">{{ $s->issue_date->format('d/m/Y') }} <span class="text-xs text-gray-600 sm:block">{{ substr($s->issue_time, 0, 5) }}</span></td>
                            <td class="card-title p-3">{{ $s->customer?->name }}<span class="block text-xs text-gray-600">Atendió {{ $s->user?->name }}</span></td>
                            <td class="p-3" data-label="Llevó">@foreach ($s->items->take(3) as $i)<span class="block">{{ $i->quantity + 0 }} × {{ $i->description }}</span>@endforeach @if ($s->items->count() > 3)<span class="text-xs text-gray-600">y {{ $s->items->count() - 3 }} más</span>@endif</td>
                            <td class="whitespace-nowrap p-3" data-label="Origen">@if ($s->order)<a class="text-indigo-600 underline" href="{{ route('orders.show', $s->order) }}">Pedido {{ $s->order->number }}</a>@else Venta rápida @endif
                                @if ($electronic && $s->document_type->value !== 'ticket')<span class="block text-xs text-gray-600">SUNAT: {{ ['accepted' => 'aceptado', 'pending' => 'pendiente', 'rejected' => 'rechazado', 'error' => 'error', 'not_applicable' => '—'][$s->sunat_status->value] }}</span>@endif</td>
                            <td class="p-3" data-label="Pago">@if ($s->order){{ $s->order->balance() > 0 ? 'Falta '.$money($s->order->balance()) : 'Pagado' }}@else{{ $s->payments->map(fn ($p) => $methods[$p->method->value] ?? $p->method->value)->unique()->implode(' + ') ?: '—' }}@endif</td>
                            <td class="whitespace-nowrap p-3 text-right font-semibold" data-label="Total">{{ $money($s->total) }}
                                @if ($s->status === 'voided')<span class="block text-xs font-normal text-red-700">Anulada</span>@endif
                                @if ($s->discount_amount > 0)<span class="block text-xs font-normal text-amber-800">Desc. {{ $money($s->discount_amount) }}</span>@endif</td>
                            <td class="card-actions whitespace-nowrap p-3 text-right"><a class="text-indigo-600 underline" href="{{ route('sales.show', $s) }}">{{ $s->full_number }}</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-6 text-center text-gray-600">No hay ventas con este filtro.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            @else
                <table class="cards w-full text-sm">
                    <thead class="bg-gray-50 text-left"><tr><th class="p-3">Fecha</th><th class="p-3">Cliente</th><th class="p-3">Por</th><th class="p-3">Medio</th><th class="p-3">Cobró</th><th class="p-3 text-right">Monto</th></tr></thead>
                    <tbody>
                    @forelse ($rows as $p)
                        <tr class="border-t">
                            <td class="whitespace-nowrap p-3" data-label="Fecha">{{ \Illuminate\Support\Carbon::parse($p->paid_at)->format('d/m/Y H:i') }}</td>
                            <td class="card-title p-3">{{ $p->customer ?? '—' }}</td>
                            <td class="whitespace-nowrap p-3" data-label="Por">@if ($p->order_id)<a class="text-indigo-600 underline" href="{{ route('orders.show', $p->order_id) }}">Pedido {{ sprintf('P-%06d', $p->order_id) }}</a>@else<a class="text-indigo-600 underline" href="{{ route('sales.show', $p->sale_id) }}">Venta rápida</a>@endif</td>
                            <td class="p-3" data-label="Medio">{{ $methods[$p->method] ?? $p->method }}</td>
                            <td class="p-3" data-label="Cobró">{{ $p->seller }}</td>
                            <td class="whitespace-nowrap p-3 text-right font-semibold" data-label="Monto">{{ $money($p->amount) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-6 text-center text-gray-600">No hay cobros con este filtro.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            @endif
        </div>
        {{ $rows->links() }}
    </div>
</x-app-layout>
