<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Ajuste de stock</h2></x-slot>
    @php($oldProduct = old('product_id') ? $products->firstWhere('id', (int) old('product_id')) : null)
    <div class="mx-auto max-w-xl p-4">
        @include('partials.flash')
        <form method="POST" action="{{ route('inventory.adjust') }}" class="space-y-4 rounded bg-white p-6 shadow"
              x-data="productPicker(@js($oldProduct ? ['id' => $oldProduct->id, 'name' => $oldProduct->name, 'code' => $oldProduct->code] : null), @js(route('labels.search')))"
              @submit="if (!picked) { $event.preventDefault(); error = 'Elige un producto de la lista.'; $refs.q.focus(); }">
            @csrf

            <div class="block" @click.outside="open = false">
                <label for="product-q">Producto</label>
                <input type="hidden" name="product_id" :value="picked ? picked.id : ''">

                {{-- Producto elegido --}}
                <div x-show="picked" x-cloak class="mt-1 flex items-center justify-between gap-2 rounded border border-gray-300 bg-gray-50 px-3 py-2">
                    <div class="min-w-0">
                        <p class="truncate font-medium" x-text="picked ? picked.name : ''"></p>
                        <p class="text-xs text-gray-500">
                            <span x-text="picked ? picked.code : ''"></span>
                            <span x-show="picked && picked.stock !== undefined"> · Stock actual: <span x-text="picked ? picked.stock : ''"></span></span>
                        </p>
                    </div>
                    <button type="button" @click="clear()" class="flex-none text-sm text-gray-600 underline">Cambiar</button>
                </div>

                {{-- Buscador --}}
                <div x-show="!picked" class="relative">
                    <input id="product-q" x-ref="q" x-model="q" @input.debounce.250ms="search()" @focus="open = results.length > 0"
                           @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)"
                           @keydown.enter.prevent="enter()" @keydown.escape="open = false"
                           type="text" autocomplete="off" placeholder="Escribe el nombre, el código o escanea el código de barras"
                           class="mt-1 w-full rounded border-gray-300">
                    <p x-show="loading" x-cloak class="mt-1 text-xs text-gray-500">Buscando…</p>
                    <ul x-show="open" x-cloak class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded border border-gray-200 bg-white shadow-lg">
                        <template x-for="(p, i) in results" :key="p.id">
                            <li>
                                <button type="button" @click="pick(p)" @mouseenter="active = i"
                                        :class="i === active ? 'bg-gray-100' : ''" class="block w-full px-3 py-2 text-left">
                                    <span class="block truncate font-medium" x-text="p.name"></span>
                                    <span class="block text-xs text-gray-500"><span x-text="p.code"></span> · Stock: <span x-text="p.stock"></span></span>
                                </button>
                            </li>
                        </template>
                    </ul>
                    <p x-show="searched && !loading && !results.length" x-cloak class="mt-1 text-sm text-gray-500">Sin resultados para “<span x-text="q"></span>”.</p>
                </div>
                <p x-show="error" x-cloak class="mt-1 text-sm text-red-600" x-text="error"></p>
                @error('product_id')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            <label class="block">Tipo
                <select name="type" class="mt-1 w-full rounded border-gray-300">
                    <option value="adjustment_in" @selected(old('type') === 'adjustment_in')>Entrada (+)</option>
                    <option value="adjustment_out" @selected(old('type') === 'adjustment_out')>Salida (−) merma / pérdida</option>
                </select>
            </label>
            <label class="block">Cantidad<input type="number" step="0.001" min="0.001" name="quantity" value="{{ old('quantity') }}" class="mt-1 w-full rounded border-gray-300" required></label>
            <label class="block">Motivo<input name="notes" value="{{ old('notes') }}" class="mt-1 w-full rounded border-gray-300" required></label>
            <button class="rounded bg-indigo-600 px-4 py-2 text-white">Registrar ajuste</button>
        </form>
    </div>

    <script>
        function productPicker(initial, url) {
            return {
                picked: initial, q: '', results: [], open: false, active: 0, loading: false, searched: false, error: '', seq: 0,

                async search() {
                    const term = this.q.trim();
                    this.error = '';
                    if (term.length < 1) { this.results = []; this.open = false; this.searched = false; return; }
                    const id = ++this.seq;
                    this.loading = true;
                    try {
                        const r = await fetch(url + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' } });
                        if (!r.ok) throw new Error();
                        const data = await r.json();
                        if (id !== this.seq) return; // llegó una búsqueda más nueva
                        this.results = data; this.active = 0; this.open = data.length > 0; this.searched = true;
                    } catch (e) {
                        if (id === this.seq) this.error = 'No se pudo buscar. Intenta de nuevo.';
                    } finally {
                        if (id === this.seq) this.loading = false;
                    }
                },

                move(d) {
                    if (!this.results.length) return;
                    this.open = true;
                    this.active = (this.active + d + this.results.length) % this.results.length;
                },

                // Enter (también lo que envía el lector de códigos): elige el resaltado o la coincidencia exacta
                async enter() {
                    if (this.seq && this.loading) { await new Promise(r => setTimeout(r, 350)); }
                    if (!this.results.length) { await this.search(); }
                    const term = this.q.trim();
                    const exact = this.results.find(p => p.barcode === term || p.code === term);
                    const choice = exact || this.results[this.active];
                    if (choice) this.pick(choice);
                },

                pick(p) { this.picked = p; this.open = false; this.error = ''; this.q = ''; this.results = []; },
                clear() { this.picked = null; this.$nextTick(() => this.$refs.q.focus()); },
            };
        }
    </script>
</x-app-layout>