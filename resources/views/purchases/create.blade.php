<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Nueva compra</h2></x-slot>
    <div class="mx-auto max-w-5xl p-4"
         x-data="purchaseForm(@js($rows), @js(route('purchases.products')))">
        @include('partials.flash')
        <form method="POST" action="{{ route('purchases.store') }}" class="space-y-4 rounded bg-white p-6 shadow" @submit="check($event)">
            @csrf
            <div class="grid gap-4 sm:grid-cols-4">
                <label>Proveedor
                    <select name="supplier_id" class="mt-1 w-full rounded border-gray-300">
                        <option value="">—</option>
                        @foreach ($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id') == $s->id)>{{ $s->name }}</option>@endforeach
                    </select>
                </label>
                <label>Tipo doc.
                    <select name="document_type" class="mt-1 w-full rounded border-gray-300">
                        <option value="">—</option><option>Factura</option><option>Boleta</option><option>Guía</option>
                    </select>
                </label>
                <label>N° documento<input name="document_number" value="{{ old('document_number') }}" class="mt-1 w-full rounded border-gray-300"></label>
                <label>Fecha<input type="date" name="purchase_date" value="{{ old('purchase_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="mt-1 w-full rounded border-gray-300" required></label>
            </div>
            <table class="w-full text-sm">
                <thead class="text-left"><tr><th>Producto</th><th class="w-28">Cantidad</th><th class="w-32">Costo unit.</th><th class="w-28 text-right">Subtotal</th><th></th></tr></thead>
                <tbody>
                <template x-for="(row, i) in items" :key="row.key">
                    <tr class="align-top">
                        <td class="pr-2">
                            <input type="hidden" :name="`items[${i}][product_id]`" :value="row.product_id">
                            <div x-show="row.product_id" class="flex items-center justify-between gap-2 rounded border border-gray-300 bg-gray-50 px-3 py-2">
                                <span class="min-w-0" x-text="row.label"></span>
                                <button type="button" @click="clear(row)" class="flex-none text-gray-600 underline">Cambiar</button>
                            </div>
                            <div x-show="!row.product_id" class="relative" @click.outside="row.results = []">
                                <input type="text" autocomplete="off" :id="`product-${row.key}`" x-model="row.q" aria-label="Buscar producto"
                                       @input.debounce.250ms="search(row)" @keydown.enter.prevent="enter(row)" @keydown.escape="row.results = []"
                                       placeholder="Nombre, código o código de barras" class="w-full rounded border-gray-300">
                                <ul x-show="row.results.length" x-cloak class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded border border-gray-200 bg-white shadow-lg">
                                    <template x-for="p in row.results" :key="p.id">
                                        <li><button type="button" @click="pick(row, p)" class="block w-full px-3 py-2 text-left hover:bg-gray-100" x-text="`${p.code} · ${p.name}`"></button></li>
                                    </template>
                                </ul>
                                <p x-show="row.message" x-cloak class="mt-1 text-red-600" x-text="row.message"></p>
                            </div>
                        </td>
                        <td class="pr-2"><input type="number" step="0.001" min="0.001" :id="`quantity-${row.key}`" :name="`items[${i}][quantity]`" x-model.number="row.quantity" class="w-full rounded border-gray-300"></td>
                        <td class="pr-2"><input type="number" step="0.0001" min="0" :name="`items[${i}][unit_cost]`" x-model.number="row.unit_cost" class="w-full rounded border-gray-300"></td>
                        <td class="text-right" x-text="(row.quantity * row.unit_cost).toFixed(2)"></td>
                        <td class="text-right"><button type="button" @click="remove(i)" class="text-red-600">✕</button></td>
                    </tr>
                </template>
                </tbody>
            </table>
            <button type="button" @click="add()" class="text-indigo-600">+ Agregar producto</button>
            <label class="block">Notas<textarea name="notes" rows="2" class="mt-1 w-full rounded border-gray-300">{{ old('notes') }}</textarea></label>
            <div class="flex items-center justify-between">
                <p class="text-lg font-semibold">Total: S/ <span x-text="total.toFixed(2)"></span></p>
                <button class="rounded bg-indigo-600 px-6 py-2 text-white">Registrar compra</button>
            </div>
        </form>
    </div>

    <script>
        function purchaseForm(rows, url) {
            let next = 0;
            const make = (r = {}) => ({ key: next++, product_id: '', label: '', quantity: 1, unit_cost: 0, q: '', results: [], message: '', seq: 0, ...r });

            return {
                items: rows.length ? rows.map(make) : [make()],

                get total() { return this.items.reduce((s, r) => s + r.quantity * r.unit_cost, 0); },
                add() { const row = make(); this.items.push(row); this.focus(`product-${row.key}`); },
                remove(i) { if (this.items.length > 1) this.items.splice(i, 1); },
                clear(row) { row.product_id = ''; row.label = ''; this.focus(`product-${row.key}`); },
                focus(id) { this.$nextTick(() => document.getElementById(id)?.focus()); },

                // Devuelve false si llegó tarde (ya hay una búsqueda más nueva) o falló
                search(row) {
                    const term = row.q.trim();
                    if (row.job && row.jobTerm === term) return row.job; // ya se está buscando lo mismo
                    row.jobTerm = term;
                    const job = this.runSearch(row, term);
                    row.job = job;
                    job.finally(() => { if (row.jobTerm === term) row.job = null; });
                    return job;
                },

                async runSearch(row, term) {
                    const id = ++row.seq;
                    row.message = '';
                    if (!term) { row.results = []; return false; }
                    try {
                        const r = await fetch(url + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' } });
                        if (!r.ok) throw new Error();
                        const data = await r.json();
                        if (id !== row.seq) return false;
                        row.results = data;
                        if (!data.length) row.message = 'Sin resultados.';
                        return true;
                    } catch (e) {
                        if (id === row.seq) { row.results = []; row.message = 'No se pudo buscar. Intenta de nuevo.'; }
                        return false;
                    }
                },

                // Enter (o el lector de códigos): elige la coincidencia exacta, o el único resultado
                async enter(row) {
                    const term = row.q.trim();
                    if (!await this.search(row) || row.q.trim() !== term) return;
                    const low = term.toLowerCase();
                    const choice = row.results.find(p => p.barcode === term || p.code.toLowerCase() === low) || (row.results.length === 1 ? row.results[0] : null);
                    if (choice) this.pick(row, choice);
                },

                pick(row, p) {
                    row.seq++; // descarta búsquedas en curso
                    Object.assign(row, { product_id: p.id, label: `${p.code} · ${p.name}`, unit_cost: p.cost_price, q: '', results: [], message: '' });
                    this.focus(`quantity-${row.key}`);
                },

                check(event) {
                    const empty = this.items.find(r => !r.product_id);
                    if (!empty) return;
                    event.preventDefault();
                    empty.message = 'Elige un producto o quita esta línea.';
                    this.focus(`product-${empty.key}`);
                },
            };
        }
    </script>
</x-app-layout>
