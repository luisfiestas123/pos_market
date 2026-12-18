<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Ingreso {{ $intake->number }}</h2></x-slot>
    @php($brought = $intake->brought())
    @php($absent = $intake->absent())
    @php($missing = $intake->missingItems())
    <div class="mx-auto max-w-3xl space-y-4 p-4">
        @include('partials.flash')
        <section class="rounded-xl bg-white p-4 shadow">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0"><p class="text-lg font-semibold">{{ $intake->title }}</p>
                    <p class="text-sm text-gray-600">{{ $intake->customer->name }} · Recibió {{ $intake->user->name }} el {{ $intake->created_at->format('d/m/Y H:i') }}</p>
                    @if ($intake->order)<p class="text-sm"><a class="text-indigo-600 underline" href="{{ route('orders.show', $intake->order) }}">Pedido {{ $intake->order->number }}</a></p>@endif</div>
                <span class="flex-none rounded-full px-3 py-1 text-sm text-white {{ $missing->isNotEmpty() ? 'bg-red-700' : ($intake->status === 'out' ? 'bg-green-700' : 'bg-ink') }}">{{ $intake->status_label }}</span>
            </div>
            @if ($intake->notes)<p class="mt-3 whitespace-pre-line rounded-lg bg-gray-50 p-3 text-sm">{{ $intake->notes }}</p>@endif
            @if ($absent->isNotEmpty())<p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900"><b>Llegó sin:</b> {{ $absent->pluck('name')->implode(', ') }}</p>@endif
            @if (! $intake->isInside())<p class="mt-3 text-sm">{{ $intake->status === 'voided' ? 'Anulado' : 'Salida cerrada' }} el {{ $intake->out_at->format('d/m/Y H:i') }} por {{ $intake->outUser?->name }}{{ $intake->out_notes ? ': '.$intake->out_notes : '' }}</p>@endif
            <div class="mt-4 grid gap-2 sm:grid-cols-2">
                <a href="{{ route('intakes.pdf', $intake) }}" target="_blank" class="rounded-xl bg-ink px-4 py-3 text-center font-semibold text-white">PDF para el taller</a>
                @if ($intake->status !== 'voided')<a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="rounded-xl border border-green-600 px-4 py-3 text-center font-medium text-green-800">Enviar la lista al cliente</a>@endif
            </div>
        </section>

        @if ($orders->isNotEmpty())
            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="font-semibold">¿Es de alguno de estos pedidos?</h3>
                <p class="text-sm text-gray-600">Si lo unes, el sistema no dejará entregar ese pedido sin revisar la salida.</p>
                <div class="mt-2 space-y-2">@foreach ($orders as $o)<form method="POST" action="{{ route('intakes.link', $intake) }}">@csrf<input type="hidden" name="order_id" value="{{ $o->id }}"><button class="w-full rounded-lg border border-gray-400 px-4 py-3 text-left"><b>{{ $o->number }}</b> · {{ \Illuminate\Support\Str::limit($o->items->pluck('description')->implode(', '), 70) }}</button></form>@endforeach</div>
            </section>
        @endif

        {{-- Revisión de salida: sin botón «marcar todo», para que cada cosa se mire de verdad --}}
        <section class="rounded-xl bg-white p-4 shadow">
            <h3 class="font-semibold">{{ $intake->isInside() ? 'Revisión antes de entregar' : 'Lo que ingresó' }}</h3>
            @if ($intake->isInside())<p class="text-sm text-gray-600">Busca cada cosa y márcala. Puedes guardar y seguir después.</p>@endif
            <form method="POST" action="{{ route('intakes.review', $intake) }}" class="mt-2" x-data="{ busy: false }" @submit="busy ? $event.preventDefault() : busy = true">
                @csrf
                @foreach ($brought as $i)
                    @php($state = old("items.{$i->id}.state", $i->checked() ? ($i->missing() ? 'missing' : 'ok') : ''))
                    <div class="border-t py-3 first:border-0" x-data="{ state: @js((string) $state) }">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0 flex-1 basis-40"><p class="font-medium">{{ $i->quantity }} × {{ $i->name }}</p>
                                <p class="text-sm {{ $i->condition === 'ok' ? 'text-gray-600' : 'text-amber-800' }}">Llegó: {{ $i->state() }}</p>
                                @if ($i->checked())<p class="text-xs text-gray-600">{{ $i->missing() ? 'Falta'.($i->missing() === 1 ? '' : 'n').' '.$i->missing().': '.$i->out_notes : 'Está' }} · {{ $i->outUser?->name }}, {{ $i->out_at->format('d/m H:i') }}</p>@endif</div>
                            @if ($intake->isInside())
                                <input type="hidden" name="items[{{ $i->id }}][state]" :value="state">
                                <div class="flex gap-2">
                                    <button type="button" @click="state = 'ok'" :aria-pressed="state === 'ok'" :class="state === 'ok' ? 'border-green-600 bg-green-600 text-white' : 'border-gray-300 bg-white'" class="rounded-lg border px-4 py-3">Está</button>
                                    <button type="button" @click="state = 'missing'" :aria-pressed="state === 'missing'" :class="state === 'missing' ? 'border-red-700 bg-red-700 text-white' : 'border-gray-300 bg-white'" class="rounded-lg border px-4 py-3">Falta</button>
                                </div>
                            @endif
                        </div>
                        @if ($intake->isInside())
                            <div x-show="state === 'missing'" x-cloak class="mt-2 flex flex-wrap gap-2">
                                <label class="flex items-center gap-1 text-sm">¿Cuántas hay?<input type="number" inputmode="numeric" min="0" max="{{ $i->quantity - 1 }}" name="items[{{ $i->id }}][found]" value="{{ old("items.{$i->id}.found", $i->missing() ? $i->out_quantity : 0) }}" :disabled="state !== 'missing'" class="w-16 rounded-lg border-gray-300 text-center"></label>
                                <input name="items[{{ $i->id }}][note]" value="{{ old("items.{$i->id}.note", $i->out_notes) }}" :disabled="state !== 'missing'" :required="state === 'missing'" maxlength="150" placeholder="¿Qué pasó? ¿Quién lo vio último?" aria-label="Qué pasó" class="min-w-0 flex-1 basis-48 rounded-lg border-gray-300">
                            </div>
                        @endif
                    </div>
                @endforeach
                @if ($intake->isInside())
                    <div class="space-y-2 border-t pt-3">
                        @if ($missing->isNotEmpty())<label class="block text-sm">Qué se acordó por lo que falta (opcional)<input name="out_notes" value="{{ old('out_notes') }}" maxlength="300" class="mt-1 w-full rounded-lg border-gray-300"></label>@endif
                        <button name="action" value="save" class="w-full rounded-xl border border-ink py-3 font-semibold">Guardar revisión</button>
                        <button name="action" value="close" class="w-full rounded-xl bg-green-600 py-3 font-semibold text-white">Todo revisado: cerrar la salida</button>
                    </div>
                @endif
            </form>
        </section>

        @if ($intake->photos || $intake->status !== 'voided')
            <section class="space-y-3 rounded-xl bg-white p-4 shadow">
                <h3 class="font-semibold">Fotos</h3>
                @if ($intake->photos)<div class="grid grid-cols-3 gap-2 sm:grid-cols-4">@foreach ($intake->photos as $n => $path)<a href="{{ route('intakes.photo', [$intake, $n]) }}" target="_blank"><img src="{{ route('intakes.photo', [$intake, $n]) }}" alt="Foto {{ $n + 1 }} del ingreso" loading="lazy" class="aspect-square w-full rounded-lg object-cover"></a>@endforeach</div>@endif
                @php($free = \App\Models\WorkshopIntake::MAX_PHOTOS - count($intake->photos ?? []))
                @if ($free > 0 && $intake->status !== 'voided')
                    <form method="POST" action="{{ route('intakes.photos', $intake) }}" enctype="multipart/form-data" class="space-y-2" x-data="{ wait: false }" @photos-busy="wait = $event.detail">@csrf
                        @include('intakes.partials.photos', ['max' => $free])
                        <button :disabled="wait" class="w-full rounded-xl border border-ink py-3 font-medium disabled:opacity-50">Guardar fotos</button></form>
                @endif
            </section>
        @endif

        @if ($intake->isInside())
            <details class="rounded-xl bg-white p-4 shadow" @if ($errors->has('name') || old('name')) open @endif>
                <summary class="cursor-pointer font-semibold">Agregar algo que no se anotó</summary>
                <form method="POST" action="{{ route('intakes.items', $intake) }}" class="mt-3 grid gap-2 sm:grid-cols-4">@csrf
                    <input name="name" value="{{ old('name') }}" required maxlength="80" placeholder="¿Qué es?" aria-label="Qué es" class="rounded-lg border-gray-300 sm:col-span-2">
                    <input type="number" name="quantity" value="{{ old('quantity', 1) }}" min="1" max="999" aria-label="Cantidad" class="rounded-lg border-gray-300">
                    <select name="condition" aria-label="Estado" class="rounded-lg border-gray-300">@foreach (\App\Models\WorkshopIntakeItem::CONDITIONS as $k => $v)<option value="{{ $k }}" @selected(old('condition') === $k)>{{ $v }}</option>@endforeach</select>
                    <input name="notes" value="{{ old('notes') }}" maxlength="150" placeholder="Detalle (opcional)" aria-label="Detalle" class="rounded-lg border-gray-300 sm:col-span-4">
                    <button class="rounded-xl bg-ink py-3 font-semibold text-white sm:col-span-4">Agregar</button></form>
            </details>
            @if ($canManage)
                <details class="rounded-xl bg-white p-4 shadow"><summary class="cursor-pointer text-red-700">Anular este ingreso</summary>
                    <form method="POST" action="{{ route('intakes.void', $intake) }}" class="mt-3 space-y-2">@csrf<p class="text-sm text-gray-600">Úsalo si se registró por error. No se borra: queda con el motivo y tu nombre.</p>
                        <input name="reason" required maxlength="200" placeholder="Motivo" aria-label="Motivo" class="w-full rounded-lg border-gray-300"><button class="w-full rounded-xl border border-red-700 py-3 font-semibold text-red-700">Anular ingreso</button></form></details>
            @endif
        @endif
        <a href="{{ route('intakes.index') }}" class="block text-center text-indigo-600">Volver a los ingresos</a>
    </div>
    <script>window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });</script>
</x-app-layout>
