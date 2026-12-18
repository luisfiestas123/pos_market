{{-- Lo que el cliente dejó en el taller por este pedido --}}
@php($inside = $order->intakes->filter(fn ($i) => $i->isInside()))
@if ($order->intakes->isNotEmpty())
    <section class="rounded-xl bg-white p-4 shadow">
        <div class="mb-2 flex items-center justify-between gap-2"><h3 class="font-semibold">Dejó en el taller</h3>@if ($order->isActive())<a href="{{ route('intakes.create', ['order' => $order->id]) }}" class="text-sm text-indigo-600 underline">Registrar otro ingreso</a>@endif</div>
        @foreach ($order->intakes as $i)
            <a href="{{ route('intakes.show', $i) }}" class="flex items-center justify-between gap-3 border-t py-3 text-sm first:border-0"><span class="min-w-0"><b class="font-semibold">{{ $i->title }}</b><span class="block text-gray-600">{{ $i->number }} · {{ $i->brought()->count() }} cosas</span></span>
                <span class="flex-none {{ $i->missingItems()->isNotEmpty() ? 'font-semibold text-red-700' : 'text-gray-700' }}">{{ $i->isInside() ? ($i->pendingCount() ? 'Falta revisar '.$i->pendingCount() : 'Revisado, falta cerrar') : $i->status_label }}</span></a>
        @endforeach
    </section>
@endif
