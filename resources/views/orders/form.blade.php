<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">{{ $order->exists ? 'Cambiar '.$order->number : 'Nuevo pedido o cotización' }}</h2></x-slot>
    <div class="mx-auto max-w-3xl p-4">
        @include('partials.flash')
        <form method="POST" action="{{ $order->exists ? route('orders.update', $order) : route('orders.store') }}" class="space-y-5"
              x-data="orderForm()" @submit="submit($event)"
              @keydown.enter="if ($event.target.tagName === 'INPUT') $event.preventDefault()">
            @csrf @if ($order->exists) @method('PUT') @endif
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="mode" x-ref="mode" value="{{ $order->exists && $order->status !== 'quote' ? 'confirm' : 'quote' }}">

            @if ($aiEnabled)
                {{-- Llenado con IA: interpreta el texto y llena el formulario; nunca guarda --}}
                <section class="rounded-xl border-2 border-ink bg-white p-4 shadow">
                    <label class="font-semibold" for="ai-text">Cuéntame el pedido</label>
                    <p class="text-sm text-gray-600">Díctalo, escríbelo o pega el chat de WhatsApp. Yo lleno el formulario y tú lo revisas.</p>
                    <textarea id="ai-text" x-model="ai.text" rows="3" maxlength="4000" placeholder="Ej.: Heidy quiere el carenado completo de la ZX6R, pintado rojo con negro y con stickers. Para el viernes, es urgente." class="mt-2 w-full rounded-lg border-gray-300 text-base"></textarea>
                    <div class="mt-2 flex gap-2">
                        <button type="button" x-show="ai.canDictate" @click="dictate()" :class="ai.listening ? 'border-red-700 bg-red-700 text-white' : 'border-gray-400 bg-white'" class="flex-none rounded-xl border px-5 py-3 font-medium" x-text="ai.listening ? 'Detener' : 'Dictar'"></button>
                        <button type="button" @click="fill()" :disabled="ai.busy || ai.text.trim().length < 5" class="flex-1 rounded-xl bg-ink py-3 font-semibold text-white disabled:opacity-50" x-text="ai.busy ? 'Leyendo el pedido…' : 'Llenar el pedido'"></button>
                    </div>
                    <p class="mt-2 text-xs text-gray-600">Este texto se envía al proveedor de IA. No pongas contraseñas ni números de tarjeta.</p>
                    <p x-show="ai.error" x-cloak class="mt-2 rounded-lg bg-red-100 px-3 py-2 text-sm text-red-800" role="alert" x-text="ai.error"></p>
                    <div x-show="ai.done" x-cloak class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900" role="status">
                        <b>Listo. Revisa todo antes de confirmar.</b>
                        <ul class="mt-1 list-disc pl-5"><template x-for="(t, i) in ai.review" :key="i"><li x-text="t"></li></template></ul>
                    </div>
                </section>
            @endif

            {{-- Lo que la IA no pudo decidir sola --}}
            <section x-show="custOptions.length || pending.length" x-cloak class="space-y-3 rounded-xl border-2 border-amber-500 bg-white p-4 shadow">
                <div x-show="custOptions.length">
                    <p class="mb-2 font-semibold" x-text="`¿Cuál ${newName ? '«' + newName + '»' : 'cliente'} es?`"></p>
                    <div class="flex flex-wrap gap-2">
                        <template x-for="c in custOptions" :key="c.id"><button type="button" @click="customer = c; custOptions = []; isNew = false; reprice()" class="rounded-lg border border-gray-400 px-4 py-3 text-left" x-text="c.name + (c.phone || c.doc_number ? ' · ' + (c.phone || c.doc_number) : '')"></button></template>
                        <button type="button" @click="custOptions = []; isNew = true" class="rounded-lg border border-dashed border-gray-500 px-4 py-3">Es un cliente nuevo</button>
                    </div>
                </div>
                <template x-for="(it, n) in pending" :key="it.uid">
                    <div class="border-t pt-3 first:border-0 first:pt-0">
                        <p class="mb-2 font-semibold" x-text="it.options.length ? `¿Cuál es «${it.label}»?` : `No encontré «${it.label}»`"></p>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="p in it.options" :key="p.id"><button type="button" @click="place(p, it)" class="rounded-lg border border-gray-400 px-4 py-3 text-left"><span class="block" x-text="p.name"></span><span class="block text-xs text-gray-600" x-text="'Stock: ' + p.stock + (p.fits ? ' · ' + p.fits : '')"></span></button></template>
                            <button type="button" @click="target = it; $refs.q.focus()" :class="target === it ? 'bg-ink text-white' : ''" class="rounded-lg border border-dashed border-gray-500 px-4 py-3" x-text="target === it ? 'Búscala abajo…' : 'Buscar otra'"></button>
                            <button type="button" @click="pending.splice(n, 1); if (target === it) target = null" class="px-3 text-red-700">Quitar</button>
                        </div>
                        @if ($canPrice)<p x-show="!it.options.length" class="mt-2 text-sm text-gray-600">Si todavía no existe, <a class="text-indigo-600 underline" target="_blank" href="{{ route('products.model.create') }}">créala en otra pestaña</a> y luego toca «Buscar otra».</p>@endif
                    </div>
                </template>
            </section>

            {{-- Cliente --}}
            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="mb-2 font-semibold">Cliente</h3>
                <input type="hidden" name="customer_id" :value="customer ? customer.id : ''">
                <div x-show="customer" x-cloak class="flex items-center justify-between gap-2 rounded-lg bg-gray-50 px-3 py-3">
                    <span class="min-w-0 truncate" x-text="customer ? customer.name + (customer.phone ? ' · ' + customer.phone : '') : ''"></span>
                    <span class="flex flex-none items-center gap-2">
                        <span x-show="customer && customer.is_wholesale" class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900">Mayorista</span>
                        <button type="button" @click="customer = null; reprice()" class="text-sm text-gray-600 underline">Cambiar</button>
                    </span>
                </div>
                <div x-show="!customer" class="space-y-2">
                    <div class="relative" x-show="!isNew">
                        <input x-model="custQ" @input.debounce.300ms="searchCustomer(custQ)" @keydown.enter.prevent placeholder="Buscar por nombre o documento" autocomplete="off" class="w-full rounded-lg border-gray-300 py-3">
                        <ul x-show="custResults.length" x-cloak class="absolute z-20 mt-1 w-full rounded-lg border bg-white shadow-lg">
                            <template x-for="c in custResults" :key="c.id">
                                <li><button type="button" @click="pickCustomer(c)" class="w-full px-3 py-3 text-left" x-text="c.name + (c.doc_number ? ' · ' + c.doc_number : '')"></button></li>
                            </template>
                        </ul>
                        <button type="button" x-show="custNone" x-cloak @click="newName = custQ.trim(); isNew = true; custNone = false" class="mt-2 w-full rounded-lg border border-dashed border-gray-500 px-3 py-3 text-left" x-text="`No encontré «${custQ.trim()}». Crear como cliente nuevo`"></button>
                    </div>
                    <div x-show="isNew" x-cloak class="grid gap-2 sm:grid-cols-2">
                        <input name="new_customer_name" x-model="newName" @input.debounce.300ms="searchCustomer(newName)" autocomplete="off" :disabled="!isNew || !!customer" maxlength="255" placeholder="Nombre" aria-label="Nombre del cliente" class="rounded-lg border-gray-300 py-3">
                        <input name="new_customer_phone" x-model="newPhone" :disabled="!isNew || !!customer" type="tel" inputmode="tel" maxlength="20" placeholder="Celular (WhatsApp)" aria-label="Celular" class="rounded-lg border-gray-300 py-3">
                    </div>
                    {{-- También al crear uno nuevo se avisa si ya existe, para no duplicarlo --}}
                    <div x-show="isNew && custResults.length" x-cloak class="rounded-lg border border-amber-500 bg-amber-50 p-3">
                        <p class="mb-2 text-sm font-semibold">Ya tienes registrado. ¿Es alguno de estos?</p>
                        <div class="flex flex-wrap gap-2"><template x-for="c in custResults" :key="c.id"><button type="button" @click="pickCustomer(c)" class="rounded-lg border border-gray-400 bg-white px-4 py-3 text-left" x-text="c.name + (c.doc_number ? ' · ' + c.doc_number : '')"></button></template></div>
                    </div>
                    <button type="button" @click="switchCustomer()" class="text-sm font-medium text-indigo-600" x-text="isNew ? 'Buscar un cliente existente' : '+ Cliente nuevo'"></button>
                </div>
            </section>

            {{-- Productos --}}
            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="mb-2 font-semibold">Productos</h3>
                <div class="relative" @click.outside="results = []">
                    <div class="flex gap-2">
                        <input x-ref="q" x-model="q" @input.debounce.250ms="search()" @keydown.enter.prevent="enter()" placeholder="Ej.: carenado bross 2020 rojo" autocomplete="off" aria-label="Buscar producto" class="min-w-0 flex-1 rounded-lg border-gray-300 py-3">
                        <button type="button" x-show="window.CameraScanner && CameraScanner.visible()" @click="scan()" title="Leer código con la cámara" aria-label="Leer código con la cámara" class="flex w-14 flex-none items-center justify-center rounded-lg border border-gray-300 bg-white"><svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V5a1 1 0 011-1h3M16 4h3a1 1 0 011 1v3M20 16v3a1 1 0 01-1 1h-3M8 20H5a1 1 0 01-1-1v-3M8 8v8M11 8v8M13.5 8v8M16 8v8"/></svg></button>
                    </div>
                    <ul x-show="results.length" x-cloak class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border bg-white shadow-lg">
                        <template x-for="p in results" :key="p.id">
                            <li><button type="button" @click="add(p)" class="block w-full px-3 py-3 text-left hover:bg-gray-100">
                                <span class="block font-medium" x-text="p.name"></span>
                                <span class="block text-xs text-gray-500" x-text="'S/ ' + auto(p.price, p.wholesale).toFixed(2) + ' · Stock: ' + p.stock + (p.fits ? ' · ' + p.fits : '')"></span>
                            </button></li>
                        </template>
                    </ul>
                    <p x-show="message" x-cloak class="mt-1 text-sm text-red-600" x-text="message"></p>
                </div>
                <ul class="mt-2 divide-y">
                    <template x-for="(r, i) in rows" :key="r.uid">
                        <li class="flex flex-wrap items-center gap-2 py-3">
                            <input type="hidden" :name="`items[${i}][product_id]`" :value="r.id">
                            <template x-if="r.special"><input type="hidden" :name="`items[${i}][unit_price]`" :value="r.special"></template>
                            <div class="min-w-0 flex-1 basis-full sm:basis-40">
                                <p class="font-medium" x-text="r.name"></p>
                                <p x-show="!r.service" class="text-xs" :class="r.stock >= (+r.qty || 0) ? 'text-gray-500' : 'text-amber-800'" x-text="r.stock >= (+r.qty || 0) ? 'En stock: ' + r.stock : 'En stock: ' + r.stock + ' · habrá que fabricar'"></p>
                            </div>
                            <label class="text-xs text-gray-600">Cantidad<input type="number" inputmode="decimal" step="any" min="0" :name="`items[${i}][quantity]`" x-model="r.qty" class="mt-1 block w-20 rounded-lg border-gray-300 text-center text-base text-black"></label>
                            <label x-show="!r.service" class="text-xs text-gray-600">Precio S/<input type="number" inputmode="decimal" step="0.01" :min="r.service ? 0 : 0.01" :value="price(r)" @change="setPrice(r, $event)" :readonly="!canPrice" class="mt-1 block w-28 rounded-lg border-gray-300 text-right text-base text-black read-only:bg-gray-50"></label>
                            <span class="ml-auto w-24 text-right font-semibold" x-text="'S/ ' + line(r).toFixed(2)"></span>
                            <button type="button" @click="rows.splice(i, 1)" class="h-11 w-9 text-red-600" aria-label="Quitar">✕</button>
                            <input :name="`items[${i}][notes]`" x-model="r.note" maxlength="300" placeholder="Otro detalle (opcional): sin faro, con base…" aria-label="Detalle de la pieza para el taller" class="order-last basis-full rounded-lg border-gray-300 text-sm">

                            {{-- Trabajos extra de esta pieza --}}
                            <div class="basis-full space-y-2">
                                <template x-for="(x, j) in r.extras" :key="x.uid">
                                    <div class="flex flex-wrap items-center gap-2 rounded-lg bg-gray-50 p-2">
                                        <input type="hidden" :name="`items[${i}][extras][${j}][name]`" :value="x.name">
                                        <b x-show="!x.custom" class="w-24 flex-none text-sm" x-text="x.name"></b>
                                        <input x-show="x.custom" x-model="x.name" maxlength="40" placeholder="¿Qué trabajo?" aria-label="Nombre del trabajo" class="w-36 rounded-lg border-gray-300 text-sm">
                                        <input :name="`items[${i}][extras][${j}][detail]`" x-model="x.detail" maxlength="150" :placeholder="hint(x.name)" aria-label="Detalle del trabajo" class="min-w-0 flex-1 basis-32 rounded-lg border-gray-300 text-sm">
                                        <label class="flex items-center gap-1 text-sm">S/<input type="number" inputmode="decimal" step="0.01" min="0" :name="`items[${i}][extras][${j}][price]`" x-model="x.price" aria-label="Precio del trabajo" class="w-24 rounded-lg border-gray-300 text-right"></label>
                                        <button type="button" @click="r.extras.splice(j, 1)" class="h-10 w-8 text-red-600" aria-label="Quitar trabajo">✕</button>
                                        <p x-show="!(+x.price > 0)" class="basis-full text-xs text-amber-800">Sin precio: saldrá como «incluido».</p>
                                    </div>
                                </template>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" x-show="fullService.some(n => !hasWork(r, n))" @click="addFullService(r)" class="rounded-full bg-ink px-4 py-2 text-sm font-medium text-white">Servicio completo</button>
                                    <template x-for="name in works.names" :key="name">
                                        <button type="button" x-show="!hasWork(r, name)" @click="addWork(r, name)" class="rounded-full border border-gray-300 bg-white px-3 py-2 text-sm" x-text="'+ ' + name"></button>
                                    </template>
                                    <button type="button" @click="addWork(r, '')" class="rounded-full border border-dashed border-gray-500 px-3 py-2 text-sm">+ Otro trabajo</button>
                                </div>
                            </div>
                        </li>
                    </template>
                </ul>
                <button type="button" @click="addService()" class="mt-2 rounded-lg border border-gray-300 bg-white px-4 py-3 text-sm font-medium">+ Solo trabajo, sin pieza (ej.: pintar su moto)</button>
                <p x-show="!rows.length" class="mt-3 rounded-lg bg-gray-50 py-5 text-center text-sm text-gray-500">Agrega lo que pidió el cliente.</p>
                <p class="mt-3 flex items-baseline justify-between border-t pt-3"><span>Total</span><b class="text-2xl" x-text="'S/ ' + total.toFixed(2)"></b></p>
            </section>

            {{-- Entrega y lo que no siempre hace falta --}}
            <section class="space-y-4 rounded-xl bg-white p-4 shadow">
                <div>
                    <label class="font-semibold">Fecha de entrega<input type="date" name="promised_date" x-model="f.date" class="mt-1 w-full rounded-lg border-gray-300 py-3 font-normal"></label>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <template x-for="[days, label] in [[1, 'Mañana'], [3, '3 días'], [7, '1 semana'], [15, '15 días']]" :key="days">
                            <button type="button" @click="f.date = inDays(days)" :class="f.date === inDays(days) ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white'" class="rounded-full border px-4 py-2 text-sm" x-text="label"></button>
                        </template>
                    </div>
                </div>
                <div class="border-t pt-3">
                    <p class="mb-2 font-semibold">¿Algo más?</p>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" @click="f.urgent = !f.urgent" :aria-pressed="f.urgent" :class="f.urgent ? 'border-red-700 bg-red-700 text-white' : 'border-red-700 bg-white text-red-700'" class="rounded-full border px-4 py-3 text-sm font-medium">Es urgente</button>
                        <button type="button" @click="bike.on = !bike.on" :aria-pressed="bike.on" :class="bike.on ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white'" class="rounded-full border px-4 py-3 text-sm font-medium">Deja su moto</button>
                        <template x-for="[key, label] in [['ship', 'Envío a provincia'], ['credit', 'Al crédito'], ['notes', 'Indicaciones']]" :key="key">
                            <button type="button" @click="on[key] = !on[key]" :aria-pressed="on[key]" :class="on[key] ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white'" class="rounded-full border px-4 py-3 text-sm font-medium" x-text="label"></button>
                        </template>
                    </div>
                    <input type="hidden" name="is_urgent" value="1" :disabled="!f.urgent">
                </div>

                <div x-show="bike.on" x-cloak class="grid gap-3 rounded-lg bg-gray-50 p-3 sm:grid-cols-3">
                    <label class="text-sm sm:col-span-2">¿Qué moto?<input name="bike" x-model="bike.name" :disabled="!bike.on" maxlength="120" placeholder="Kawasaki ZX6R 2012 verde" class="mt-1 w-full rounded-lg border-gray-300 py-3 text-base"></label>
                    <label class="text-sm">Placa (opcional)<input name="bike_plate" x-model="bike.plate" :disabled="!bike.on" maxlength="20" class="mt-1 w-full rounded-lg border-gray-300 py-3 text-base uppercase"></label>
                    <label class="text-sm sm:col-span-3">¿Cómo llega? (rayones, piezas que faltan, accesorios)<textarea name="bike_notes" x-model="bike.notes" :disabled="!bike.on" rows="2" maxlength="500" class="mt-1 w-full rounded-lg border-gray-300 text-base"></textarea></label>
                    <label class="flex items-center gap-3 sm:col-span-3"><input type="checkbox" name="bike_here" value="1" x-model="bike.here" :disabled="!bike.on" class="h-6 w-6 rounded border-gray-400">Ya está en el taller <span class="text-sm text-gray-600">(si viene de provincia, márcalo cuando llegue)</span></label>
                </div>
                <label x-show="on.ship" x-cloak class="block text-sm">Enviar a<input name="ship_to" x-model="f.ship" :disabled="!on.ship" maxlength="200" placeholder="Ciudad y agencia" class="mt-1 w-full rounded-lg border-gray-300 py-3 text-base"></label>
                <label x-show="on.credit" x-cloak class="block text-sm">Fecha límite de pago<input type="date" name="payment_due_date" x-model="f.due" :disabled="!on.credit" class="mt-1 w-full rounded-lg border-gray-300 py-3 text-base"></label>
                <label x-show="on.notes" x-cloak class="block text-sm">Indicaciones para el taller <span class="text-gray-600">(el cliente también las ve en su PDF; no escribas precios)</span><textarea name="notes" x-model="f.notes" :disabled="!on.notes" rows="2" maxlength="1000" placeholder="Acabado, con o sin base…" class="mt-1 w-full rounded-lg border-gray-300 text-base"></textarea></label>
            </section>

            @if ((float) $order->paid_amount <= 0)
                <section class="rounded-xl bg-white p-4 shadow">
                    <h3 class="font-semibold">Adelanto que acordaste con el cliente</h3>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <template x-for="p in percents" :key="p">
                            <button type="button" @click="usePercent(p)" :disabled="!total" :aria-pressed="!other && +percent === p" :class="!other && +percent === p ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white'" class="rounded-lg border px-4 py-3 disabled:opacity-50" x-text="p + '%' + (p === percents[0] ? ' (habitual)' : '')"></button>
                        </template>
                        <button type="button" @click="other = true; percent = ''; advance = ''; $nextTick(() => $refs.percent.focus())" :disabled="!total" :aria-pressed="other" :class="other ? 'border-ink bg-ink text-white' : 'border-gray-500 bg-white'" class="rounded-lg border border-dashed px-4 py-3 disabled:opacity-50">Otro %</button>
                        <button type="button" @click="noAdvance()" class="rounded-lg border border-gray-300 px-4 py-3">Sin adelanto</button>
                    </div>
                    <input type="hidden" name="advance_percent" :value="percent" :disabled="!(+percent > 0)">
                    <div x-show="other" x-cloak class="mt-3 rounded-lg bg-gray-50 p-3">
                        <label class="flex items-center gap-2">Porcentaje
                            <input type="number" inputmode="decimal" step="any" x-ref="percent" :value="percent" @input="percent = $event.target.value; applyPercent()" class="w-24 rounded-lg border-gray-300 py-3 text-center text-lg"> %</label>
                        @if ($canPrice && ! $order->exists)
                            <label class="mt-3 flex items-center gap-2"><input type="checkbox" name="save_percent" value="1" x-model="savePercent" :disabled="!other" class="h-5 w-5 rounded border-gray-400">Usar siempre este porcentaje desde ahora</label>
                        @endif
                    </div>
                    <div class="mt-3">
                        <label class="text-sm">Monto S/<input type="number" inputmode="decimal" step="0.01" min="0" name="advance" x-model="advance" @input="if (!other) percent = ''" class="mt-1 w-full rounded-lg border-gray-300 text-lg"></label>
                    </div>
                    <p class="mt-2 text-sm text-gray-600" x-show="total > 0" x-text="'Quedará por pagar: S/ ' + Math.max(0, total - (parseFloat(advance) || 0)).toFixed(2)"></p>
                    @unless ($order->exists)
                        <div class="mt-4 border-t pt-3">
                            <p class="mb-2 font-semibold">¿Ya te pagó?</p>
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" @click="paid = false" :aria-pressed="!paid" :class="!paid ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white'" class="rounded-lg border py-3">Todavía no</button>
                                <button type="button" @click="paid = true" :aria-pressed="paid" :class="paid ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white'" class="rounded-lg border py-3">Sí, ya pagó</button>
                            </div>
                            <input type="hidden" name="advance_pending" value="1" :disabled="paid">
                            <p x-show="!paid" class="mt-2 text-sm text-gray-600">No entra a la caja. Después de guardar podrás enviarle las cuentas por WhatsApp con este monto.</p>
                            <label class="mt-3 block text-sm">Por dónde paga <span class="text-gray-600">(también si paga todo y se lo lleva)</span><select name="advance_method" x-model="f.method" class="mt-1 w-full rounded-lg border-gray-300 text-lg">@foreach ($payOptions as $o)<option value="{{ $o['value'] }}">{{ $o['label'] }}</option>@endforeach</select></label>
                        </div>
                    @endunless
                </section>
            @endif

            <p x-show="error" x-cloak class="rounded-lg bg-red-100 px-4 py-3 text-red-800" x-text="error"></p>
            <div class="grid gap-2 sm:grid-cols-2">
                @if ($order->exists)
                    <button :disabled="busy" class="rounded-xl bg-green-600 py-3 font-semibold text-white disabled:opacity-50">Guardar cambios</button>
                    <a href="{{ route('orders.show', $order) }}" class="rounded-xl border border-gray-300 bg-white py-3 text-center">Volver</a>
                @else
                    <button @click="$refs.mode.value = 'complete'" :disabled="busy" class="rounded-xl bg-indigo-600 py-3 font-semibold text-white disabled:opacity-50 sm:col-span-2" x-text="'Paga todo y se lo lleva' + (total ? ' · S/ ' + total.toFixed(2) : '')"></button>
                    <button @click="$refs.mode.value = 'confirm'" :disabled="busy" class="rounded-xl bg-green-600 py-3 font-semibold text-white disabled:opacity-50">Confirmar pedido</button>
                    <button @click="$refs.mode.value = 'quote'" :disabled="busy" class="rounded-xl border border-gray-400 bg-white py-3 font-semibold disabled:opacity-50">Guardar como cotización</button>
                @endif
            </div>
        </form>
    </div>

    @include('partials.camera-scanner')
    <script>
        function orderForm() {
            return {
                rows: @js($rows), works: @js(['names' => $works['names'], 'prices' => (object) $works['prices']]), serviceId: @js($serviceId), bike: @js($bike), seq: 1000, customer: @js($customer), canPrice: @js($canPrice),
                isNew: @js(filled(old('new_customer_name'))), newName: @js(old('new_customer_name', '')), newPhone: @js(old('new_customer_phone', '')),
                custQ: '', custResults: [], q: '', results: [], message: '', error: '', busy: false, advance: @js(old('advance', $order->advance_agreed) ?? ''), paid: @js(session()->hasOldInput() && ! old('advance_pending')), payOptions: @js($payOptions),
                f: {
                    date: @js(old('promised_date', $order->promised_date?->toDateString()) ?? ''), due: @js(old('payment_due_date', $order->payment_due_date?->toDateString()) ?? ''),
                    ship: @js(old('ship_to', $order->ship_to) ?? ''), notes: @js(old('notes', $order->notes) ?? ''), method: @js(old('advance_account_id') ? 'acc:'.old('advance_account_id') : (old('advance_method') ?? $payDefault)),
                    urgent: @js(session()->hasOldInput() ? (bool) old('is_urgent') : (bool) $order->is_urgent),
                },
                on: { ship: false, credit: false, notes: false }, fullService: @js(array_values(config('casamarket.order_full_service'))),
                ai: { text: '', busy: false, error: '', done: false, review: [], listening: false, canDictate: false }, custOptions: [], pending: [], target: null, voice: null,
                percents: @js($percents), percent: @js(old('advance_percent', $order->advance_percent === null ? '' : $order->advance_percent + 0) ?? ''), other: false, savePercent: @js((bool) old('save_percent')),

                init() {
                    this.on = { ship: !!this.f.ship, credit: !!this.f.due, notes: !!this.f.notes };
                    this.ai.canDictate = !!(window.isSecureContext && (window.SpeechRecognition || window.webkitSpeechRecognition));
                    this.other = this.percent !== '' && !this.percents.includes(+this.percent);
                    // Si se agrega un producto o cambia un precio, el adelanto se vuelve a calcular con el mismo porcentaje
                    this.$watch('total', () => this.applyPercent());
                },
                usePercent(p) { this.other = false; this.savePercent = false; this.percent = p; this.applyPercent(); },
                noAdvance() { this.other = false; this.savePercent = false; this.percent = ''; this.advance = ''; },
                applyPercent() {
                    const p = parseFloat(this.percent);
                    if (p > 0 && p <= 100) this.advance = (Math.round(this.total * p) / 100).toFixed(2);
                    else if (this.other) this.advance = '';
                },

                auto(normal, wholesale) { return this.customer && this.customer.is_wholesale && wholesale ? wholesale : normal; },
                price(r) { return r.special || this.auto(r.normal, r.wholesale); },
                extrasOf(r) { return Math.round(r.extras.reduce((s, x) => s + (parseFloat(x.price) || 0), 0) * 100) / 100; },
                line(r) { return Math.round(((+r.qty || 0) * (this.price(r) + this.extrasOf(r)) + Number.EPSILON) * 100) / 100; },
                hasWork(r, name) { return r.extras.some(x => x.name.toLowerCase() === name.toLowerCase()); },
                hint(name) { return { pintado: 'Color: rojo con negro', stickers: 'Qué diseño o logo', 'envío': 'Ciudad o agencia' }[name.toLowerCase()] || 'Detalle (opcional)'; },
                addWork(r, name) { // recuerda lo último que se cobró por ese trabajo en ese tipo de pieza
                    r.extras.push({ uid: this.seq++, custom: !name, name, detail: '', price: this.works.prices[name.toLowerCase() + '|' + r.category] ?? '' });
                },
                addFullService(r) { this.fullService.filter(n => !this.hasWork(r, n)).forEach(n => this.addWork(r, n)); },
                inDays(n) { const d = new Date(); d.setDate(d.getDate() + n); return [d.getFullYear(), String(d.getMonth() + 1).padStart(2, '0'), String(d.getDate()).padStart(2, '0')].join('-'); },

                // ---- Llenado con IA ----
                dictate() {
                    if (this.ai.listening) { this.voice.stop(); return; }
                    const Voice = window.SpeechRecognition || window.webkitSpeechRecognition, before = this.ai.text.trim();
                    this.voice = new Voice();
                    Object.assign(this.voice, { lang: 'es-PE', continuous: true, interimResults: true });
                    this.voice.onresult = e => { this.ai.text = ((before ? before + ' ' : '') + [...e.results].map(r => r[0].transcript.trim()).join(' ')).slice(0, 4000); };
                    this.voice.onerror = e => { if (e.error !== 'aborted' && e.error !== 'no-speech') this.ai.error = 'No se pudo usar el micrófono. Usa el micrófono del teclado.'; };
                    this.voice.onend = () => { this.ai.listening = false; };
                    this.ai.error = ''; this.ai.listening = true;
                    try { this.voice.start(); } catch (e) { this.ai.listening = false; }
                },
                async fill() {
                    if (this.ai.busy) return;
                    if (this.ai.listening) this.voice.stop();
                    this.ai.busy = true; this.ai.error = ''; this.ai.done = false;
                    try {
                        const r = await fetch(@js(route('orders.draft')), { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }, body: JSON.stringify({ text: this.ai.text }) });
                        const d = await r.json().catch(() => ({}));
                        if (!r.ok) { this.ai.error = r.status === 429 ? 'Demasiados intentos seguidos. Espera un minuto.' : (d.message || 'No se pudo leer el pedido. Llénalo a mano.'); return; }
                        this.applyDraft(d);
                        this.ai.text = ''; // así, lo siguiente que dicte se suma y no se repite
                    } catch (e) { this.ai.error = 'No hay conexión. Puedes llenar el pedido a mano.'; } finally { this.ai.busy = false; }
                },
                applyDraft(d) {
                    const review = [...d.review], c = d.customer;
                    if (c && !this.customer) {
                        this.newName = c.name; this.newPhone = c.phone;
                        if (c.match) { this.customer = c.match; this.isNew = false; review.push(`Cliente: ${c.match.name}. Si es otra persona, toca «Cambiar».`); }
                        else if (c.options.length) this.custOptions = c.options;
                        else this.isNew = true;
                    }
                    d.pieces.forEach(it => { it.uid = this.seq++; it.product ? this.place(it.product, it) : this.pending.push(it); });
                    if (d.moto_works.length) { this.addService(); this.putWorks(this.rows[this.rows.length - 1], d.moto_works); }
                    if (d.bike) this.bike = { on: true, ...d.bike };
                    if (d.ship_to) { this.f.ship = d.ship_to; this.on.ship = true; }
                    if (d.promised_date) this.f.date = d.promised_date;
                    if (d.payment_due_date) { this.f.due = d.payment_due_date; this.on.credit = true; }
                    if (d.notes) { this.f.notes = [this.f.notes, d.notes].filter(Boolean).join('\n').slice(0, 1000); this.on.notes = true; }
                    if (d.urgent) this.f.urgent = true;
                    if (d.payment) {
                        const way = this.payOptions.find(o => o.method === d.payment.method);
                        if (way) this.f.method = way.value;
                        this.paid = true;
                        review.push(`Adelanto de ${this.setAdvance(d.payment)}: se registrará como dinero recibido. Comprueba que ya te pagó y a qué cuenta.`);
                    } else if (d.agreed) {
                        this.paid = false;
                        review.push(`Adelanto acordado de ${this.setAdvance(d.agreed)}, todavía sin pagar.`);
                    }
                    this.ai.review = review; this.ai.done = true;
                },
                setAdvance(a) {
                    if (a.amount) { this.other = false; this.percent = ''; this.advance = a.amount.toFixed(2); return `S/ ${this.advance}`; }
                    this.percent = a.percent; this.other = !this.percents.includes(+a.percent); this.applyPercent();
                    return `${a.percent}%`;
                },
                putWorks(r, works) {
                    works.forEach(x => {
                        const name = this.works.names.find(n => n.toLowerCase() === x.name.toLowerCase()) || x.name;
                        if (!this.hasWork(r, name)) this.addWork(r, name);
                        const work = r.extras.find(e => e.name.toLowerCase() === name.toLowerCase());
                        if (x.detail) work.detail = x.detail;
                        if (x.price) work.price = x.price;
                    });
                },
                // Pone en el pedido la pieza elegida, con la cantidad, los trabajos y el precio que se dijeron
                place(p, it) {
                    this.rows.push(this.newRow(p));
                    const r = this.rows[this.rows.length - 1];
                    r.qty = it.quantity; r.note = it.note;
                    if (it.price && this.canPrice && it.price !== this.auto(r.normal, r.wholesale)) r.special = it.price;
                    this.putWorks(r, it.works);
                    this.pending = this.pending.filter(x => x.uid !== it.uid);
                    this.target = null;
                },
                newRow(p) {
                    return { uid: this.seq++, service: false, category: p.category_id || 0, extras: [], track: p.track_stock, id: p.id, name: p.name, note: '', qty: 1, normal: Math.round(p.price * 100) / 100, wholesale: p.wholesale ? Math.round(p.wholesale * 100) / 100 : null, special: null, stock: p.stock };
                },

                addService() {
                    this.rows.push({ uid: this.seq++, service: true, category: 0, extras: [], track: false, id: this.serviceId, name: 'Servicio', note: '', qty: 1, normal: 0, wholesale: null, special: null, stock: 0 });
                },
                get total() { return Math.round(this.rows.reduce((s, r) => s + this.line(r), 0) * 100) / 100; },
                setPrice(r, e) {
                    const v = Math.round((parseFloat(e.target.value) || 0) * 100) / 100;
                    r.special = v > 0 && v !== this.auto(r.normal, r.wholesale) ? v : null;
                    e.target.value = this.price(r);
                },
                reprice() { this.rows = [...this.rows]; },

                custTerm: '', custNone: false,
                pickCustomer(c) { this.customer = c; this.isNew = false; this.custResults = []; this.custOptions = []; this.custQ = ''; this.custNone = false; this.reprice(); },
                switchCustomer() { // pasa lo escrito de un modo al otro
                    const text = this.isNew ? this.newName : this.custQ;
                    this.isNew = !this.isNew;
                    this.isNew ? this.newName = text : this.custQ = text;
                    this.searchCustomer(text);
                },
                async searchCustomer(text) {
                    const term = this.custTerm = text.trim();
                    this.custNone = false;
                    if (term.length < 2) { this.custResults = []; return; }
                    try {
                        const r = await fetch(@js(route('pos.customers')) + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' } });
                        const data = r.ok ? await r.json() : [];
                        if (term !== this.custTerm) return;
                        this.custResults = data;
                        this.custNone = r.ok && !data.length;
                    } catch (e) { this.error = 'No se pudo buscar el cliente.'; }
                },
                async find(term) {
                    const r = await fetch(@js(route('pos.products')) + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' } });
                    if (!r.ok) throw new Error();
                    return r.json();
                },
                exact(list, term) { const t = term.toLowerCase(); return list.find(p => p.barcode === term || p.code.toLowerCase() === t); },
                async search() {
                    const term = this.q.trim();
                    this.message = '';
                    if (!term) { this.results = []; return false; }
                    try {
                        const data = await this.find(term);
                        if (term !== this.q.trim()) return false;
                        this.results = data;
                        if (!data.length) this.message = 'Sin resultados.';
                        return true;
                    } catch (e) { this.message = 'No se pudo buscar. Intenta de nuevo.'; return false; }
                },
                async enter() {
                    const term = this.q.trim();
                    if (!term || !await this.search()) return;
                    const hit = this.exact(this.results, term) || (this.results.length === 1 ? this.results[0] : null);
                    if (hit) this.add(hit);
                },
                scan() {
                    CameraScanner.open(async code => {
                        try {
                            const hit = this.exact(await this.find(code), code);
                            if (!hit) return 'No se encontró ' + code;
                            this.add(hit);
                            return `${hit.name}: ${this.rows.filter(r => r.id === hit.id).reduce((s, r) => s + (+r.qty || 0), 0)}`;
                        } catch (e) { return 'No se pudo buscar. Intenta de nuevo.'; }
                    });
                },
                add(p) {
                    if (this.target) { this.place(p, this.target); this.q = ''; this.results = []; this.message = ''; return; }
                    // Si esa pieza ya lleva trabajos o un detalle, la nueva va aparte: puede ser de otro color
                    const row = this.rows.find(r => r.id === p.id && !r.extras.length && !r.note);
                    if (row) row.qty = (+row.qty || 0) + 1;
                    else this.rows.push(this.newRow(p));
                    this.q = ''; this.results = []; this.message = '';
                },
                submit(e) {
                    const stop = text => { e.preventDefault(); this.error = text; };
                    if (this.busy) { e.preventDefault(); return; }
                    if (this.custOptions.length) return stop('Elige cuál es el cliente, en el recuadro de arriba.');
                    if (this.pending.length) return stop(`Falta elegir «${this.pending[0].label}», en el recuadro de arriba, o quítalo.`);
                    if (!this.customer && !(this.isNew && this.newName.trim())) return stop('Elige un cliente o escribe el nombre de uno nuevo.');
                    if (!this.rows.length) return stop('Agrega al menos un producto.');
                    if (this.rows.some(r => !(+r.qty > 0))) return stop('Revisa la cantidad de cada producto.');
                    if (this.rows.some(r => r.extras.some(x => !x.name.trim()))) return stop('Escribe qué trabajo es, o quítalo con la ✕.');
                    if (this.rows.some(r => r.service && !r.extras.length)) return stop('Elige qué trabajo lleva el servicio: pintado, stickers…');
                    if (this.rows.some(r => this.price(r) + this.extrasOf(r) <= 0)) return stop('Escribe el precio del servicio.');
                    if (this.bike.on && !this.bike.name.trim()) return stop('Escribe qué moto deja el cliente.');
                    const short = this.$refs.mode.value === 'complete' && this.rows.find(r => r.track !== false && r.stock < +r.qty);
                    if (short) return stop(`Solo hay ${short.stock} de «${short.name}». Regístralo en Entrada al almacén o toca «Confirmar pedido».`);
                    if (this.other && (this.savePercent || this.percent !== '') && !(+this.percent >= 1 && +this.percent <= 100)) return stop('El porcentaje de adelanto debe estar entre 1 y 100.');
                    if (this.$refs.mode.value !== 'complete' && (parseFloat(this.advance) || 0) > this.total) return stop('El adelanto no puede ser mayor que el total.');
                    this.error = ''; this.busy = true;
                },
            };
        }
        window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
    </script>
</x-app-layout>
