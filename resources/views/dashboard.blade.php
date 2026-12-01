<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Resumen</h2></x-slot>
    <div class="mx-auto max-w-5xl space-y-4 p-4">
        @include('partials.flash')

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded bg-white p-4 shadow">
                <div class="text-sm text-gray-500">Ventas de hoy</div>
                <div class="text-2xl font-bold">S/ {{ number_format($stats['today_total'], 2) }}</div>
                <div class="text-sm text-gray-500">{{ $stats['today_count'] }} comprobante(s)</div>
            </div>
            <div class="rounded bg-white p-4 shadow">
                <div class="text-sm text-gray-500">Caja</div>
                @if ($stats['cash_open'])
                    <div class="font-semibold text-green-700">Abierta</div>
                    <a href="{{ route('pos.index') }}" class="text-indigo-600">Ir al POS →</a>
                @else
                    <div class="font-semibold text-gray-700">Cerrada</div>
                    <a href="{{ route('cash.index') }}" class="text-indigo-600">Abrir caja →</a>
                @endif
            </div>
            @unless ($isCashier)
                <div class="rounded bg-white p-4 shadow">
                    <div class="text-sm text-gray-500">SUNAT</div>
                    <div class="text-sm">Pendientes/error: <b class="{{ $stats['sunat_pending'] ? 'text-orange-600' : '' }}">{{ $stats['sunat_pending'] }}</b></div>
                    <div class="text-sm">Rechazados: <b class="{{ $stats['sunat_rejected'] ? 'text-red-600' : '' }}">{{ $stats['sunat_rejected'] }}</b></div>
                    <a href="{{ route('sales.index', ['sunat' => 'error']) }}" class="text-sm text-indigo-600">Revisar →</a>
                </div>
                <div class="rounded bg-white p-4 shadow">
                    <div class="text-sm text-gray-500">Stock bajo</div>
                    <div class="text-2xl font-bold {{ $stats['low_stock'] ? 'text-red-600' : '' }}">{{ $stats['low_stock'] }}</div>
                    <a href="{{ route('inventory.index', ['low' => 1]) }}" class="text-sm text-indigo-600">Ver productos →</a>
                </div>
            @endunless
        </div>

        <div class="rounded bg-white p-4 shadow">
            <h3 class="mb-3 font-semibold">Últimos 7 días</h3>
            <div class="flex h-40 items-end gap-2">
                @foreach ($stats['days'] as $d)
                    <div class="flex flex-1 flex-col items-center justify-end">
                        <span class="mb-1 text-xs text-gray-500">{{ $d['total'] > 0 ? number_format($d['total'], 0) : '' }}</span>
                        <div class="w-full rounded-t bg-indigo-500" style="height: {{ max(2, round($d['total'] / $stats['max_day'] * 100)) }}%"></div>
                        <span class="mt-1 text-xs">{{ $d['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</x-app-layout>
