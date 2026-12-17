<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Hoja del taller</h2></x-slot>
    @php($num = fn ($v) => $v + 0)
    <div class="mx-auto max-w-4xl space-y-4 p-4">
        @include('partials.flash')
        <nav class="grid grid-cols-4 gap-2" aria-label="Período">
            @foreach (['day' => 'Hoy', 'week' => 'Semana', 'month' => 'Mes', 'all' => 'Todo'] as $key => $label)
                <a href="{{ route('orders.workshop', ['period' => $key]) }}" @if ($period === $key) aria-current="page" @endif
                   class="rounded-xl border py-3 text-center font-semibold {{ $period === $key ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white' }}">{{ $label }}</a>
            @endforeach
        </nav>
        @if ($total > 0)
            <a href="{{ route('orders.workshop.pdf', ['period' => $period]) }}" target="_blank" class="block rounded-xl bg-green-600 py-4 text-center text-lg font-semibold text-white">Imprimir {{ $total }} {{ $total === 1 ? 'pedido' : 'pedidos' }}</a>
        @endif
        <p class="text-sm text-gray-600">Sin precios ni teléfonos. Lo urgente, lo atrasado y lo que no tiene fecha sale siempre. Los pedidos «Listo para entregar» ya no salen.</p>

        @forelse ($groups as $name => $orders)
            <h3 class="font-semibold {{ $loop->first && $name === 'Urgente o atrasado' ? 'text-red-700' : '' }}">{{ $name }} ({{ count($orders) }})</h3>
            @foreach ($orders as $o)
                <a href="{{ route('orders.show', $o['id']) }}" class="block rounded-xl bg-white p-4 shadow">
                    <div class="flex items-start justify-between gap-3">
                        <p class="min-w-0 font-semibold">{{ $o['number'] }} · {{ $o['customer'] }}
                            @if ($o['urgent'])<span class="ml-1 rounded-full bg-red-700 px-2 py-0.5 text-xs text-white">Urgente</span>@endif</p>
                        <span class="flex-none text-sm {{ $o['late'] ? 'font-semibold text-red-700' : 'text-gray-700' }}">{{ $o['date'] ? ($o['late'] ? 'Atrasado: ' : 'Entrega ').$o['date']->format('d/m') : 'Sin fecha' }}</span>
                    </div>
                    @foreach ($o['items'] as $i)
                        <p class="mt-2 border-t pt-2 text-sm"><b>{{ $num($i['pending']) }} × {{ $i['name'] }}</b>@if ($i['ready'] > 0) · {{ $i['make'] > 0 ? 'hacer '.$num($i['make']).', hay '.$num($i['ready']).' en almacén' : 'hay en almacén' }}@endif
                            @foreach ($i['works'] as $x)<span class="block">☐ {{ $x['name'] }}{{ $x['detail'] ? ': '.$x['detail'] : '' }}</span>@endforeach
                            @if ($i['notes'])<span class="block text-gray-700">{{ $i['notes'] }}</span>@endif</p>
                    @endforeach
                    @if ($o['bike'])<p class="mt-2 text-sm">Moto: <b>{{ $o['bike'] }}</b>{{ $o['bike_plate'] ? ' · '.$o['bike_plate'] : '' }} · {{ $o['bike_arrived_on'] ? 'en el taller' : 'aún no llega' }}</p>@endif
                    @if ($o['ship_to'])<p class="mt-1 text-sm">Enviar a: {{ $o['ship_to'] }}</p>@endif
                    @if ($o['notes'])<p class="mt-2 whitespace-pre-line rounded-lg bg-amber-50 p-2 text-sm">{{ $o['notes'] }}</p>@endif
                </a>
            @endforeach
        @empty
            <p class="rounded-xl bg-white p-6 text-center text-gray-600 shadow">No hay pedidos por hacer en este período.</p>
        @endforelse
    </div>
</x-app-layout>
