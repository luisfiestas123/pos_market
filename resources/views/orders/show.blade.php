<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">{{ $order->status === 'quote' ? 'Cotización' : 'Pedido' }} {{ $order->number }}</h2></x-slot>
    @php($money = fn ($v) => 'S/ '.number_format((float) $v, 2))
    @php($editable = ($order->status === 'quote' || $order->isActive()) && ! $order->items->contains(fn ($i) => (float) $i->delivered_quantity > 0))
    <div class="mx-auto max-w-3xl space-y-4 p-4">
        @include('partials.flash')

        <section class="rounded-xl bg-white p-4 shadow">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-lg font-semibold">{{ $order->customer->name }}</p>
                    <p class="text-sm text-gray-600">{{ $order->customer->phone ?: 'Sin teléfono' }} · Registrado por {{ $order->user->name }} el {{ $order->created_at->format('d/m/Y') }}</p>
                </div>
                <span class="flex-none rounded-full bg-ink px-3 py-1 text-sm text-white">{{ $order->status_label }}</span>
            </div>
            <dl class="mt-4 grid grid-cols-3 gap-2 text-center">
                <div class="rounded-lg bg-gray-50 p-2"><dt class="text-xs text-gray-600">Total</dt><dd class="font-semibold">{{ $money($order->total) }}</dd></div>
                <div class="rounded-lg bg-gray-50 p-2"><dt class="text-xs text-gray-600">Pagado</dt><dd class="font-semibold">{{ $money($order->paid_amount) }}</dd></div>
                <div class="rounded-lg {{ $order->balance() > 0 ? 'bg-amber-50' : 'bg-green-50' }} p-2"><dt class="text-xs text-gray-600">Saldo</dt><dd class="font-semibold">{{ $money($order->balance()) }}</dd></div>
            </dl>
            <div class="mt-3 space-y-1 text-sm">
                @if ($order->promised_date)<p>Entrega: <b>{{ $order->promised_date->format('d/m/Y') }}</b></p>@endif
                @if ($order->payment_due_date)<p class="{{ $order->isOverdue() ? 'text-red-700' : '' }}">Fecha límite de pago: <b>{{ $order->payment_due_date->format('d/m/Y') }}</b>{{ $order->isOverdue() ? ' (vencida)' : '' }}</p>@endif
                @if ($order->bike)
                    <p>Moto del cliente: <b>{{ $order->bike }}</b>{{ $order->bike_plate ? ' · '.$order->bike_plate : '' }} · {{ $order->bike_arrived_on ? 'llegó el '.$order->bike_arrived_on->format('d/m/Y') : 'aún no llega' }}</p>
                    @if ($order->bike_notes)<p class="whitespace-pre-line text-gray-700">Cómo llegó: {{ $order->bike_notes }}</p>@endif
                @endif
                @if ($order->ship_to)
                    <p>Enviar a: <b>{{ $order->ship_to }}</b></p>
                    @php($missing = in_array($order->status, ['quote', 'cancelled'], true) ? [] : \App\Services\OrderPdf::missingForShipping($order))
                    @if ($missing)<p class="rounded-lg bg-amber-50 px-3 py-2 text-amber-900">Para la etiqueta de envío falta {{ implode(' y ', $missing) }}. <a class="font-semibold underline" href="{{ route('customers.edit', $order->customer) }}">Completar los datos del cliente</a></p>@endif
                @endif
                @if ($order->notes)<p class="whitespace-pre-line text-gray-700">{{ $order->notes }}</p>@endif
                @if ($order->status === 'cancelled')<p class="text-red-700">Cancelado el {{ $order->cancelled_at->format('d/m/Y') }}: {{ $order->cancel_reason }}. {{ $order->balance() > 0 ? 'El saldo se sigue cobrando.' : '' }}</p>@endif
            </div>
            <div class="mt-4 flex flex-wrap gap-2">
                <a href="{{ $order->whatsappUrl() }}" target="_blank" rel="noopener" class="rounded-lg bg-green-600 px-4 py-2 font-medium text-white">WhatsApp</a>
                <a href="{{ route('orders.pdf', $order) }}" target="_blank" class="rounded-lg border border-gray-300 px-4 py-2">PDF</a>
                @if (! in_array($order->status, ['quote', 'cancelled'], true))<a href="{{ route('orders.shipping', $order) }}" target="_blank" class="rounded-lg border px-4 py-2 {{ $order->ship_to ? 'border-ink bg-ink text-white' : 'border-gray-300' }}">Etiqueta de envío</a>@endif
                @if (in_array($order->status, ['confirmed', 'in_progress'], true))<a href="{{ route('orders.workshop.pdf', ['order' => $order->id]) }}" target="_blank" class="rounded-lg border border-gray-300 px-4 py-2">Hoja del taller</a>@endif
                @if ($order->isActive() || $order->status === 'quote')
                    <form method="POST" action="{{ route('orders.urgent', $order) }}">@csrf<button class="rounded-lg border px-4 py-2 {{ $order->is_urgent ? 'border-red-700 bg-red-700 text-white' : 'border-red-700 text-red-700' }}">{{ $order->is_urgent ? 'Urgente ✓' : 'Marcar urgente' }}</button></form>
                @endif
                @if ($order->isActive() && $order->bike && ! $order->bike_arrived_on)<form method="POST" action="{{ route('orders.bike', $order) }}">@csrf<button class="rounded-lg bg-ink px-4 py-2 text-white">La moto ya llegó</button></form>@endif
                @if ($canManage && $editable)<a href="{{ route('orders.edit', $order) }}" class="rounded-lg border border-gray-300 px-4 py-2">Cambiar</a>@endif
            </div>
        </section>

        @if ($order->status === 'quote')
            <form method="POST" action="{{ route('orders.confirm', $order) }}" class="rounded-xl bg-white p-4 shadow">
                @csrf
                <button class="w-full rounded-xl bg-green-600 py-3 font-semibold text-white">El cliente aceptó: confirmar pedido</button>
            </form>
        @elseif ($order->isActive())
            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="mb-2 font-semibold">Avance</h3>
                <div class="grid grid-cols-3 gap-2">
                    @foreach (\App\Models\Order::ACTIVE as $s)
                        <form method="POST" action="{{ route('orders.status', $order) }}">@csrf <input type="hidden" name="status" value="{{ $s }}">
                            <button @disabled($order->status === $s) class="h-full w-full rounded-lg border px-2 py-3 text-sm font-medium {{ $order->status === $s ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white' }}">{{ \App\Models\Order::STATUSES[$s] }}</button></form>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Lo más común: paga lo que falta y se lleva todo --}}
        @php($canFinish = $order->isActive() && $order->items->every(fn ($i) => $i->pending() <= 0 || ! $i->product?->track_stock || (float) ($i->product->stocks->first()->quantity ?? 0) >= $i->pending()))
        @if ($canFinish)
            <form method="POST" action="{{ route('orders.deliver', $order) }}" class="rounded-xl bg-white p-4 shadow" x-data="{ busy: false }" @submit="busy ? $event.preventDefault() : busy = true">
                @csrf <input type="hidden" name="token" value="{{ $token }}">
                @foreach ($order->items as $i)<input type="hidden" name="quantities[{{ $i->id }}]" value="{{ $i->pending() }}">@endforeach
                <input type="hidden" name="amount" value="{{ number_format($order->balance(), 2, '.', '') }}">
                @if ($order->balance() > 0)
                    <label class="mb-2 flex items-center justify-between gap-2">Paga con<select name="method" class="rounded-lg border-gray-300 text-lg">@foreach (\App\Models\OrderPayment::METHODS as $k => $v)<option value="{{ $k }}" @selected($k === 'yape')>{{ $v }}</option>@endforeach</select></label>
                @endif
                <button :disabled="busy" class="w-full rounded-xl bg-green-600 py-4 text-lg font-semibold text-white disabled:opacity-50">{{ $order->balance() > 0 ? 'Cobrar '.$money($order->balance()).' y entregar todo' : 'Entregar todo (ya está pagado)' }}</button>
            </form>
        @endif

        {{-- Productos y entrega --}}
        <section class="rounded-xl bg-white p-4 shadow">
            <h3 class="mb-2 font-semibold">Productos</h3>
            <form method="POST" action="{{ route('orders.deliver', $order) }}" x-data="{ busy: false, open: @js((bool) old('quantities')) }" @submit="busy ? $event.preventDefault() : busy = true">
                @csrf <input type="hidden" name="token" value="{{ $token }}">
                @foreach ($order->items as $i)
                    @php($stock = (float) ($i->product?->stocks->first()->quantity ?? 0))
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t py-3 first:border-0">
                        <div class="min-w-0 flex-1 basis-48">
                            <p class="font-medium">{{ $i->description }}</p>
                            @if ($i->notes)<p class="text-sm text-gray-700">{{ $i->notes }}</p>@endif
                            @if ($i->extras)
                                @if ($i->basePrice() > 0)<p class="text-sm text-gray-600">Pieza: {{ $money($i->basePrice()) }}</p>@endif
                                @foreach ($i->extras as $x)<p class="text-sm">+ {{ $x['name'] }}{{ filled($x['detail'] ?? null) ? ': '.$x['detail'] : '' }} · {{ $x['price'] > 0 ? $money($x['price']) : 'incluido' }}</p>@endforeach
                            @endif
                            <p class="text-sm text-gray-600">{{ $i->quantity + 0 }} × {{ $money($i->unit_price) }}@if ($i->price_type === 'wholesale') · por mayor @elseif ($i->price_type === 'special') · precio especial @endif</p>
                            @if ($i->delivered_quantity > 0)<p class="text-sm text-green-700">Entregado: {{ $i->delivered_quantity + 0 }} de {{ $i->quantity + 0 }}</p>@endif
                            @if ($order->isActive() && $i->pending() > 0)<p class="text-sm {{ $i->product?->track_stock && $stock < $i->pending() ? 'text-amber-800' : 'text-gray-600' }}">{{ $i->product?->track_stock ? 'Stock: '.($stock + 0).($stock < $i->pending() ? ' · falta fabricar '.($i->pending() - max(0, $stock)) : '') : '' }}</p>@endif
                        </div>
                        <b>{{ $money(round($i->quantity * $i->unit_price, 2)) }}</b>
                        @if ($order->isActive() && $i->pending() > 0)
                            <label x-show="open" x-cloak class="flex w-full items-center justify-between gap-2 rounded-lg bg-gray-50 p-2 text-sm">Entregar ahora
                                <input type="number" inputmode="decimal" step="any" min="0" max="{{ $i->pending() }}" name="quantities[{{ $i->id }}]" value="{{ old('quantities.'.$i->id, $i->pending()) }}" class="w-24 rounded-lg border-gray-300 text-center text-lg"></label>
                        @endif
                    </div>
                @endforeach
                @if ($order->isActive())
                    <button type="button" x-show="!open" @click="open = true" class="mt-2 w-full rounded-xl border border-indigo-600 py-3 font-semibold text-indigo-700">Entregar una parte o al crédito</button>
                    <div x-show="open" x-cloak class="mt-2 space-y-3 border-t pt-3">
                        @if ($order->balance() > 0)
                            <p class="text-sm">Saldo del pedido: <b>{{ $money($order->balance()) }}</b>. Si te paga ahora, escribe cuánto.</p>
                            <div class="grid grid-cols-2 gap-2">
                                <label class="text-sm">Cobrar ahora S/<input type="number" inputmode="decimal" step="0.01" min="0" max="{{ $order->balance() }}" name="amount" value="{{ old('amount') }}" placeholder="0.00" class="mt-1 w-full rounded-lg border-gray-300 text-lg"></label>
                                <label class="text-sm">Medio<select name="method" class="mt-1 w-full rounded-lg border-gray-300 text-lg">@foreach (\App\Models\OrderPayment::METHODS as $k => $v)<option value="{{ $k }}" @selected(old('method', 'yape') === $k)>{{ $v }}</option>@endforeach</select></label>
                            </div>
                            @if ($canManage)
                                <label class="block text-sm">Si queda debiendo, fecha límite de pago<input type="date" name="payment_due_date" value="{{ old('payment_due_date', $order->payment_due_date?->toDateString()) }}" class="mt-1 w-full rounded-lg border-gray-300"></label>
                            @endif
                        @endif
                        <p class="text-xs text-gray-600">Pon 0 en lo que todavía no entregas. Se descuenta del stock.</p>
                        <div class="flex gap-2">
                            <button :disabled="busy" class="flex-1 rounded-xl bg-green-600 py-3 font-semibold text-white disabled:opacity-50">Registrar entrega</button>
                            <button type="button" @click="open = false" class="rounded-xl border border-gray-300 px-4">Cerrar</button>
                        </div>
                    </div>
                @endif
            </form>
        </section>

        {{-- Pagos --}}
        @if ($order->status !== 'quote')
            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="mb-2 font-semibold">Pagos</h3>
                @forelse ($order->payments as $p)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t py-2 text-sm first:border-0 {{ $p->voided_at ? 'text-gray-500' : '' }}">
                        <span>{{ $p->created_at->format('d/m/Y H:i') }} · {{ \App\Models\OrderPayment::METHODS[$p->method->value] }} · {{ $p->user->name }}@if ($p->reference) · {{ $p->reference }}@endif
                            @if ($p->voided_at)<span class="block">Anulado: {{ $p->void_reason }}</span>@endif</span>
                        <b class="{{ $p->voided_at ? 'line-through' : '' }}">{{ $money($p->amount) }}</b>
                        @if ($canManage && ! $p->voided_at)
                            <form method="POST" action="{{ route('orders.payments.void', [$order, $p]) }}" x-data
                                  @submit="const r = prompt('¿Por qué anulas este pago?'); if (!r || !r.trim()) { $event.preventDefault(); } else { $refs.reason.value = r; }">
                                @csrf <input type="hidden" name="reason" x-ref="reason"><button class="text-red-600 underline">Anular</button></form>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-gray-500">Todavía no hay pagos.</p>
                @endforelse
                @if ($order->balance() > 0)
                    <form method="POST" action="{{ route('orders.pay', $order) }}" class="mt-3 space-y-3 border-t pt-3" x-data="{ busy: false, amount: @js(old('amount', '')), max: {{ $order->balance() }} }" @submit="busy ? $event.preventDefault() : busy = true">
                        @csrf <input type="hidden" name="token" value="{{ $token }}">
                        <div class="flex flex-wrap gap-2">
                            @if ((float) $order->paid_amount === 0.0)
                                @foreach ($percents as $pct)<button type="button" @click="amount = '{{ number_format($order->total * $pct / 100, 2, '.', '') }}'" class="rounded-lg border border-gray-300 px-4 py-2">{{ $pct }}%</button>@endforeach
                            @endif
                            <button type="button" @click="amount = max.toFixed(2)" class="rounded-lg border border-gray-300 px-4 py-2">Todo el saldo</button>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <label class="text-sm">Monto S/<input type="number" inputmode="decimal" step="0.01" min="0.01" :max="max" name="amount" x-model="amount" required class="mt-1 w-full rounded-lg border-gray-300 text-lg"></label>
                            <label class="text-sm">Medio<select name="method" class="mt-1 w-full rounded-lg border-gray-300 text-lg">@foreach (\App\Models\OrderPayment::METHODS as $k => $v)<option value="{{ $k }}" @selected(old('method', 'yape') === $k)>{{ $v }}</option>@endforeach</select></label>
                        </div>
                        <input name="reference" maxlength="100" placeholder="N.º de operación (opcional)" aria-label="Número de operación" class="w-full rounded-lg border-gray-300">
                        <button :disabled="busy" class="w-full rounded-xl bg-green-600 py-3 font-semibold text-white disabled:opacity-50">Registrar pago</button>
                    </form>
                @endif
            </section>
        @endif

        @if ($order->sales->isNotEmpty())
            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="mb-2 font-semibold">Entregas</h3>
                @foreach ($order->sales as $s)
                    <div class="flex justify-between gap-2 border-t py-2 text-sm first:border-0">
                        <a class="text-indigo-600 underline" href="{{ route('sales.show', $s) }}">{{ $s->full_number }}</a>
                        <span class="text-gray-600">{{ $s->issue_date->format('d/m/Y') }} · {{ $s->user->name }}{{ $s->status === 'voided' ? ' · ANULADA' : '' }}</span><b>{{ $money($s->total) }}</b>
                    </div>
                @endforeach
            </section>
        @endif

        @if ($canManage && ($order->status === 'quote' || $order->isActive()))
            <details class="rounded-xl bg-white p-4 shadow">
                <summary class="cursor-pointer text-red-700">Cancelar {{ $order->status === 'quote' ? 'cotización' : 'pedido' }}</summary>
                <form method="POST" action="{{ route('orders.cancel', $order) }}" class="mt-3 space-y-3">
                    @csrf
                    @if ($order->status === 'quote')
                        <input type="hidden" name="charge_balance" value="0">
                    @else
                        <p class="text-sm">El adelanto de {{ $money($order->paid_amount) }} no se devuelve.</p>
                        <label class="flex gap-2"><input type="radio" name="charge_balance" value="1" checked class="mt-1"> <span>Seguir cobrando el saldo de {{ $money($order->balance()) }}</span></label>
                        <label class="flex gap-2"><input type="radio" name="charge_balance" value="0" class="mt-1"> <span>Perdonar el saldo (lo ya entregado sí se cobra)</span></label>
                    @endif
                    <input name="reason" required maxlength="200" placeholder="Motivo" aria-label="Motivo" class="w-full rounded-lg border-gray-300">
                    <button class="w-full rounded-xl border border-red-600 py-3 font-semibold text-red-700">Cancelar definitivamente</button>
                </form>
            </details>
        @endif
        <a href="{{ route('orders.index') }}" class="block text-center text-indigo-600">Volver a pedidos</a>
    </div>
    <script>window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });</script>
</x-app-layout>
