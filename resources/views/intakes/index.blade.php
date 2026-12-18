<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Ingreso al taller</h2></x-slot>
    <div class="mx-auto max-w-3xl space-y-4 p-4">
        @include('partials.flash')
        <a href="{{ route('intakes.create') }}" class="block rounded-xl bg-green-600 py-4 text-center text-lg font-semibold text-white">Registrar ingreso de moto o piezas</a>
        <nav class="grid grid-cols-2 gap-2" aria-label="Ver">
            @foreach (['inside' => "En el taller ({$inside})", 'out' => 'Ya salieron'] as $key => $label)
                <a href="{{ route('intakes.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif class="rounded-xl border py-3 text-center font-semibold {{ $tab === $key ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white' }}">{{ $label }}</a>
            @endforeach
        </nav>
        <form class="flex gap-2"><input type="hidden" name="tab" value="{{ $tab }}">
            <input name="q" value="{{ request('q') }}" placeholder="Cliente, moto o placa" aria-label="Buscar" class="min-w-0 flex-1 rounded-lg border-gray-300 py-3"><button class="rounded-lg bg-ink px-4 text-white">Buscar</button></form>

        @forelse ($intakes as $i)
            @php($total = $i->brought()->count())
            @php($missing = $i->missingItems()->count())
            <a href="{{ route('intakes.show', $i) }}" class="block rounded-xl bg-white p-4 shadow hover:bg-gray-50">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0"><p class="font-semibold">{{ $i->title }}</p>
                        <p class="text-sm text-gray-600">{{ $i->customer->name }} · {{ $i->number }}{{ $i->order ? ' · Pedido '.$i->order->number : '' }}</p></div>
                    <span class="flex-none text-right text-sm text-gray-600">{{ $i->created_at->format('d/m/Y') }}@if ($i->isInside())<span class="block">hace {{ (int) $i->created_at->startOfDay()->diffInDays(today()) }} días</span>@endif</span>
                </div>
                <p class="mt-2 text-sm">
                    @if ($i->isInside()) {{ $total }} {{ $total === 1 ? 'cosa ingresada' : 'cosas ingresadas' }} · {{ $i->pendingCount() === $total ? 'salida sin revisar' : 'revisadas '.($total - $i->pendingCount()) }}
                    @else <span class="{{ $missing ? 'font-semibold text-red-700' : 'text-gray-700' }}">{{ $i->status_label }}</span>@endif
                    @if ($missing && $i->isInside())<b class="text-red-700"> · falta{{ $missing === 1 ? '' : 'n' }} {{ $missing }}</b>@endif
                </p>
            </a>
        @empty
            <p class="rounded-xl bg-white p-6 text-center text-gray-600 shadow">{{ request('q') ? 'No encontré nada con esa búsqueda.' : ($tab === 'inside' ? 'No hay motos ni piezas de clientes en el taller.' : 'Todavía no sale ninguna.') }}</p>
        @endforelse
        {{ $intakes->links() }}
    </div>
</x-app-layout>
