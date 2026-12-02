<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold">Punto de venta <span class="text-sm font-normal text-gray-500">· caja abierta {{ $session->opened_at->format('d/m H:i') }}</span></h2>
    </x-slot>

    <div class="mx-auto max-w-7xl p-4" x-data="pos()" x-init="init()">
        @include('partials.flash')
        <div x-show="ok" x-cloak class="mb-4 rounded bg-green-100 px-4 py-2 text-green-800" x-text="ok"></div>
        <div x-show="error" x-cloak class="mb-4 rounded bg-red-100 px-4 py-2 text-red-800" x-text="error"></div>

        <div class="grid gap-4 lg:grid-cols-3">
            {{-- Productos --}}
            <section class="lg:col-span-2">
                <input x-ref="search" x-model="q" @input.debounce.250ms="search()" @keydown.enter.prevent="enter()"
                       placeholder="Escanea el código de barras o busca por nombre…" autofocus
                       class="mb-3 w-full rounded border-gray-300 text-lg">
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    <template x-for="p in results" :key="p.id">
                        <button type="button" @click="add(p)" class="rounded border bg-white p-3 text-left shadow-sm hover:border-indigo-500">
                            <div class="text-sm font-medium" x-text="p.name"></div>
                            <div class="mt-1 flex justify-between text-sm">
                                <span class="font-semibold" x-text="'S/ ' + p.price.toFixed(2) + (p.by_weight ? ' / kg' : '')"></span>
                                <span :class="p.track_stock && p.stock <= 0 ? 'text-red-600' : 'text-gray-500'" x-text="p.track_stock ? 'Stock: ' + p.stock + (p.by_weight ? ' kg' : '') : ''"></span>
                            </div>
                        </button>
                    </template>
                </div>
                <p x-show="q && !results.length" class="mt-4 text-gray-500">Sin resultados.</p>
            </section>

            {{-- Carrito y cobro --}}
            <aside class="space-y-3 rounded bg-white p-4 shadow">
                <div class="flex gap-1">
                    <template x-for="t in [['ticket','Ticket'],['boleta','Boleta'],['factura','Factura']]" :key="t[0]">
                        <button type="button" @click="docType = t[0]" x-text="t[1]"
                                :class="docType === t[0] ? 'bg-indigo-600 text-white' : 'bg-gray-100'" class="flex-1 rounded px-2 py-1"></button>
                    </template>
                </div>

                <div x-show="docType !== 'ticket'">
                    <div x-show="customer" class="flex items-center justify-between rounded bg-gray-50 px-2 py-1 text-sm">
                        <span x-text="customer ? (customer.doc_number || '') + ' · ' + customer.name : ''"></span>
                        <button type="button" class="text-red-600" @click="customer = null">✕</button>
                    </div>
                    <div x-show="!customer" class="relative">
                        <input x-model="custQ" @input.debounce.300ms="searchCustomer()" placeholder="Cliente (DNI/RUC o nombre)" class="w-full rounded border-gray-300 text-sm">
                        <ul x-show="custResults.length" class="absolute z-10 mt-1 w-full rounded border bg-white shadow">
                            <template x-for="c in custResults" :key="c.id">
                                <li><button type="button" class="w-full px-2 py-1 text-left text-sm hover:bg-gray-100" @click="customer = c; custResults = []; custQ = ''" x-text="(c.doc_number || '') + ' · ' + c.name"></button></li>
                            </template>
                        </ul>
                    </div>
                    <p class="mt-1 text-xs text-gray-500" x-show="docType === 'factura' && !customer">La factura requiere un cliente con RUC.</p>
                    <a href="{{ route('customers.create') }}" target="_blank" class="text-xs text-indigo-600">+ Nuevo cliente</a>
                </div>

                <ul class="max-h-72 divide-y overflow-y-auto">
                    <template x-for="(l, i) in cart" :key="l.product_id">
                        <li class="flex items-center gap-2 py-2 text-sm">
                            <div class="flex-1">
                                <div x-text="l.name"></div>
                                <div class="text-gray-500" x-text="l.by_weight ? (+l.qty || 0).toFixed(3) + ' kg × S/ ' + l.price.toFixed(2) : 'S/ ' + l.price.toFixed(2)"></div>
                            </div>
                            <input type="number" :step="l.by_weight ? 0.001 : 1" :min="l.by_weight ? 0.001 : 1" x-model.number="l.qty"
                                   @change="if (!l.by_weight) l.qty = Math.max(1, Math.round(l.qty || 1))"
                                   class="w-20 rounded border-gray-300 px-1 py-0.5 text-right">
                            <span class="w-16 text-right font-medium" x-text="lineTotal(l).toFixed(2)"></span>
                            <button type="button" class="text-red-600" @click="cart.splice(i, 1)">✕</button>
                        </li>
                    </template>
                </ul>
                <p x-show="!cart.length" class="py-6 text-center text-gray-400">Carrito vacío</p>

                <div class="border-t pt-2 text-right">
                    <div class="text-2xl font-bold">Total: S/ <span x-text="total.toFixed(2)"></span></div>
                </div>

                <div class="space-y-2">
                    <template x-for="(p, i) in payments" :key="i">
                        <div class="flex gap-1">
                            <select x-model="p.method" class="rounded border-gray-300 text-sm">
                                <option value="cash">Efectivo</option><option value="card">Tarjeta</option>
                                <option value="yape">Yape</option><option value="plin">Plin</option><option value="transfer">Transf.</option>
                            </select>
                            <input type="number" step="0.01" min="0" x-model.number="p.amount" placeholder="Monto" class="w-full rounded border-gray-300 text-right">
                            <button type="button" class="px-2 text-red-600" x-show="payments.length > 1" @click="payments.splice(i, 1)">✕</button>
                        </div>
                    </template>
                    <div class="flex justify-between text-sm">
                        <button type="button" class="text-indigo-600" @click="payments.push({ method: 'card', amount: '' })">+ Pago mixto</button>
                        <button type="button" class="text-indigo-600" @click="exact()">Monto exacto</button>
                    </div>
                    <div class="flex justify-between text-sm" :class="change < 0 ? 'text-red-600' : 'text-gray-700'">
                        <span x-text="change < 0 ? 'Falta' : 'Vuelto'"></span><b x-text="'S/ ' + Math.abs(change).toFixed(2)"></b>
                    </div>
                </div>

                <button type="button" @click="submit()" :disabled="busy || !cart.length"
                        class="w-full rounded bg-green-600 py-3 text-lg font-semibold text-white disabled:opacity-50" x-text="busy ? 'Procesando…' : 'Cobrar'"></button>
            </aside>
        </div>

        {{-- Peso o monto de un producto por kilo --}}
        <div x-show="wp.open" x-cloak @keydown.window="onKey($event)"
             class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
            <div class="w-full max-w-md rounded-lg bg-white p-5 shadow-xl">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-semibold" x-text="wp.product ? wp.product.name : ''"></h2>
                        <p class="text-sm text-gray-500" x-text="wp.product ? 'S/ ' + wp.product.price.toFixed(2) + ' por kg' : ''"></p>
                    </div>
                    <button type="button" @click="closeWeight()" class="px-2 text-gray-500" aria-label="Cerrar">✕</button>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-3">
                    <button type="button" @click="setField('weight')"
                            :class="wp.field === 'weight' ? 'border-2 border-indigo-500' : 'border border-gray-300'" class="rounded-lg p-3 text-left">
                        <span class="block text-xs text-gray-500">Peso (kg)</span>
                        <span class="text-2xl font-bold" x-text="wp.weight || '0'"></span>
                    </button>
                    <button type="button" @click="setField('amount')"
                            :class="wp.field === 'amount' ? 'border-2 border-indigo-500' : 'border border-gray-300'" class="rounded-lg p-3 text-left">
                        <span class="block text-xs text-gray-500">Monto (S/)</span>
                        <span class="text-2xl font-bold" x-text="wp.amount || '0.00'"></span>
                    </button>
                </div>
                <p class="mt-2 text-xs text-gray-500">Escribe el peso o el monto: el otro se calcula solo. El total a cobrar sale del peso redondeado a gramos.</p>

                <div x-show="showKeypad" class="mt-4 grid grid-cols-3 gap-2">
                    <template x-for="k in ['7','8','9','4','5','6','1','2','3','0','.','00']" :key="k">
                        <button type="button" @click="press(k)" x-text="k"
                                class="h-14 rounded-lg border bg-gray-50 text-2xl font-semibold active:bg-gray-200"></button>
                    </template>
                    <button type="button" @click="back()" class="h-14 rounded-lg border bg-white text-sm" aria-label="Borrar un dígito">Borrar</button>
                    <button type="button" @click="clearW()" class="h-14 rounded-lg border bg-white text-sm">Limpiar</button>
                    <button type="button" @click="toggleKeypad()" class="h-14 rounded-lg border bg-white text-sm">Ocultar teclado</button>
                </div>
                <button type="button" x-show="!showKeypad" @click="toggleKeypad()" class="mt-3 text-sm text-indigo-600">Mostrar teclado en pantalla</button>

                <div class="mt-4 flex items-center justify-between">
                    <div class="text-lg font-bold">Total S/ <span x-text="wpTotal.toFixed(2)"></span></div>
                    <div class="flex gap-2">
                        <button type="button" @click="closeWeight()" class="rounded px-4 py-3 text-gray-600">Cancelar</button>
                        <button type="button" @click="confirmWeight()" :disabled="wpWeight <= 0"
                                class="rounded bg-indigo-600 px-6 py-3 font-semibold text-white disabled:opacity-50">Agregar</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        function pos() {
            return {
                q: '', results: [], cart: [], docType: 'ticket',
                customer: null, custQ: '', custResults: [],
                payments: [{ method: 'cash', amount: '' }],
                error: '', ok: '', busy: false,
                wp: { open: false, product: null, field: 'weight', weight: '', amount: '', fresh: true },
                showKeypad: true,

                init() {
                    try { this.showKeypad = localStorage.getItem('pos_keypad') !== '0'; } catch (e) {}
                    this.search();
                },
                money(n) { return Math.round((n + Number.EPSILON) * 100) / 100; },
                lineTotal(l) { return this.money((+l.qty || 0) * l.price); },
                get total() { return this.money(this.cart.reduce((s, l) => s + this.lineTotal(l), 0)); },
                get paid() { return this.payments.reduce((s, p) => s + (parseFloat(p.amount) || 0), 0); },
                get change() { return Math.round((this.paid - this.total) * 100) / 100; },
                get wpWeight() { return Math.round((parseFloat(this.wp.weight) || 0) * 1000) / 1000; },
                get wpTotal() { return this.wp.product ? this.money(this.wpWeight * this.wp.product.price) : 0; },

                async search() {
                    const r = await fetch(`{{ route('pos.products') }}?q=${encodeURIComponent(this.q)}`, { headers: { Accept: 'application/json' } });
                    this.results = await r.json();
                },
                enter() {
                    const hit = this.results.find(p => p.barcode === this.q || p.code === this.q) || (this.results.length === 1 ? this.results[0] : null);
                    if (hit) { this.add(hit); this.q = ''; this.search(); }
                },
                add(p) {
                    if (p.by_weight) { this.openWeight(p); return; } // producto por kilo: pide el peso
                    const line = this.cart.find(l => l.product_id === p.id);
                    line ? line.qty++ : this.cart.push({ product_id: p.id, name: p.name, price: p.price, qty: 1, by_weight: false });
                    this.$refs.search.focus();
                },

                // ---- Peso / monto de productos por kilo ----
                openWeight(p) {
                    if (document.activeElement) document.activeElement.blur();
                    this.wp = { open: true, product: p, field: 'weight', weight: '', amount: '', fresh: true };
                },
                closeWeight() {
                    this.wp.open = false;
                    this.$nextTick(() => this.$refs.search.focus());
                },
                setField(f) { this.wp.field = f; this.wp.fresh = true; },
                press(k) {
                    const f = this.wp.field, maxDec = f === 'weight' ? 3 : 2;
                    let v = this.wp.fresh ? '' : this.wp[f];
                    this.wp.fresh = false;
                    if (k === '.') {
                        if (v.includes('.')) return;
                        v = v === '' ? '0.' : v + '.';
                    } else {
                        if (v === '' && k === '00') v = '0';
                        else if (v === '0') v = k === '00' ? '0' : k;
                        else v += k;
                        if (v.includes('.') && v.split('.')[1].length > maxDec) return;
                        if (parseFloat(v) > 9999) return;
                    }
                    this.wp[f] = v;
                    this.sync(f);
                },
                back() {
                    const f = this.wp.field;
                    this.wp[f] = this.wp.fresh ? '' : this.wp[f].slice(0, -1);
                    this.wp.fresh = false;
                    this.sync(f);
                },
                clearW() { this.wp.weight = ''; this.wp.amount = ''; this.wp.fresh = true; },
                sync(from) {
                    const price = this.wp.product.price;
                    if (from === 'weight') {
                        const w = parseFloat(this.wp.weight) || 0;
                        this.wp.amount = w > 0 ? this.money(w * price).toFixed(2) : '';
                    } else {
                        const a = parseFloat(this.wp.amount) || 0;
                        this.wp.weight = a > 0 ? (Math.round(a / price * 1000) / 1000).toFixed(3) : '';
                    }
                },
                onKey(e) {
                    if (!this.wp.open) return;
                    const k = e.key;
                    if (/^\d$/.test(k)) this.press(k);
                    else if (k === '.' || k === ',') this.press('.');
                    else if (k === 'Backspace') this.back();
                    else if (k === 'Enter') this.confirmWeight();
                    else if (k === 'Escape') this.closeWeight();
                    else if (k === 'Tab') this.setField(this.wp.field === 'weight' ? 'amount' : 'weight');
                    else return;
                    e.preventDefault();
                },
                confirmWeight() {
                    const w = this.wpWeight;
                    if (w <= 0) return;
                    const p = this.wp.product;
                    const line = this.cart.find(l => l.product_id === p.id);
                    if (line) {
                        line.qty = Math.round(((+line.qty || 0) + w) * 1000) / 1000; // otra pesada del mismo producto
                    } else {
                        this.cart.push({ product_id: p.id, name: p.name, price: p.price, qty: w, by_weight: true });
                    }
                    this.closeWeight();
                },
                toggleKeypad() {
                    this.showKeypad = !this.showKeypad;
                    try { localStorage.setItem('pos_keypad', this.showKeypad ? '1' : '0'); } catch (e) {}
                },

                async searchCustomer() {
                    if (this.custQ.length < 2) { this.custResults = []; return; }
                    const r = await fetch(`{{ route('pos.customers') }}?q=${encodeURIComponent(this.custQ)}`, { headers: { Accept: 'application/json' } });
                    this.custResults = await r.json();
                },
                exact() { this.payments = [{ method: this.payments[0].method, amount: this.total }]; },

                async submit() {
                    this.error = ''; this.ok = ''; this.busy = true;
                    try {
                        const r = await fetch(`{{ route('sales.store') }}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                            body: JSON.stringify({
                                document_type: this.docType,
                                customer_id: this.docType === 'ticket' ? null : (this.customer ? this.customer.id : null),
                                items: this.cart.map(l => ({ product_id: l.product_id, quantity: Math.round((+l.qty || 0) * 1000) / 1000 })),
                                payments: this.payments.filter(p => parseFloat(p.amount) > 0).map(p => ({ method: p.method, amount: parseFloat(p.amount) })),
                            }),
                        });
                        const data = await r.json();
                        if (!r.ok) {
                            this.error = data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'No se pudo registrar la venta.');
                            return;
                        }
                        this.ok = `Venta ${data.number} registrada por S/ ${parseFloat(data.total).toFixed(2)}` + (data.sunat_status === 'pending' ? ' · enviando a SUNAT…' : '');
                        window.open(data.pdf_url, '_blank');
                        this.cart = []; this.customer = null; this.payments = [{ method: 'cash', amount: '' }];
                        this.search();
                    } catch (e) {
                        this.error = 'Error de conexión. Intenta nuevamente.';
                    } finally {
                        this.busy = false;
                    }
                },
            };
        }
    </script>
</x-app-layout>