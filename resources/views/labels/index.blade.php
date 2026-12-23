<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-bold text-ink">Etiquetas de código de barras</h2></x-slot>

    <div class="mx-auto max-w-6xl p-4 sm:px-6 lg:px-8" x-data="labels()" x-init="init()">
        @include('partials.flash')
        <div x-show="error" x-cloak class="mb-4 rounded-lg bg-red-100 px-4 py-2 text-red-800" x-text="error"></div>
        <div x-show="ok" x-cloak class="mb-4 rounded-lg bg-green-100 px-4 py-2 text-green-800" x-text="ok"></div>

        <div class="grid gap-4 lg:grid-cols-2">
            {{-- 1. Productos y cantidades --}}
            <section class="rounded-xl border border-stone-200 bg-white p-5 shadow-sm">
                <h3 class="mb-3 font-semibold text-ink">1. Elige los productos y cuántas etiquetas de cada uno</h3>

                <input x-model="q" @input.debounce.250ms="search()" placeholder="Nombre, código o código de barras…"
                       class="w-full rounded-lg border-stone-300 focus:border-indigo-500 focus:ring-indigo-500">

                <ul class="mt-2 max-h-56 divide-y divide-stone-100 overflow-y-auto" x-show="results.length">
                    <template x-for="p in results" :key="p.id">
                        <li>
                            <button type="button" @click="add(p)" class="flex w-full items-center justify-between gap-3 px-2 py-2 text-left text-sm hover:bg-stone-50">
                                <span class="truncate" x-text="p.name"></span>
                                <span class="flex-none text-xs" :class="p.has_barcode ? 'text-gray-500' : 'text-amber-700'" x-text="p.has_barcode ? p.barcode : 'sin código de barras'"></span>
                            </button>
                        </li>
                    </template>
                </ul>
                <p x-show="q && !results.length" class="mt-2 text-sm text-gray-500">Sin resultados.</p>

                <div class="mt-4">
                    <p x-show="!items.length" class="py-4 text-center text-sm text-gray-400">Busca un producto para agregarlo a la impresión.</p>
                    <template x-for="(it, i) in items" :key="it.id">
                        <div class="flex flex-wrap items-center gap-2 border-t border-stone-100 py-2 text-sm">
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium" x-text="it.name"></div>
                                <div x-show="!it.has_barcode" class="text-xs text-amber-700">Sin código de barras: se imprimirá su código interno.</div>
                            </div>
                            <div class="flex items-center gap-1">
                                <template x-for="n in [1, 10, 50, 100]" :key="n">
                                    <button type="button" @click="it.qty = n" x-text="n"
                                            :class="it.qty === n ? 'border-ink bg-ink text-white' : 'border-stone-300 bg-white hover:bg-stone-50'"
                                            class="rounded border px-2 py-1 text-xs font-medium"></button>
                                </template>
                                <input type="number" min="1" max="500" x-model.number="it.qty" class="w-20 rounded-lg border-stone-300 px-2 py-1 text-right" aria-label="Cantidad de etiquetas">
                                <button type="button" x-show="!it.by_weight && it.stock >= 1" @click="it.qty = Math.min(500, Math.floor(it.stock))" title="Una etiqueta por cada unidad en stock" class="rounded border border-stone-300 px-2 py-1 text-xs hover:bg-stone-50">= stock</button>
                                <button type="button" @click="items.splice(i, 1)" class="px-1 text-red-600" aria-label="Quitar">✕</button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="mt-3 flex items-center justify-between border-t border-stone-100 pt-3 text-sm">
                    <span class="text-gray-500">Total de etiquetas</span>
                    <b :class="total > 1000 ? 'text-red-600' : 'text-ink'" x-text="total + (total > 1000 ? ' (máximo 1.000 por impresión)' : '')"></b>
                </div>
            </section>

            {{-- 2. Papel y diseño --}}
            <section class="rounded-xl border border-stone-200 bg-white p-5 shadow-sm">
                <h3 class="mb-3 font-semibold text-ink">2. Papel y diseño</h3>

                <div class="grid grid-cols-3 gap-2">
                    <button type="button" @click="setMedia('thermal')"
                            :class="opt.media === 'thermal' ? 'border-2 border-indigo-500 bg-indigo-50' : 'border border-stone-300'" class="rounded-lg px-1 py-2 text-sm font-medium">Ticketera térmica</button>
                    <button type="button" @click="setMedia('roll')"
                            :class="opt.media === 'roll' ? 'border-2 border-indigo-500 bg-indigo-50' : 'border border-stone-300'" class="rounded-lg px-1 py-2 text-sm font-medium">Rollo de etiquetas</button>
                    <button type="button" @click="setMedia('sheet')"
                            :class="opt.media === 'sheet' ? 'border-2 border-indigo-500 bg-indigo-50' : 'border border-stone-300'" class="rounded-lg px-1 py-2 text-sm font-medium">Hoja A4</button>
                </div>

                {{-- Ticketera térmica --}}
                <div x-show="opt.media === 'thermal'" class="mt-3 space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <label class="text-sm">Ancho del papel
                            <select x-model.number="opt.paper_width" @change="applyThermal()" class="mt-1 w-full rounded-lg border-stone-300 text-sm">
                                <option value="80">80 mm (la más común)</option>
                                <option value="58">58 mm</option>
                            </select>
                        </label>
                        <label class="text-sm">Ancho imprimible (mm)
                            <input type="number" step="0.1" min="30" max="80" x-model.number="opt.w" class="mt-1 w-full rounded-lg border-stone-300 text-sm">
                        </label>
                    </div>
                    <p class="text-xs text-gray-500">Cada etiqueta sale como un ticket independiente, del ancho del papel y con el largo justo para lo que lleva. El ancho imprimible es el que informa tu impresora (72 mm en una de 80 mm, 48 mm en una de 58 mm).</p>
                    <div class="rounded-lg bg-stone-50 p-3 text-xs text-gray-600">
                        <p class="font-medium text-gray-700">Para que corte el papel entre etiquetas</p>
                        <p class="mt-1">En Windows, abre las preferencias de tu ticketera y elige "cortar el papel después de cada página". Al imprimir el PDF, usa tamaño de papel de rollo (80 mm), escala 100 % y márgenes en ninguno.</p>
                    </div>
                </div>

                {{-- Rollo --}}
                <div x-show="opt.media === 'roll'" class="mt-3 space-y-3">
                    <label class="block text-sm">Tamaño de la etiqueta
                        <select x-model="rollPreset" @change="applyRoll()" class="mt-1 w-full rounded-lg border-stone-300 text-sm">
                            <option value="40x25">40 x 25 mm</option>
                            <option value="50x30">50 x 30 mm</option>
                            <option value="60x40">60 x 40 mm</option>
                            <option value="100x50">100 x 50 mm</option>
                            <option value="custom">Otro tamaño…</option>
                        </select>
                    </label>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <label class="text-sm">Ancho (mm)<input type="number" step="0.1" min="15" x-model.number="opt.w" @input="rollPreset = 'custom'" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label>
                        <label class="text-sm">Alto (mm)<input type="number" step="0.1" min="10" x-model.number="opt.h" @input="rollPreset = 'custom'" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label>
                        <label class="text-sm">Por fila<input type="number" min="1" max="4" x-model.number="opt.cols" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label>
                        <label class="text-sm">Separación (mm)<input type="number" step="0.1" min="0" x-model.number="opt.gap_x" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label>
                    </div>
                    <p class="text-xs text-gray-500">"Por fila" es cuántas etiquetas van lado a lado en tu rollo (1, 2 o 3). Cada fila sale como una página del tamaño exacto de la etiqueta. Para una ticketera térmica usa la opción "Ticketera térmica".</p>
                </div>

                {{-- Hoja A4 --}}
                <div x-show="opt.media === 'sheet'" class="mt-3 space-y-3">
                    <label class="block text-sm">Tipo de hoja
                        <select x-model="sheetPreset" @change="applySheet()" class="mt-1 w-full rounded-lg border-stone-300 text-sm">
                            <option value="3x8">3 x 8 (24 etiquetas de 70 x 37 mm)</option>
                            <option value="4x10">4 x 10 (40 etiquetas de 52,5 x 29,7 mm)</option>
                            <option value="5x13">5 x 13 (65 etiquetas de 38,1 x 21,2 mm)</option>
                            <option value="custom">Otra hoja…</option>
                        </select>
                    </label>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <label class="text-sm">Columnas<input type="number" min="1" max="8" x-model.number="opt.cols" @input="sheetPreset = 'custom'" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label>
                        <label class="text-sm">Filas<input type="number" min="1" max="30" x-model.number="opt.rows" @input="sheetPreset = 'custom'" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label>
                        <label class="text-sm">Ancho (mm)<input type="number" step="0.1" min="15" x-model.number="opt.w" @input="sheetPreset = 'custom'" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label>
                        <label class="text-sm">Alto (mm)<input type="number" step="0.1" min="10" x-model.number="opt.h" @input="sheetPreset = 'custom'" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label>
                        <label class="text-sm">Margen izq. (mm)<input type="number" step="0.1" min="0" x-model.number="opt.margin_x" @input="sheetPreset = 'custom'" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label>
                        <label class="text-sm">Margen sup. (mm)<input type="number" step="0.1" min="0" x-model.number="opt.margin_y" @input="sheetPreset = 'custom'" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label>
                        <label class="text-sm">Separación horiz.<input type="number" step="0.1" min="0" x-model.number="opt.gap_x" @input="sheetPreset = 'custom'" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label>
                        <label class="text-sm">Separación vert.<input type="number" step="0.1" min="0" x-model.number="opt.gap_y" @input="sheetPreset = 'custom'" class="mt-1 w-full rounded-lg border-stone-300 text-sm"></label>
                    </div>
                    <p class="text-xs text-gray-500">Las medidas de cada marca de hojas pueden variar: si las etiquetas salen corridas, ajusta los márgenes y las separaciones. Prueba primero en papel normal.</p>
                </div>

                <div class="mt-4 space-y-1 border-t border-stone-100 pt-3 text-sm">
                    <p class="font-medium">Qué lleva la etiqueta</p>
                    <div class="grid gap-x-4 gap-y-1 sm:grid-cols-2">
                        <label class="flex items-center gap-2"><input type="checkbox" x-model="opt.show_store" class="rounded border-stone-300"> Nombre de la tienda</label>
                        <label class="flex items-center gap-2"><input type="checkbox" x-model="opt.show_datetime" class="rounded border-stone-300"> Fecha y hora de impresión</label>
                        <label class="flex items-center gap-2"><input type="checkbox" x-model="opt.show_name" class="rounded border-stone-300"> Nombre del producto</label>
                        <label class="flex items-center gap-2"><input type="checkbox" x-model="opt.show_category" class="rounded border-stone-300"> {{ config('casamarket.parts_catalog') ? 'Marca y modelo de la moto' : 'Categoría' }}</label>
                        <label class="flex items-center gap-2"><input type="checkbox" x-model="opt.show_code" class="rounded border-stone-300"> Número del código bajo las barras</label>
                        <label class="flex items-center gap-2"><input type="checkbox" x-model="opt.show_price" class="rounded border-stone-300"> Precio de venta</label>
                        <label class="flex items-center gap-2" x-show="opt.media === 'thermal'"><input type="checkbox" x-model="opt.show_border" class="rounded border-stone-300"> Borde punteado para cortar</label>
                    </div>
                    <p class="pt-1 text-xs text-gray-500">La fecha y hora son las del momento en que generas el PDF: sirven para saber cuándo se imprimió cada lote. En etiquetas pequeñas, cuantos más datos marques, más chica sale la letra.</p>
                </div>

                <div class="mt-5 flex flex-wrap gap-2">
                    <button type="button" @click="printDirect(false)" :disabled="busy || !items.length || total > 1000"
                            class="rounded-lg bg-green-600 px-5 py-2.5 font-semibold text-white hover:bg-green-700 disabled:opacity-50" x-text="busy ? 'Enviando…' : 'Imprimir en ticketera'"></button>
                    <button type="button" @click="printDirect(true)" :disabled="busy || !items.length"
                            class="rounded-lg border border-green-600 bg-white px-5 py-2.5 font-medium text-green-700 hover:bg-green-50 disabled:opacity-50">Probar 1 por producto</button>
                    <button type="button" @click="generate(false)" :disabled="busy || !items.length || total > 1000"
                            class="rounded-lg bg-indigo-600 px-5 py-2.5 font-semibold text-white hover:bg-indigo-700 disabled:opacity-50" x-text="busy ? 'Generando…' : 'Generar PDF'"></button>
                    <button type="button" @click="generate(true)" :disabled="busy || !items.length"
                            class="rounded-lg border border-stone-300 bg-white px-5 py-2.5 font-medium text-gray-700 hover:bg-stone-50 disabled:opacity-50">Vista previa (1 por producto)</button>
                </div>
                <p class="mt-2 text-xs text-gray-500">«Imprimir en ticketera» envía las etiquetas directo a la impresora configurada en Ajustes → Impresora{{ auth()->user()->role->value === 'admin' ? '' : ' (la configura el administrador)' }}. Usa los datos marcados arriba; el papel y el corte los define esa configuración.</p>
                <p class="mt-2 text-xs text-gray-500">El PDF se abre en otra pestaña. Al imprimirlo, elige escala 100 % (sin "ajustar a la página") para que las medidas sean exactas.</p>
            </section>
        </div>
    </div>

    <script>
        function labels() {
            return {
                q: '', results: [], items: @js($items), busy: false, error: '', ok: '',
                rollPreset: '50x30', sheetPreset: '3x8',
                opt: {
                    media: 'thermal', paper_width: 80, w: 72, h: 50, cols: 1, rows: 1, gap_x: 0, gap_y: 0, margin_x: 0, margin_y: 0,
                    show_store: true, show_datetime: true, show_name: true, show_category: true, show_code: true, show_price: true, show_border: true,
                },
                rollPresets: { '40x25': [40, 25], '50x30': [50, 30], '60x40': [60, 40], '100x50': [100, 50] },
                sheetPresets: {
                    '3x8': { cols: 3, rows: 8, w: 70, h: 37, margin_x: 0, margin_y: 0, gap_x: 0, gap_y: 0 },
                    '4x10': { cols: 4, rows: 10, w: 52.5, h: 29.7, margin_x: 0, margin_y: 0, gap_x: 0, gap_y: 0 },
                    '5x13': { cols: 5, rows: 13, w: 38.1, h: 21.2, margin_x: 4.7, margin_y: 10.7, gap_x: 2.5, gap_y: 0 },
                },

                init() {
                    // Se recuerda el último papel y diseño usado
                    try {
                        const saved = JSON.parse(localStorage.getItem('label_opts_v2') || 'null');
                        if (saved && saved.opt) {
                            this.opt = { ...this.opt, ...saved.opt };
                            this.rollPreset = saved.rollPreset || this.rollPreset;
                            this.sheetPreset = saved.sheetPreset || this.sheetPreset;
                        }
                    } catch (e) {}
                    this.$watch('opt', () => this.save());
                    this.$watch('rollPreset', () => this.save());
                    this.$watch('sheetPreset', () => this.save());
                },
                save() {
                    try { localStorage.setItem('label_opts_v2', JSON.stringify({ opt: this.opt, rollPreset: this.rollPreset, sheetPreset: this.sheetPreset })); } catch (e) {}
                },

                get total() { return this.items.reduce((s, i) => s + (parseInt(i.qty) || 0), 0); },

                async search() {
                    if (!this.q.trim()) { this.results = []; return; }
                    const r = await fetch(`{{ route('labels.search') }}?q=${encodeURIComponent(this.q)}`, { headers: { Accept: 'application/json' } });
                    this.results = await r.json();
                },
                add(p) {
                    const existing = this.items.find(i => i.id === p.id);
                    if (existing) existing.qty = Math.min(500, (parseInt(existing.qty) || 0) + 1);
                    else this.items.push({ ...p, qty: 1 });
                    this.q = ''; this.results = [];
                },

                // Al cambiar de papel se ajustan las medidas y los datos que normalmente lleva cada tipo
                setMedia(m) {
                    this.opt.media = m;
                    if (m === 'thermal') {
                        this.applyThermal();
                        this.opt.show_store = true; this.opt.show_datetime = true; this.opt.show_category = true;
                    } else {
                        m === 'roll' ? this.applyRoll() : this.applySheet();
                        this.opt.show_store = false; this.opt.show_datetime = false; this.opt.show_category = @js((bool) config('casamarket.parts_catalog'));
                    }
                },
                applyThermal() {
                    this.opt.cols = 1; this.opt.rows = 1;
                    this.opt.gap_x = 0; this.opt.gap_y = 0; this.opt.margin_x = 0; this.opt.margin_y = 0;
                    this.opt.w = this.opt.paper_width === 58 ? 48 : 72;
                    this.opt.h = 50; // el largo real lo calcula el servidor según lo que se imprima
                },
                applyRoll() {
                    const p = this.rollPresets[this.rollPreset];
                    if (!p) return;
                    this.opt.w = p[0]; this.opt.h = p[1];
                    this.opt.rows = 1; this.opt.margin_x = 0; this.opt.margin_y = 0; this.opt.gap_y = 0;
                    if (this.opt.cols > 4) this.opt.cols = 1;
                },
                applySheet() {
                    const p = this.sheetPresets[this.sheetPreset];
                    if (p) Object.assign(this.opt, p);
                },

                async printDirect(preview) {
                    if (!this.items.length) return;
                    this.error = ''; this.ok = ''; this.busy = true;
                    try {
                        const r = await fetch(`{{ route('labels.print') }}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                            body: JSON.stringify({
                                preview,
                                show_store: !!this.opt.show_store, show_datetime: !!this.opt.show_datetime, show_name: !!this.opt.show_name,
                                show_category: !!this.opt.show_category, show_code: !!this.opt.show_code, show_price: !!this.opt.show_price,
                                items: this.items.map(i => ({ product_id: i.id, qty: Math.max(1, parseInt(i.qty) || 1) })),
                            }),
                        });
                        const d = await r.json().catch(() => ({}));
                        if (!r.ok) { this.error = d.errors ? Object.values(d.errors).flat()[0] : (d.message || 'No se pudo imprimir.'); return; }
                        this.ok = d.message;
                        if (d.rawbt) window.rawbt(d.rawbt);
                    } catch (e) {
                        this.error = 'Error de conexión. Intenta nuevamente.';
                    } finally {
                        this.busy = false;
                    }
                },

                async generate(preview) {
                    if (!this.items.length) return;
                    this.error = ''; this.busy = true;
                    // La pestaña se abre ya, dentro del clic, para que el navegador no la bloquee como ventana emergente
                    const win = window.open('about:blank', '_blank');
                    try {
                        const r = await fetch(`{{ route('labels.pdf') }}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                            body: JSON.stringify({
                                ...this.opt,
                                preview,
                                items: this.items.map(i => ({ product_id: i.id, qty: Math.max(1, parseInt(i.qty) || 1) })),
                            }),
                        });
                        if (!r.ok) {
                            const d = await r.json().catch(() => ({}));
                            this.error = d.errors ? Object.values(d.errors).flat()[0] : (d.message || 'No se pudo generar el PDF.');
                            if (win) win.close();
                            return;
                        }
                        const url = URL.createObjectURL(await r.blob());
                        if (win) win.location = url; else window.open(url, '_blank');
                    } catch (e) {
                        this.error = 'Error de conexión. Intenta nuevamente.';
                        if (win) win.close();
                    } finally {
                        this.busy = false;
                    }
                },
            };
        }
    </script>
</x-app-layout>