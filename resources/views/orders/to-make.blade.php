<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Por fabricar</h2></x-slot>
    <div class="mx-auto max-w-3xl space-y-4 p-4">
        @include('partials.flash')
        <p class="text-sm text-gray-600">Lo que falta entregar de los pedidos confirmados, menos lo que ya tienes en stock.</p>
        @forelse ($rows as $r)
            <div class="flex items-center justify-between gap-3 rounded-xl bg-white p-4 shadow">
                <div class="min-w-0">
                    <p class="font-medium">{{ $r->name }}</p>
                    <p class="text-sm text-gray-600">Pedidos: {{ $r->pending + 0 }} (en {{ $r->orders_count }}) · Stock: {{ $r->stock + 0 }}</p>
                    @if ($r->first_date)<p class="text-sm {{ $r->missing > 0 && $r->first_date < today()->toDateString() ? 'font-semibold text-red-700' : 'text-gray-600' }}">Primera entrega: {{ \Illuminate\Support\Carbon::parse($r->first_date)->format('d/m/Y') }}</p>@endif
                </div>
                <div class="flex-none text-right">
                    @if ($r->missing > 0)
                        <b class="text-2xl text-amber-800">{{ $r->missing + 0 }}</b><span class="block text-xs text-gray-600">por fabricar</span>
                    @else
                        <span class="rounded-full bg-green-100 px-3 py-1 text-sm text-green-900">Alcanza</span>
                    @endif
                </div>
            </div>
        @empty
            <p class="rounded-xl bg-white p-6 text-center text-gray-500 shadow">No hay nada pendiente.</p>
        @endforelse
        @if (config('casamarket.production_enabled') && auth()->user()->role->value !== 'cashier')
            <a href="{{ route('production.index') }}" class="block rounded-xl bg-green-600 px-4 py-3 text-center font-semibold text-white">Registrar lo que ya terminé</a>
        @endif
        <a href="{{ route('orders.index') }}" class="block text-center text-indigo-600">Volver a pedidos</a>
    </div>
</x-app-layout>
