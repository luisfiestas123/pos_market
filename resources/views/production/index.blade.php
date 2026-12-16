<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Entrada al almacén</h2></x-slot>
    <div class="mx-auto max-w-2xl space-y-4 p-4">
        @include('partials.flash')
        @include('partials.print-labels')

        <form method="POST" action="{{ route('production.store') }}" class="space-y-4 rounded-xl bg-white p-4 shadow sm:p-6"
              x-data="productionForm(@js($rows), @js(route('labels.search')))" @submit="submit($event)">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="origin" :value="origin">
            <div class="grid grid-cols-2 gap-2" role="group" aria-label="De dónde viene">
                <button type="button" @click="origin = 'made'" :aria-pressed="origin === 'made'" :class="origin === 'made' ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white'" class="rounded-xl border py-3 font-semibold">Lo fabriqué</button>
                <button type="button" @click="origin = 'bought'" :aria-pressed="origin === 'bought'" :class="origin === 'bought' ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white'" class="rounded-xl border py-3 font-semibold">Lo compré</button>
            </div>

            <div class="relative" @click.outside="results = []">
                <label for="prod-q" class="text-sm font-medium">Escanea el sticker o busca</label>
                <div class="mt-1 flex gap-2">
                <input id="prod-q" x-ref="q" x-model="q" @input.debounce.250ms="search()" @keydown.enter.prevent="enter()" @keydown.escape="results = []"
                       type="text" autocomplete="off" placeholder="Ej.: carenado bross rojo" class="min-w-0 flex-1 rounded-lg border-gray-300 py-3 text-base">
                <button type="button" x-show="window.CameraScanner && CameraScanner.visible()" @click="scanWithCamera()" title="Leer código con la cámara" aria-label="Leer código con la cámara"
                        class="flex w-14 flex-none items-center justify-center rounded-lg border border-gray-300 bg-white"><svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V5a1 1 0 011-1h3M16 4h3a1 1 0 011 1v3M20 16v3a1 1 0 01-1 1h-3M8 20H5a1 1 0 01-1-1v-3M8 8v8M11 8v8M13.5 8v8M16 8v8"/></svg></button>
                </div>
                <ul x-show="results.length" x-cloak class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
                    <template x-for="p in results" :key="p.id">
                        <li><button type="button" @click="add(p)" class="block w-full px-3 py-3 text-left hover:bg-gray-100">
                            <span class="block font-medium" x-text="p.name"></span>
                            <span class="block text-xs text-gray-500" x-text="p.code + ' · Stock: ' + p.stock"></span>
                        </button></li>
                    </template>
                </ul>
                <p x-show="message" x-cloak class="mt-1 text-sm text-red-600" x-text="message"></p>
                @if (config('casamarket.parts_catalog'))
                    <a :href="newUrl()" class="mt-2 inline-block text-sm font-medium text-indigo-600">+ Es un producto nuevo</a>
                @endif
            </div>

            <ul class="divide-y divide-gray-100" x-show="rows.length">
                <template x-for="(r, i) in rows" :key="r.id">
                    <li class="flex flex-wrap items-center gap-2 py-3">
                        <input type="hidden" :name="`items[${i}][product_id]`" :value="r.id">
                        <div class="min-w-0 flex-1 basis-40">
                            <p class="font-medium" x-text="r.name"></p>
                            <p class="text-xs text-gray-500" x-text="r.code"></p>
                        </div>
                        <div class="flex items-center gap-1">
                            <button type="button" @click="step(r, -1)" class="h-11 w-11 rounded-lg border border-gray-300 text-xl" aria-label="Restar uno">−</button>
                            <input type="number" inputmode="decimal" step="any" min="0" :name="`items[${i}][quantity]`" x-model="r.qty" aria-label="Cantidad"
                                   class="h-11 w-20 rounded-lg border-gray-300 text-center text-lg font-semibold">
                            <button type="button" @click="step(r, 1)" class="h-11 w-11 rounded-lg border border-gray-300 text-xl" aria-label="Sumar uno">+</button>
                            <button type="button" @click="rows.splice(i, 1)" class="h-11 w-9 text-red-600" aria-label="Quitar">✕</button>
                        </div>
                        <label x-show="origin === 'bought'" class="flex w-full items-center justify-end gap-2 text-sm text-gray-600">Costo de cada uno (opcional) S/
                            <input type="number" inputmode="decimal" step="0.01" min="0" :name="`items[${i}][unit_cost]`" x-model="r.cost" class="w-28 rounded-lg border-gray-300 text-right text-base text-black"></label>
                    </li>
                </template>
            </ul>
            <p x-show="!rows.length" class="rounded-lg bg-gray-50 py-6 text-center text-sm text-gray-500">Todavía no agregaste productos.</p>

            <label class="block text-sm font-medium">Nota (opcional)
                <input name="notes" value="{{ old('notes') }}" maxlength="200" placeholder="Ej.: lote de la mañana" class="mt-1 w-full rounded-lg border-gray-300 text-base font-normal">
            </label>
            <input type="hidden" name="print" x-ref="print" value="0">
            <div class="grid gap-2 sm:grid-cols-2">
                <button @click="$refs.print.value = 1" :disabled="busy || !rows.length" class="rounded-xl bg-green-600 py-3 text-lg font-semibold text-white disabled:opacity-50"
                        x-text="busy ? 'Guardando…' : 'Guardar e imprimir stickers'"></button>
                <button @click="$refs.print.value = 0" :disabled="busy || !rows.length" class="rounded-xl border border-gray-400 bg-white py-3 text-lg font-semibold disabled:opacity-50">Solo guardar</button>
            </div>
        </form>

        <div class="rounded-xl bg-white p-4 shadow">
            <h3 class="mb-2 font-semibold">Últimas entradas</h3>
            @forelse ($recent as $m)
                <div class="flex items-start justify-between gap-3 border-t py-2 text-sm first:border-0">
                    <div class="min-w-0">
                        <p>{{ $m->product?->name }}</p>
                        <p class="text-xs text-gray-500">{{ $m->created_at->format('d/m/Y H:i') }} · {{ $m->type === 'purchase' ? 'Comprado' : 'Fabricado' }} · {{ $m->user?->name }}@if ($m->notes) · {{ $m->notes }}@endif</p>
                    </div>
                    <span class="flex-none text-right"><b class="text-green-700">+{{ $m->quantity + 0 }}</b><span class="block text-xs text-gray-500">quedó en {{ $m->stock_after + 0 }}</span></span>
                </div>
            @empty
                <p class="text-sm text-gray-500">Aún no hay entradas.</p>
            @endforelse
            <p class="mt-3 text-xs text-gray-500">¿Te equivocaste? Corrígelo con una salida en <a class="text-indigo-600 underline" href="{{ route('inventory.adjust.form') }}">Ajuste de stock</a>.</p>
        </div>
    </div>

    @include('partials.camera-scanner')
    <script>
        function productionForm(rows, url) {
            return {
                rows, origin: @js(old('origin') === 'bought' ? 'bought' : 'made'), q: '', results: [], message: '', seq: 0, busy: false,
                // Un código numérico que no existe se lleva al formulario nuevo, para no escanearlo otra vez
                newUrl() {
                    const code = this.q.trim();
                    return @js(route('products.model.create')) + '?origin=' + this.origin + (/^\d{6,14}$/.test(code) ? '&barcode=' + code : '');
                },
                async search() {
                    const term = this.q.trim(), id = ++this.seq;
                    this.message = '';
                    if (!term) { this.results = []; return false; }
                    try {
                        const r = await fetch(url + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' } });
                        if (!r.ok) throw new Error();
                        const data = await r.json();
                        if (term !== this.q.trim()) return false; // ya se escribió otra cosa
                        this.results = data;
                        if (!data.length) this.message = 'Sin resultados.';
                        return true;
                    } catch (e) {
                        if (id === this.seq) this.message = 'No se pudo buscar. Intenta de nuevo.';
                        return false;
                    }
                },
                async enter() {
                    const term = this.q.trim().toLowerCase();
                    if (!term || !await this.search()) return;
                    const hit = this.results.find(p => p.barcode === term || p.code.toLowerCase() === term) || (this.results.length === 1 ? this.results[0] : null);
                    if (hit) this.add(hit);
                },
                scanWithCamera() {
                    CameraScanner.open(async code => {
                        try {
                            const r = await fetch(url + '?q=' + encodeURIComponent(code), { headers: { Accept: 'application/json' } });
                            if (!r.ok) throw new Error();
                            const hit = (await r.json()).find(p => p.barcode === code || p.code.toLowerCase() === code.toLowerCase());
                            if (!hit) { this.q = code; return `No se encontró ${code}. Toca Listo y «Es un producto nuevo».`; }
                            this.add(hit);
                            return `${hit.name}: ${this.rows.find(x => x.id === hit.id).qty}`;
                        } catch (e) { return 'No se pudo buscar. Intenta de nuevo.'; }
                    });
                },
                add(p) {
                    const row = this.rows.find(r => r.id === p.id);
                    if (row) row.qty = (parseFloat(row.qty) || 0) + 1;
                    else this.rows.push({ id: p.id, name: p.name, code: p.code, qty: 1, cost: '' });
                    this.q = ''; this.results = []; this.message = '';
                    this.$refs.q.focus();
                },
                step(r, d) { r.qty = Math.max(1, (parseFloat(r.qty) || 0) + d); },
                submit(e) {
                    if (this.busy || !this.rows.length) { e.preventDefault(); return; }
                    if (this.rows.some(r => !(parseFloat(r.qty) > 0))) { e.preventDefault(); this.message = 'Escribe la cantidad de cada producto.'; return; }
                    this.busy = true;
                },
            };
        }
        // Al volver con «Atrás» el navegador puede mostrar el formulario ya enviado: se recarga para no repetirlo
        window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
    </script>
</x-app-layout>
