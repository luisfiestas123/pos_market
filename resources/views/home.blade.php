<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Inicio</h2></x-slot>
    @php($money = fn ($v) => 'S/ '.number_format((float) $v, 2))
    <div class="mx-auto grid max-w-3xl grid-cols-1 gap-4 p-4 lg:max-w-7xl lg:grid-cols-3 lg:items-start">
    <div class="min-w-0 space-y-4">
        @include('partials.flash')

        @if ($cash && $cash->opened_at->lt(today()))
            <a href="{{ route('cash.index') }}" class="block rounded-xl bg-amber-100 px-4 py-3 text-amber-900">La caja sigue abierta desde el {{ $cash->opened_at->format('d/m') }}. <b>Toca aquí para contarla y cerrarla.</b></a>
        @endif
        @if ($late > 0)
            <a href="{{ route('orders.index') }}" class="block rounded-xl bg-red-100 px-4 py-3 text-red-900"><b>{{ $late }} {{ $late === 1 ? 'pedido atrasado' : 'pedidos atrasados' }}.</b> Ver cuáles</a>
        @endif

        <div class="grid grid-cols-2 gap-3">
            @if (config('casamarket.orders_enabled'))
                <a href="{{ route('orders.create') }}" class="col-span-2 rounded-2xl bg-green-600 p-6 text-center text-white"><span class="block text-2xl font-bold">Nuevo pedido</span><span class="text-green-50">Cotización, adelanto o crédito</span></a>
            @endif
            <a href="{{ route('pos.index') }}" class="rounded-2xl bg-ink p-5 text-center text-white"><span class="block text-xl font-bold">Venta rápida</span><span class="text-sm text-slate-300">Cliente de paso</span></a>
            @if ($manager && config('casamarket.production_enabled'))
                <a href="{{ route('production.index') }}" class="rounded-2xl bg-brand p-5 text-center text-ink"><span class="block text-xl font-bold">Entró al almacén</span><span class="text-sm">Fabricado o comprado</span></a>
            @endif
            @if (config('casamarket.orders_enabled'))
                <a href="{{ route('orders.index') }}" class="rounded-2xl bg-white p-5 text-center shadow"><span class="block text-xl font-bold">Pedidos ({{ $active }})</span><span class="text-sm text-gray-600">{{ $forToday > 0 ? $forToday.' para entregar hoy' : 'Ninguno para hoy' }}</span></a>
                <a href="{{ route('orders.index', ['tab' => 'receivable']) }}" class="rounded-2xl bg-white p-5 text-center shadow"><span class="block text-xl font-bold">Me deben</span><span class="text-sm {{ $overdue > 0 ? 'font-semibold text-red-700' : 'text-gray-600' }}">{{ $money($owed) }}{{ $overdue > 0 ? ' · '.$overdue.' vencido'.($overdue === 1 ? '' : 's') : '' }}</span></a>
                <a href="{{ route('intakes.index') }}" class="col-span-2 rounded-2xl bg-white p-5 text-center shadow"><span class="block text-xl font-bold">Ingreso al taller{{ $inside > 0 ? " ({$inside})" : '' }}</span><span class="text-sm text-gray-600">Motos y piezas de clientes</span></a>
            @endif
        </div>

        @if ($manager)
            <a href="{{ route('accounts.index') }}" class="block rounded-2xl bg-white p-5 shadow">
                <div class="flex items-baseline justify-between"><span class="font-semibold">Hoy</span><span class="text-sm text-indigo-600">Ver cuentas</span></div>
                <dl class="mt-2 grid grid-cols-3 gap-2 text-center">
                    <div><dt class="text-xs text-gray-600">Cobrado</dt><dd class="text-lg font-semibold">{{ $money($today['collected']) }}</dd></div>
                    <div><dt class="text-xs text-gray-600">Gastos</dt><dd class="text-lg font-semibold">{{ $money($today['expenses']) }}</dd></div>
                    <div><dt class="text-xs text-gray-600">Queda</dt><dd class="text-lg font-semibold">{{ $money($today['net']) }}</dd></div>
                </dl>
            </a>
        @endif
        @if ($bikes > 0)<a href="{{ route('orders.workshop', ['period' => 'all']) }}" class="block rounded-xl border border-gray-300 bg-white p-4 text-center">{{ $bikes }} {{ $bikes === 1 ? 'moto de cliente' : 'motos de clientes' }} en el taller</a>@endif
        <div class="grid grid-cols-2 gap-3 text-center">
            <a href="{{ route('cash.index') }}" class="rounded-xl border border-gray-300 bg-white p-4">{{ $cash ? 'Cerrar caja del día' : 'Caja cerrada' }}</a>
            @if ($manager)<a href="{{ route('inventory.index', $low > 0 ? ['low' => 1] : []) }}" class="rounded-xl border border-gray-300 bg-white p-4 {{ $low > 0 ? 'text-red-700' : '' }}">{{ $low > 0 ? $low.' con poco stock' : 'Ver stock' }}</a>@endif
        </div>
    </div>

    {{-- Gráficos y próximas entregas: a la derecha en computadora, debajo en la tablet --}}
    <div class="min-w-0 space-y-4 lg:col-span-2">
        @if ($charts)
            @php($m = $charts['month'])
            <section class="grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Este mes">
                @foreach ([
                    ['Cobrado este mes', $money($m['collected']), $charts['change'] === null ? 'Sin datos del mes pasado' : ($charts['change'] >= 0 ? '▲ ' : '▼ ').abs($charts['change']).'% que los mismos días del mes pasado'],
                    ['Gastos del mes', $money($m['expenses']), 'Queda '.$money($m['net'])],
                    ['Vendido y entregado', $money($m['sold']), $m['sold_count'].($m['sold_count'] === 1 ? ' entrega' : ' entregas')],
                    ['Ganancia aproximada', $money($m['margin']), $m['without_cost'] > 0 ? 'Inflada: '.$m['without_cost'].' sin costo' : 'Antes de gastos'],
                ] as [$label, $value, $note])
                    <div class="rounded-2xl bg-white p-4 shadow"><p class="text-sm text-gray-600">{{ $label }}</p><p class="text-xl font-semibold">{{ $value }}</p><p class="text-xs text-gray-600">{{ $note }}</p></div>
                @endforeach
            </section>

            <section class="rounded-2xl bg-white p-5 shadow" x-data="{ tip: '' }">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h3 class="font-semibold">Dinero que entró, últimos 14 días</h3>
                    <p class="text-sm text-gray-700" aria-live="polite" x-text="tip || @js('Total '.$money($charts['daysTotal']))"></p>
                </div>
                <div class="mt-4 flex gap-2">
                    <div class="flex h-48 w-14 flex-none flex-col justify-between text-right text-xs text-gray-600" aria-hidden="true"><span>{{ number_format($charts['top']) }}</span><span>{{ number_format($charts['top'] / 2) }}</span><span>0</span></div>
                    <div class="relative h-48 min-w-0 flex-1" @mouseleave="tip = ''">
                        <div class="pointer-events-none absolute inset-0 flex flex-col justify-between py-2" aria-hidden="true"><span class="border-t border-gray-200"></span><span class="border-t border-gray-200"></span><span class="border-t border-gray-400"></span></div>
                        <div class="absolute inset-0 flex items-end gap-0.5 py-2">
                            @foreach ($charts['days'] as $d)
                                @php($tip = $d['label'].': '.$money($d['value']))
                                <button type="button" aria-label="{{ $tip }}" @mouseenter="tip = @js($tip)" @focus="tip = @js($tip)" @click="tip = @js($tip)" class="group flex h-full flex-1 items-end justify-center">
                                    <span class="w-full max-w-[24px] rounded-t bg-indigo-600 group-hover:bg-indigo-800 group-focus:bg-indigo-800" style="height: {{ $d['value'] > 0 ? max(1, round($d['value'] / $charts['top'] * 100, 1)) : 0 }}%"></span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>
                <div class="ml-16 flex gap-0.5 text-center text-xs text-gray-600" aria-hidden="true">@foreach ($charts['days'] as $d)<span class="flex-1">{{ $d['short'] }}</span>@endforeach</div>
            </section>

            <div class="grid gap-4 lg:grid-cols-2">
                @foreach ([
                    ['Cómo te pagaron este mes', collect($m['methods'])->map(fn ($v, $k) => [\App\Models\OrderPayment::METHODS[$k], (float) $v, $money($v)])->values(), 'Todavía no hay cobros este mes.'],
                    ['Lo que más salió este mes', $m['top']->map(fn ($t) => [$t->description, (float) $t->qty, ($t->qty + 0).' und.'])->values(), 'Todavía no hay entregas este mes.'],
                ] as [$title, $bars, $empty])
                    <section class="rounded-2xl bg-white p-5 shadow">
                        <h3 class="mb-3 font-semibold">{{ $title }}</h3>
                        @forelse ($bars as [$name, $value, $text])
                            <div class="mt-3 text-sm" title="{{ $name }}: {{ $text }}">
                                <div class="flex justify-between gap-3"><span class="min-w-0 truncate">{{ $name }}</span><b class="flex-none font-semibold">{{ $text }}</b></div>
                                <div class="mt-1 h-2.5 rounded-r bg-indigo-600" style="width: {{ max(1, round($value / max(0.01, $bars->max(1)) * 100, 1)) }}%"></div>
                            </div>
                        @empty
                            <p class="text-sm text-gray-600">{{ $empty }}</p>
                        @endforelse
                    </section>
                @endforeach
            </div>
        @endif

        @if (config('casamarket.orders_enabled'))
            <section class="rounded-2xl bg-white p-5 shadow">
                <div class="mb-2 flex items-baseline justify-between"><h3 class="font-semibold">Próximas entregas</h3><a class="text-sm text-indigo-600 underline" href="{{ route('orders.workshop') }}">Imprimir para el taller</a></div>
                @forelse ($upcoming as $o)
                    <a href="{{ route('orders.show', $o) }}" class="flex items-center justify-between gap-3 border-t py-3 text-sm first:border-0 hover:bg-gray-50">
                        <span class="min-w-0">@if ($o->is_urgent)<span class="mr-1 rounded-full bg-red-700 px-2 py-0.5 text-xs text-white">Urgente</span>@endif<b class="font-semibold">{{ $o->customer->name }}</b> · {{ $o->status_label }}
                            <span class="block truncate text-gray-600">{{ $o->items->map(fn ($i) => ($i->quantity + 0).' × '.$i->description)->implode(', ') }}</span></span>
                        <span class="flex-none text-right {{ $o->promised_date?->lt(today()) ? 'font-semibold text-red-700' : '' }}">{{ $o->promised_date ? ($o->promised_date->isToday() ? 'Hoy' : $o->promised_date->format('d/m')).($o->promised_date->lt(today()) ? ' · atrasado' : '') : 'Sin fecha' }}
                            <span class="block font-normal text-gray-600">{{ $o->balance() > 0 ? 'Saldo '.$money($o->balance()) : 'Pagado' }}</span></span>
                    </a>
                @empty
                    <p class="text-sm text-gray-600">No hay pedidos en curso.</p>
                @endforelse
            </section>
        @endif
    </div>
    </div>
</x-app-layout>
