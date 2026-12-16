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
                        <input x-model="custQ" @input.debounce.300ms="searchCustomer()" @keydown.enter.prevent placeholder="Buscar por nombre o documento" autocomplete="off" class="w-full rounded-lg border-gray-300 py-3">
                        <ul x-show="custResults.length" x-cloak class="absolute z-20 mt-1 w-full rounded-lg border bg-white shadow-lg">
                            <template x-for="c in custResults" :key="c.id">
                                <li><button type="button" @click="customer = c; custResults = []; custQ = ''; reprice()" class="w-full px-3 py-3 text-left" x-text="c.name + (c.doc_number ? ' · ' + c.doc_number : '')"></button></li>
                            </template>
                        </ul>
                    </div>
                    <div x-show="isNew" x-cloak class="grid gap-2 sm:grid-cols-2">
                        <input name="new_customer_name" x-model="newName" :disabled="!isNew || !!customer" maxlength="255" placeholder="Nombre" aria-label="Nombre del cliente" class="rounded-lg border-gray-300 py-3">
                        <input name="new_customer_phone" x-model="newPhone" :disabled="!isNew || !!customer" type="tel" inputmode="tel" maxlength="20" placeholder="Celular (WhatsApp)" aria-label="Celular" class="rounded-lg border-gray-300 py-3">
                    </div>
                    <button type="button" @click="isNew = !isNew" class="text-sm font-medium text-indigo-600" x-text="isNew ? 'Buscar un cliente existente' : '+ Cliente nuevo'"></button>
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
                    <template x-for="(r, i) in rows" :key="r.id">
                        <li class="flex flex-wrap items-center gap-2 py-3">
                            <input type="hidden" :name="`items[${i}][product_id]`" :value="r.id">
                            <template x-if="r.special"><input type="hidden" :name="`items[${i}][unit_price]`" :value="r.special"></template>
                            <div class="min-w-0 flex-1 basis-full sm:basis-40">
                                <p class="font-medium" x-text="r.name"></p>
                                <p class="text-xs" :class="r.stock >= (+r.qty || 0) ? 'text-gray-500' : 'text-amber-800'" x-text="r.stock >= (+r.qty || 0) ? 'En stock: ' + r.stock : 'En stock: ' + r.stock + ' · habrá que fabricar'"></p>
                            </div>
                            <label class="text-xs text-gray-600">Cantidad<input type="number" inputmode="decimal" step="any" min="0" :name="`items[${i}][quantity]`" x-model="r.qty" class="mt-1 block w-20 rounded-lg border-gray-300 text-center text-base text-black"></label>
                            <label class="text-xs text-gray-600">Precio S/<input type="number" inputmode="decimal" step="0.01" min="0.01" :value="price(r)" @change="setPrice(r, $event)" :readonly="!canPrice" class="mt-1 block w-28 rounded-lg border-gray-300 text-right text-base text-black read-only:bg-gray-50"></label>
                            <span class="ml-auto w-24 text-right font-semibold" x-text="'S/ ' + line(r).toFixed(2)"></span>
                            <button type="button" @click="rows.splice(i, 1)" class="h-11 w-9 text-red-600" aria-label="Quitar">✕</button>
                            <input :name="`items[${i}][notes]`" x-model="r.note" maxlength="300" placeholder="Cómo lo quiere (opcional): rojo mate, sin faro…" aria-label="Detalle de la pieza para el taller" class="basis-full rounded-lg border-gray-300 text-sm">
                        </li>
                    </template>
                </ul>
                <p x-show="!rows.length" class="mt-3 rounded-lg bg-gray-50 py-5 text-center text-sm text-gray-500">Agrega lo que pidió el cliente.</p>
                <p class="mt-3 flex items-baseline justify-between border-t pt-3"><span>Total</span><b class="text-2xl" x-text="'S/ ' + total.toFixed(2)"></b></p>
            </section>

            <section class="grid gap-4 rounded-xl bg-white p-4 shadow sm:grid-cols-2">
                <label>Fecha de entrega<input type="date" name="promised_date" value="{{ old('promised_date', $order->promised_date?->toDateString()) }}" class="mt-1 w-full rounded-lg border-gray-300"></label>
                <label>Fecha límite de pago (si es al crédito)<input type="date" name="payment_due_date" value="{{ old('payment_due_date', $order->payment_due_date?->toDateString()) }}" class="mt-1 w-full rounded-lg border-gray-300"></label>
                <label class="flex items-center gap-3 rounded-lg border border-red-700 px-4 py-3 font-semibold text-red-700 sm:col-span-2"><input type="checkbox" name="is_urgent" value="1" @checked(old('is_urgent', $order->is_urgent)) class="h-6 w-6 rounded border-red-700 text-red-700">Es urgente</label>
                <label class="sm:col-span-2">Indicaciones para el taller <span class="text-sm text-gray-600">(el cliente también las ve en su PDF; no escribas precios)</span><textarea name="notes" rows="2" maxlength="1000" placeholder="Calcomanías, acabado, con o sin base…" class="mt-1 w-full rounded-lg border-gray-300">{{ old('notes', $order->notes) }}</textarea></label>
            </section>

            @unless ($order->exists)
                <section class="rounded-xl bg-white p-4 shadow">
                    <h3 class="font-semibold">Adelanto <span class="text-sm font-normal text-gray-500">(o elige solo el medio, si paga todo)</span></h3>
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
                        @if ($canPrice)
                            <label class="mt-3 flex items-center gap-2"><input type="checkbox" name="save_percent" value="1" x-model="savePercent" :disabled="!other" class="h-5 w-5 rounded border-gray-400">Usar siempre este porcentaje desde ahora</label>
                        @endif
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        <label class="text-sm">Monto S/<input type="number" inputmode="decimal" step="0.01" min="0" name="advance" x-model="advance" @input="if (!other) percent = ''" class="mt-1 w-full rounded-lg border-gray-300 text-lg"></label>
                        <label class="text-sm">Medio<select name="advance_method" class="mt-1 w-full rounded-lg border-gray-300 text-lg">@foreach (\App\Models\OrderPayment::METHODS as $k => $v)<option value="{{ $k }}" @selected(old('advance_method', 'yape') === $k)>{{ $v }}</option>@endforeach</select></label>
                    </div>
                    <p class="mt-2 text-sm text-gray-600" x-show="total > 0" x-text="'Saldo: S/ ' + Math.max(0, total - (parseFloat(advance) || 0)).toFixed(2)"></p>
                </section>
            @endunless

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
                rows: @js($rows), customer: @js($customer), canPrice: @js($canPrice),
                isNew: @js(filled(old('new_customer_name'))), newName: @js(old('new_customer_name', '')), newPhone: @js(old('new_customer_phone', '')),
                custQ: '', custResults: [], q: '', results: [], message: '', error: '', busy: false, advance: @js(old('advance', '')),
                percents: @js($percents), percent: @js(old('advance_percent', '')), other: false, savePercent: @js((bool) old('save_percent')),

                init() {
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
                line(r) { return Math.round(((+r.qty || 0) * this.price(r) + Number.EPSILON) * 100) / 100; },
                get total() { return Math.round(this.rows.reduce((s, r) => s + this.line(r), 0) * 100) / 100; },
                setPrice(r, e) {
                    const v = Math.round((parseFloat(e.target.value) || 0) * 100) / 100;
                    r.special = v > 0 && v !== this.auto(r.normal, r.wholesale) ? v : null;
                    e.target.value = this.price(r);
                },
                reprice() { this.rows = [...this.rows]; },

                async searchCustomer() {
                    const term = this.custQ.trim();
                    if (term.length < 2) { this.custResults = []; return; }
                    try {
                        const r = await fetch(@js(route('pos.customers')) + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' } });
                        const data = r.ok ? await r.json() : [];
                        if (term === this.custQ.trim()) this.custResults = data;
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
                            return `${hit.name}: ${this.rows.find(r => r.id === hit.id).qty}`;
                        } catch (e) { return 'No se pudo buscar. Intenta de nuevo.'; }
                    });
                },
                add(p) {
                    const row = this.rows.find(r => r.id === p.id);
                    if (row) row.qty = (+row.qty || 0) + 1;
                    else this.rows.push({ track: p.track_stock, id: p.id, name: p.name, note: '', qty: 1, normal: Math.round(p.price * 100) / 100, wholesale: p.wholesale ? Math.round(p.wholesale * 100) / 100 : null, special: null, stock: p.stock });
                    this.q = ''; this.results = []; this.message = '';
                },
                submit(e) {
                    const stop = text => { e.preventDefault(); this.error = text; };
                    if (this.busy) { e.preventDefault(); return; }
                    if (!this.customer && !(this.isNew && this.newName.trim())) return stop('Elige un cliente o escribe el nombre de uno nuevo.');
                    if (!this.rows.length) return stop('Agrega al menos un producto.');
                    if (this.rows.some(r => !(+r.qty > 0))) return stop('Revisa la cantidad de cada producto.');
                    const short = this.$refs.mode.value === 'complete' && this.rows.find(r => r.track !== false && r.stock < +r.qty);
                    if (short) return stop(`Solo hay ${short.stock} de «${short.name}». Regístralo en Entrada al almacén o toca «Confirmar pedido».`);
                    if (this.other && (this.savePercent || this.percent !== '') && !(+this.percent >= 1 && +this.percent <= 100)) return stop('El porcentaje de adelanto debe estar entre 1 y 100.');
                    if (this.$refs.mode.value === 'confirm' && (parseFloat(this.advance) || 0) > this.total) return stop('El adelanto no puede ser mayor que el total.');
                    this.error = ''; this.busy = true;
                },
            };
        }
        window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
    </script>
</x-app-layout>
