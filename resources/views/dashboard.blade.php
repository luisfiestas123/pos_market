<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-xl font-bold text-ink">{{ $greeting }}, {{ $firstName }}</h2>
                <p class="text-sm text-gray-500">{{ $dateLabel }}</p>
            </div>
            <div class="flex items-center gap-3">
                @if ($stats['cash_open'])
                    <span class="rounded-full bg-green-100 px-3 py-1 text-sm font-medium text-green-800">Caja abierta</span>
                @else
                    <a href="{{ route('cash.index') }}" class="rounded-full bg-gray-100 px-3 py-1 text-sm font-medium text-gray-700 hover:bg-gray-200">Caja cerrada · Abrir</a>
                @endif
                <a href="{{ route('pos.index') }}" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Nueva venta</a>
            </div>
        </div>
    </x-slot>

    <div class="mx-auto max-w-7xl space-y-4 p-4 sm:px-6 lg:px-8">
        @include('partials.flash')

        @unless ($isCashier)
            {{-- Comprobantes que no salen hacia SUNAT --}}
            @if ($stats['sunat_stalled'] > 0)
                <div class="flex gap-3 rounded-xl border border-orange-300 bg-orange-50 p-4 text-sm text-orange-900" role="alert">
                    <svg class="mt-0.5 h-5 w-5 flex-none" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 9v4M12 17h.01M10.3 3.9L2.4 18a2 2 0 001.7 3h15.8a2 2 0 001.7-3L13.7 3.9a2 2 0 00-3.4 0z"/></svg>
                    <div>
                        <p class="font-semibold">{{ $stats['sunat_stalled'] }} comprobante(s) esperando envío a SUNAT desde hace {{ $stats['sunat_stalled_minutes'] }} minutos</p>
                        <p class="mt-1">Lo normal es que salgan en segundos. Casi siempre significa que el proceso de envíos no está en marcha. Quien administra el sistema debe abrir una terminal en la carpeta del sistema y ejecutar <code class="rounded bg-orange-100 px-1">php artisan queue:work</code> (o <code class="rounded bg-orange-100 px-1">composer run dev</code>). Al iniciarlo, los comprobantes pendientes se envían solos.</p>
                        <a href="{{ route('sales.index', ['sunat' => 'error']) }}" class="mt-2 inline-block font-medium text-orange-900 underline hover:text-orange-700">Ver comprobantes →</a>
                    </div>
                </div>
            @endif

            @if ($stats['sunat_error_stale'] > 0)
                <div class="flex gap-3 rounded-xl border border-yellow-300 bg-yellow-50 p-4 text-sm text-yellow-900" role="alert">
                    <svg class="mt-0.5 h-5 w-5 flex-none" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16h.01"/></svg>
                    <div>
                        <p class="font-semibold">{{ $stats['sunat_error_stale'] }} comprobante(s) con error de envío desde hace más de 30 minutos</p>
                        <p class="mt-1">Puede que SUNAT no esté respondiendo, o que el programador de tareas esté detenido (<code class="rounded bg-yellow-100 px-1">php artisan schedule:work</code>), que reintenta cada 10 minutos.</p>
                        <a href="{{ route('sales.index', ['sunat' => 'error']) }}" class="mt-2 inline-block font-medium text-yellow-900 underline hover:text-yellow-700">Ver comprobantes →</a>
                    </div>
                </div>
            @endif
        @endunless

        {{-- Indicadores principales --}}
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl border border-stone-200 bg-white p-5 shadow-sm">
                <div class="text-sm font-medium text-gray-500">Ventas de hoy</div>
                <div class="mt-1 text-2xl font-bold text-ink">S/ {{ number_format($stats['today_total'], 2) }}</div>
                <div class="mt-1 text-sm text-gray-500">{{ $stats['today_count'] }} comprobante(s)</div>
                <div class="mt-2 flex flex-wrap items-center gap-2">
                    @php($delta = $stats['vs_yesterday'])
                    @if ($delta === null)
                        <span class="text-xs text-gray-500">Sin ventas ayer a esta hora</span>
                    @else
                        <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold {{ $delta >= 0 ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">{{ $delta >= 0 ? '▲' : '▼' }} {{ abs($delta) }}%</span>
                        <span class="text-xs text-gray-500">vs ayer a esta hora (S/ {{ number_format($stats['yesterday_so_far'], 2) }})</span>
                    @endif
                </div>
            </div>

            <div class="rounded-xl border border-stone-200 bg-white p-5 shadow-sm">
                <div class="text-sm font-medium text-gray-500">Ventas del mes</div>
                <div class="mt-1 text-2xl font-bold text-ink">S/ {{ number_format($stats['month_total'], 2) }}</div>
                <div class="mt-1 text-sm text-gray-500">{{ $stats['month_count'] }} comprobante(s)</div>
            </div>

            @unless ($isCashier)
                <div class="rounded-xl border border-stone-200 bg-white p-5 shadow-sm">
                    <div class="text-sm font-medium text-gray-500">Utilidad estimada de hoy</div>
                    <div class="mt-1 text-2xl font-bold text-green-700">S/ {{ number_format($stats['profit_today'], 2) }}</div>
                    <div class="mt-1 text-sm text-gray-500">Del mes: S/ {{ number_format($stats['profit_month'], 2) }}</div>
                    @if ($stats['discount_today'] > 0)<div class="mt-1 text-sm text-amber-700">Descuentos de hoy: S/ {{ number_format($stats['discount_today'], 2) }}</div>@endif
                    <div class="mt-2 text-xs text-gray-400">Referencial: venta sin IGV menos último costo.</div>
                </div>
            @endunless

            <div class="rounded-xl border border-stone-200 bg-white p-5 shadow-sm">
                <div class="text-sm font-medium text-gray-500">Ticket promedio de hoy</div>
                <div class="mt-1 text-2xl font-bold text-ink">{{ $stats['today_count'] ? 'S/ '.number_format($stats['today_total'] / $stats['today_count'], 2) : '—' }}</div>
                <div class="mt-1 text-sm text-gray-500">Del mes: {{ $stats['month_count'] ? 'S/ '.number_format($stats['month_total'] / $stats['month_count'], 2) : '—' }}</div>
            </div>
        </div>

        <div class="grid gap-4 lg:grid-cols-3">
            {{-- Ventas de los últimos 7 días --}}
            <div class="rounded-xl border border-stone-200 bg-white p-5 shadow-sm lg:col-span-2">
                <h3 class="mb-4 font-semibold text-ink">Ventas de los últimos 7 días</h3>
                <div class="flex h-44 items-end gap-3">
                    @foreach ($stats['days'] as $d)
                        <div class="flex flex-1 flex-col items-center justify-end" title="{{ $d['label'] }}: S/ {{ number_format($d['total'], 2) }}">
                            <span class="mb-1 text-xs text-gray-500">{{ $d['total'] > 0 ? number_format($d['total'], 0) : '' }}</span>
                            <div class="w-full rounded-t {{ $loop->last ? 'bg-brand' : 'bg-stone-300' }}" style="height: {{ max(4, round($d['total'] / $stats['max_day'] * 140)) }}px"></div>
                            <span class="mt-1 text-xs {{ $loop->last ? 'font-semibold text-ink' : 'text-gray-500' }}">{{ $d['label'] }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="space-y-4">
                {{-- Caja --}}
                <div class="rounded-xl border border-stone-200 bg-white p-5 shadow-sm">
                    <div class="text-sm font-medium text-gray-500">Caja</div>
                    @if ($stats['cash_open'])
                        <div class="mt-1 flex items-center gap-2 font-semibold text-green-700"><span class="h-2.5 w-2.5 rounded-full bg-green-500"></span> Abierta</div>
                        <a href="{{ route('pos.index') }}" class="mt-2 inline-block text-sm font-medium text-indigo-600 hover:text-indigo-700">Ir al POS →</a>
                    @else
                        <div class="mt-1 flex items-center gap-2 font-semibold text-gray-700"><span class="h-2.5 w-2.5 rounded-full bg-gray-400"></span> Cerrada</div>
                        <a href="{{ route('cash.index') }}" class="mt-2 inline-block text-sm font-medium text-indigo-600 hover:text-indigo-700">Abrir caja →</a>
                    @endif
                </div>

                @unless ($isCashier)
                    {{-- SUNAT --}}
                    <div class="rounded-xl border border-stone-200 bg-white p-5 shadow-sm">
                        <div class="text-sm font-medium text-gray-500">SUNAT</div>
                        <dl class="mt-2 space-y-1 text-sm">
                            <div class="flex justify-between"><dt>Aceptados</dt><dd class="font-semibold">{{ $stats['sunat_accepted'] }}</dd></div>
                            <div class="flex justify-between"><dt>Pendientes o en reintento</dt><dd class="font-semibold {{ $stats['sunat_pending'] ? 'text-orange-600' : '' }}">{{ $stats['sunat_pending'] }}</dd></div>
                            <div class="flex justify-between"><dt>Rechazados</dt><dd class="font-semibold {{ $stats['sunat_rejected'] ? 'text-red-600' : '' }}">{{ $stats['sunat_rejected'] }}</dd></div>
                        </dl>
                        <a href="{{ route('sales.index', ['sunat' => 'error']) }}" class="mt-2 inline-block text-sm font-medium text-indigo-600 hover:text-indigo-700">Revisar →</a>
                    </div>
                @endunless
            </div>
        </div>

        @unless ($isCashier)
            {{-- Stock bajo --}}
            <div class="rounded-xl border border-stone-200 bg-white p-5 shadow-sm">
                <div class="flex items-center justify-between">
                    <h3 class="font-semibold text-ink">Stock bajo <span class="ml-1 rounded-full px-2 py-0.5 text-xs font-semibold {{ $stats['low_stock'] ? 'bg-red-100 text-red-700' : 'bg-green-100 text-green-800' }}">{{ $stats['low_stock'] }}</span></h3>
                    <a href="{{ route('inventory.index', ['low' => 1]) }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-700">Ver productos →</a>
                </div>
                @forelse ($stats['low_stock_items'] as $item)
                    <div class="flex items-center justify-between border-t border-stone-100 py-2 text-sm first:mt-3">
                        <span>{{ $item['product'] }}</span>
                        <span class="text-gray-500">Stock <b class="text-red-600">{{ $item['stock'] + 0 }}</b> · mínimo {{ $item['minimum'] + 0 }}</span>
                    </div>
                @empty
                    <p class="mt-3 text-sm text-gray-500">Todos los productos con control de stock están sobre su mínimo.</p>
                @endforelse
            </div>
        @endunless
    </div>
</x-app-layout>