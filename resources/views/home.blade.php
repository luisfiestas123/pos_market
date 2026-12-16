<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Inicio</h2></x-slot>
    @php($money = fn ($v) => 'S/ '.number_format((float) $v, 2))
    <div class="mx-auto max-w-3xl space-y-4 p-4">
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
            <a href="{{ route('pos.index') }}" class="rounded-2xl bg-ink p-5 text-center text-white"><span class="block text-xl font-bold">Venta rápida</span><span class="text-sm text-slate-300">Paga y se lo lleva</span></a>
            @if ($manager && config('casamarket.production_enabled'))
                <a href="{{ route('production.index') }}" class="rounded-2xl bg-brand p-5 text-center text-ink"><span class="block text-xl font-bold">Entró al almacén</span><span class="text-sm">Fabricado o comprado</span></a>
            @endif
            @if (config('casamarket.orders_enabled'))
                <a href="{{ route('orders.index') }}" class="rounded-2xl bg-white p-5 text-center shadow"><span class="block text-xl font-bold">Pedidos ({{ $active }})</span><span class="text-sm text-gray-600">{{ $forToday > 0 ? $forToday.' para entregar hoy' : 'Ninguno para hoy' }}</span></a>
                <a href="{{ route('orders.index', ['tab' => 'receivable']) }}" class="rounded-2xl bg-white p-5 text-center shadow"><span class="block text-xl font-bold">Me deben</span><span class="text-sm {{ $overdue > 0 ? 'font-semibold text-red-700' : 'text-gray-600' }}">{{ $money($owed) }}{{ $overdue > 0 ? ' · '.$overdue.' vencido'.($overdue === 1 ? '' : 's') : '' }}</span></a>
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
        <div class="grid grid-cols-2 gap-3 text-center">
            <a href="{{ route('cash.index') }}" class="rounded-xl border border-gray-300 bg-white p-4">{{ $cash ? 'Cerrar caja del día' : 'Caja cerrada' }}</a>
            @if ($manager)<a href="{{ route('inventory.index', $low > 0 ? ['low' => 1] : []) }}" class="rounded-xl border border-gray-300 bg-white p-4 {{ $low > 0 ? 'text-red-700' : '' }}">{{ $low > 0 ? $low.' con poco stock' : 'Ver stock' }}</a>@endif
        </div>
    </div>
</x-app-layout>
