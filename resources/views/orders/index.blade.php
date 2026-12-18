<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Pedidos</h2></x-slot>
    @php($badge = ['quote' => 'bg-gray-100 text-gray-700', 'confirmed' => 'bg-blue-100 text-blue-900', 'in_progress' => 'bg-amber-100 text-amber-900', 'ready' => 'bg-green-100 text-green-900', 'delivered' => 'bg-gray-100 text-gray-700', 'cancelled' => 'bg-red-100 text-red-800'])
    <div class="mx-auto max-w-4xl space-y-4 p-4">
        @include('partials.flash')

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('orders.create') }}" class="flex-1 basis-full sm:basis-0 rounded-xl bg-green-600 px-4 py-3 text-center font-semibold text-white">Nuevo pedido o cotización</a>
            <a href="{{ route('orders.workshop') }}" class="rounded-xl border border-gray-300 bg-white px-4 py-3 text-center font-medium">Hoja del taller</a>
            <a href="{{ route('orders.to-make') }}" class="rounded-xl border border-gray-300 bg-white px-4 py-3 text-center font-medium">Por fabricar</a>
        </div>

        <nav class="flex gap-2 overflow-x-auto pb-1" aria-label="Filtro de pedidos">
            @foreach (['active' => 'En curso', 'quotes' => 'Cotizaciones', 'receivable' => 'Por cobrar', 'closed' => 'Cerrados'] as $key => $label)
                <a href="{{ route('orders.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                   class="flex-none whitespace-nowrap rounded-full border px-4 py-2 text-sm font-medium {{ $tab === $key ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white' }}">{{ $label }}@if (($counts[$key] ?? 0) > 0) ({{ $counts[$key] }})@endif</a>
            @endforeach
        </nav>

        <form class="flex gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input name="q" value="{{ request('q') }}" placeholder="Cliente, teléfono o número" class="min-w-0 flex-1 rounded-lg border-gray-300">
            <button class="rounded-lg bg-gray-800 px-4 text-white">Buscar</button>
        </form>

        @if ($tab === 'receivable')
            <p class="rounded-xl bg-white p-4 text-lg shadow">Te deben en total <b>S/ {{ number_format($debtTotal, 2) }}</b></p>
            @forelse ($debtors as $group)
                <section class="rounded-xl bg-white p-4 shadow">
                    <div class="flex items-baseline justify-between gap-3">
                        <h3 class="min-w-0 truncate font-semibold">{{ $group->first()->customer->name }}</h3>
                        <b class="flex-none">S/ {{ number_format($group->sum(fn ($o) => $o->balance()), 2) }}</b>
                    </div>
                    @foreach ($group as $o)
                        <div class="mt-2 flex flex-wrap items-center justify-between gap-2 border-t pt-2 text-sm">
                            <a href="{{ route('orders.show', $o) }}" class="text-indigo-600 underline">{{ $o->number }}</a>
                            <span class="{{ $o->isOverdue() ? 'font-semibold text-red-700' : 'text-gray-600' }}">{{ $o->payment_due_date ? ($o->isOverdue() ? 'Venció el ' : 'Vence el ').$o->payment_due_date->format('d/m/Y') : 'Sin fecha límite' }}</span>
                            <span>S/ {{ number_format($o->balance(), 2) }}</span>
                            <a href="{{ $o->whatsappUrl() }}" target="_blank" rel="noopener" class="rounded-lg border border-green-600 px-3 py-2 text-green-700">Recordar por WhatsApp</a>
                        </div>
                    @endforeach
                </section>
            @empty
                <p class="rounded-xl bg-white p-6 text-center text-gray-500 shadow">Nadie te debe por ahora.</p>
            @endforelse
        @else
            <div class="space-y-3">
                @forelse ($orders as $o)
                    @php($late = $o->isActive() && $o->promised_date && $o->promised_date->lt(today()))
                    <a href="{{ route('orders.show', $o) }}" class="block rounded-xl bg-white p-4 shadow hover:bg-gray-50">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate font-semibold">@if ($o->is_urgent && ($o->isActive() || $o->status === 'quote'))<span class="mr-1 rounded-full bg-red-700 px-2 py-0.5 text-xs font-medium text-white">Urgente</span>@endif{{ $o->customer->name }}@if ($o->hasBikeHere())<span class="ml-2 rounded-full bg-gray-200 px-2 py-0.5 text-xs font-medium">Moto en taller</span>@endif @if ($o->isActive() && $o->advancePending() > 0)<span class="ml-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900">Falta adelanto</span>@endif</p>
                                <p class="text-sm text-gray-600">{{ $o->number }} · {{ $o->items->take(2)->map(fn ($i) => ($i->quantity + 0).' '.$i->fullDescription())->implode(', ') }}{{ $o->items->count() > 2 ? ' y '.($o->items->count() - 2).' más' : '' }}</p>
                            </div>
                            <span class="flex-none rounded-full px-2 py-1 text-xs font-medium {{ $badge[$o->status] }}">{{ $o->status_label }}</span>
                        </div>
                        <div class="mt-2 flex flex-wrap justify-between gap-2 text-sm">
                            <span class="{{ $late ? 'font-semibold text-red-700' : 'text-gray-600' }}">{{ $o->promised_date ? ($late ? 'Debió entregarse el ' : 'Entrega ').$o->promised_date->format('d/m/Y') : 'Sin fecha de entrega' }}</span>
                            <span>Total S/ {{ number_format($o->total, 2) }}@if ($o->balance() > 0) · <b>Saldo S/ {{ number_format($o->balance(), 2) }}</b>@endif</span>
                        </div>
                    </a>
                @empty
                    <p class="rounded-xl bg-white p-6 text-center text-gray-500 shadow">No hay pedidos aquí.</p>
                @endforelse
            </div>
            {{ $orders->links() }}
        @endif
    </div>
</x-app-layout>
