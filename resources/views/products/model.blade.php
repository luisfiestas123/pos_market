<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Nuevo producto</h2></x-slot>
    <div class="mx-auto max-w-2xl p-4">
        @include('partials.flash')
        <form method="POST" action="{{ route('products.model.store') }}" class="space-y-4" x-data="quickProduct()" @submit="submit($event)"
              @keydown.enter="if ($event.target.tagName === 'INPUT') $event.preventDefault()">
            @csrf
            <input type="hidden" name="origin" :value="origin">
            <input type="hidden" name="type_name" :value="type">
            <input type="hidden" name="auto_barcode" value="1">
            <input type="hidden" name="print" x-ref="print" value="0">

            <div class="grid grid-cols-2 gap-2" role="group" aria-label="De dónde viene">
                <button type="button" @click="setOrigin('made')" :aria-pressed="origin === 'made'" :class="chip(origin === 'made')" class="rounded-xl border py-4 text-lg font-semibold">Lo fabriqué</button>
                <button type="button" @click="setOrigin('bought')" :aria-pressed="origin === 'bought'" :class="chip(origin === 'bought')" class="rounded-xl border py-4 text-lg font-semibold">Lo compré</button>
            </div>

            {{-- Comprado: código de fábrica y nombre --}}
            <section x-show="origin === 'bought'" x-cloak class="space-y-3 rounded-xl bg-white p-4 shadow">
                <label class="block font-semibold">¿Qué compraste?
                    <input name="name" x-model="name" :disabled="origin !== 'bought'" maxlength="200" placeholder="Ej.: Espejo universal negro" class="mt-1 w-full rounded-lg border-gray-300 py-3 text-base font-normal"></label>
                <div>
                    <label for="bought-code" class="text-sm">Código de barras, si trae uno</label>
                    <div class="mt-1 flex gap-2">
                        <input id="bought-code" name="barcode" x-model="barcode" :disabled="origin !== 'bought' || colors.length > 1" maxlength="50" autocomplete="off" placeholder="Escanéalo o déjalo vacío" class="min-w-0 flex-1 rounded-lg border-gray-300 py-3 text-base disabled:bg-gray-100">
                        <button type="button" x-show="window.CameraScanner && CameraScanner.visible()" @click="CameraScanner.open(code => { barcode = code; return false; })" title="Leer código con la cámara" aria-label="Leer código con la cámara" class="flex w-14 flex-none items-center justify-center rounded-lg border border-gray-300 bg-white"><svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V5a1 1 0 011-1h3M16 4h3a1 1 0 011 1v3M20 16v3a1 1 0 01-1 1h-3M8 20H5a1 1 0 01-1-1v-3M8 8v8M11 8v8M13.5 8v8M16 8v8"/></svg></button>
                    </div>
                    <p x-show="colors.length > 1" class="mt-1 text-xs text-gray-600">Con varios colores, cada uno recibe su propio código.</p>
                </div>
            </section>

            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="mb-2 font-semibold">¿Qué es?</h3>
                <div class="flex flex-wrap gap-2">
                    <template x-for="t in types" :key="t">
                        <button type="button" @click="type = t" :aria-pressed="type === t" :class="chip(type === t)" class="rounded-full border px-4 py-3" x-text="t"></button>
                    </template>
                    <button type="button" x-show="adding !== 'type'" @click="adding = 'type'; extra = ''" class="rounded-full border border-dashed border-gray-500 px-4 py-3">+ Otro</button>
                </div>
                <div x-show="adding === 'type'" x-cloak class="mt-2 flex gap-2">
                    <input x-model="extra" @keydown.enter.prevent="addType()" maxlength="100" placeholder="Ej.: Quilla" aria-label="Otro tipo de pieza" class="min-w-0 flex-1 rounded-lg border-gray-300 py-3">
                    <button type="button" @click="addType()" class="rounded-lg bg-ink px-5 text-white">Agregar</button>
                </div>
            </section>

            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="font-semibold">¿Para qué moto?</h3>
                <p class="mb-2 text-sm text-gray-600" x-text="origin === 'bought' ? 'Si sirve para cualquiera, no toques nada.' : 'Puedes tocar más de una.'"></p>
                <div class="flex flex-wrap gap-2">
                    <template x-for="m in motoButtons()" :key="m.brand + '|' + m.model">
                        <button type="button" @click="toggleMoto(m)" :aria-pressed="!!picked(m)" :class="chip(!!picked(m))" class="rounded-full border px-4 py-3" x-text="m.model"></button>
                    </template>
                    <button type="button" x-show="!allMotos && motos.length > 12" @click="allMotos = true" class="rounded-full border border-gray-300 bg-gray-100 px-4 py-3">Ver todas</button>
                    <button type="button" x-show="adding !== 'moto'" @click="adding = 'moto'; extra = ''; extraBrand = ''" class="rounded-full border border-dashed border-gray-500 px-4 py-3">+ Otra moto</button>
                </div>
                <div x-show="adding === 'moto'" x-cloak class="mt-2 flex flex-wrap gap-2">
                    <input x-model="extraBrand" maxlength="60" placeholder="Marca" aria-label="Marca de la moto" list="moto-brands" class="w-32 rounded-lg border-gray-300 py-3">
                    <input x-model="extra" @keydown.enter.prevent="addMoto()" maxlength="80" placeholder="Modelo" aria-label="Modelo de la moto" class="min-w-0 flex-1 rounded-lg border-gray-300 py-3">
                    <button type="button" @click="addMoto()" class="rounded-lg bg-ink px-5 py-3 text-white">Agregar</button>
                    <datalist id="moto-brands"><template x-for="b in brands()" :key="b"><option :value="b"></option></template></datalist>
                </div>
                <p x-show="motoError" x-cloak class="mt-2 text-sm text-red-700" x-text="motoError"></p>
                <template x-for="(m, i) in selected" :key="m.brand + '|' + m.model">
                    <div class="mt-3 border-t pt-3">
                        <input type="hidden" :name="`fitments[${i}][brand]`" :value="m.brand"><input type="hidden" :name="`fitments[${i}][model]`" :value="m.model">
                        <p class="mb-2 font-semibold" x-text="`¿De qué año es la ${m.model}?`"></p>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="y in yearsOf(m)" :key="yearText(y.from, y.to)">
                                <button type="button" @click="setYears(m, 'saved', y)" :aria-pressed="isYear(m, y)" :class="chip(isYear(m, y))" class="rounded-full border px-4 py-3" x-text="yearText(y.from, y.to)"></button>
                            </template>
                            <button type="button" @click="setYears(m, 'all')" :aria-pressed="m.mode === 'all'" :class="chip(m.mode === 'all')" class="rounded-full border px-4 py-3">Todos los años</button>
                            <button type="button" @click="setYears(m, 'custom')" :aria-pressed="m.mode === 'custom'" :class="chip(m.mode === 'custom')" class="rounded-full border border-dashed px-4 py-3">+ Poner años</button>
                        </div>
                        <div x-show="m.mode === 'custom'" class="mt-2">
                            <div class="flex items-center gap-2">
                                <label class="flex-1 text-sm">Desde<input type="number" inputmode="numeric" :name="`fitments[${i}][year_from]`" x-model="m.year_from" placeholder="2018" class="mt-1 w-full rounded-lg border-gray-300 py-3 text-lg"></label>
                                <label class="flex-1 text-sm">Hasta<input type="number" inputmode="numeric" :name="`fitments[${i}][year_to]`" x-model="m.year_to" placeholder="2022" class="mt-1 w-full rounded-lg border-gray-300 py-3 text-lg"></label>
                            </div>
                            <p class="mt-1 text-sm text-gray-600">Si el modelo sigue igual hasta hoy, deja «Hasta» vacío.</p>
                        </div>
                    </div>
                </template>
            </section>

            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="font-semibold" x-text="origin === 'bought' ? 'Cantidad' : 'Color y cantidad'"></h3>
                <p class="mb-2 text-sm text-gray-600" x-text="origin === 'bought' ? 'El color es opcional.' : 'Toca los colores que tienes y pon cuántos hay.'"></p>
                <div class="flex flex-wrap gap-2">
                    <template x-for="c in colorNames" :key="c">
                        <button type="button" @click="toggleColor(c)" :aria-pressed="hasColor(c)" :class="chip(hasColor(c))" class="rounded-full border px-4 py-3" x-text="c"></button>
                    </template>
                    <button type="button" x-show="adding !== 'color'" @click="adding = 'color'; extra = ''" class="rounded-full border border-dashed border-gray-500 px-4 py-3">+ Otro</button>
                </div>
                <div x-show="adding === 'color'" x-cloak class="mt-2 flex gap-2">
                    <input x-model="extra" @keydown.enter.prevent="addColor()" maxlength="40" placeholder="Ej.: Negro mate" aria-label="Otro color" class="min-w-0 flex-1 rounded-lg border-gray-300 py-3">
                    <button type="button" @click="addColor()" class="rounded-lg bg-ink px-5 text-white">Agregar</button>
                </div>
                <template x-for="(c, i) in colors" :key="c.color">
                    <div class="mt-3 flex items-center gap-2 border-t pt-3">
                        <input type="hidden" :name="`colors[${i}][color]`" :value="c.color">
                        <span class="min-w-0 flex-1 text-lg font-medium" x-text="c.color"></span>
                        <button type="button" @click="step(c, -1)" class="h-12 w-12 rounded-lg border border-gray-300 text-xl" aria-label="Restar uno">−</button>
                        <input type="number" inputmode="numeric" min="0" step="1" :name="`colors[${i}][stock]`" x-model="c.stock" aria-label="Cantidad" class="h-12 w-20 rounded-lg border-gray-300 text-center text-lg font-semibold">
                        <button type="button" @click="step(c, 1)" class="h-12 w-12 rounded-lg border border-gray-300 text-xl" aria-label="Sumar uno">+</button>
                    </div>
                </template>
                <div x-show="origin === 'bought' && !colors.length" class="mt-3 flex items-center gap-2 border-t pt-3">
                    <span class="flex-1 text-lg font-medium">¿Cuántos hay?</span>
                    <button type="button" @click="stock = Math.max(0, (parseInt(stock) || 0) - 1)" class="h-12 w-12 rounded-lg border border-gray-300 text-xl" aria-label="Restar uno">−</button>
                    <input type="number" inputmode="numeric" min="0" step="1" name="stock" x-model="stock" aria-label="Cantidad" class="h-12 w-20 rounded-lg border-gray-300 text-center text-lg font-semibold">
                    <button type="button" @click="stock = (parseInt(stock) || 0) + 1" class="h-12 w-12 rounded-lg border border-gray-300 text-xl" aria-label="Sumar uno">+</button>
                </div>
            </section>

            <section class="rounded-xl bg-white p-4 shadow">
                <div class="grid grid-cols-2 gap-3">
                    <label class="font-semibold">Precio S/<input type="number" inputmode="decimal" step="0.01" min="0.01" name="sale_price" x-model="price" class="mt-1 w-full rounded-lg border-gray-300 py-3 text-lg"></label>
                    <label>Por mayor (opcional)<input type="number" inputmode="decimal" step="0.01" min="0.01" name="wholesale_price" x-model="wholesale" class="mt-1 w-full rounded-lg border-gray-300 py-3 text-lg"></label>
                </div>
                <details class="mt-3" @if ($errors->any()) open @endif>
                    <summary class="cursor-pointer py-2 text-indigo-600">Más datos (opcional)</summary>
                    <div class="mt-2 grid grid-cols-2 gap-3">
                        <label>Costo S/<input type="number" inputmode="decimal" step="0.01" min="0" name="cost_price" x-model="cost" class="mt-1 w-full rounded-lg border-gray-300"></label>
                        <label>Avisar si quedan<input type="number" inputmode="numeric" step="1" min="0" name="min_stock" x-model="min" placeholder="0" class="mt-1 w-full rounded-lg border-gray-300"></label>
                        <label x-show="origin === 'made'" class="col-span-2">Detalle en el nombre<input name="detail" x-model="detail" :disabled="origin !== 'made'" maxlength="80" placeholder="Ej.: con faro" class="mt-1 w-full rounded-lg border-gray-300"></label>
                        <template x-for="(c, i) in colors" :key="'p' + c.color">
                            <label x-show="colors.length > 1" class="col-span-2 flex items-center justify-between gap-2"><span x-text="'Otro precio para ' + c.color"></span>
                                <input type="number" inputmode="decimal" step="0.01" min="0.01" :name="`colors[${i}][sale_price]`" x-model="c.sale_price" :placeholder="price" class="w-28 rounded-lg border-gray-300 text-right"></label>
                        </template>
                    </div>
                </details>
            </section>

            <div class="rounded-xl bg-amber-50 p-4" x-show="preview()" x-cloak>
                <p class="text-sm text-gray-700" x-text="colors.length > 1 ? `Se guardarán ${colors.length} productos:` : 'Se guardará como:'"></p>
                <template x-for="n in names()" :key="n"><p class="font-semibold" x-text="n"></p></template>
            </div>

            <p x-show="error" x-cloak role="alert" class="rounded-lg bg-red-100 px-4 py-3 text-red-800" x-text="error"></p>
            <div class="grid gap-2 sm:grid-cols-2">
                <button @click="$refs.print.value = 1" :disabled="busy" class="rounded-xl bg-green-600 py-4 text-lg font-semibold text-white disabled:opacity-50" x-text="busy ? 'Guardando…' : 'Guardar e imprimir stickers'"></button>
                <button @click="$refs.print.value = 0" :disabled="busy" class="rounded-xl border border-gray-400 bg-white py-4 text-lg font-semibold disabled:opacity-50">Solo guardar</button>
            </div>
            <p class="text-center text-sm text-gray-600">¿Ya existe y solo entraron más? <a class="text-indigo-600 underline" href="{{ config('casamarket.production_enabled') ? route('production.index') : route('inventory.adjust.form') }}">Regístralo aquí</a></p>
        </form>
    </div>

    @include('partials.camera-scanner')
    <script>
        function quickProduct() {
            const start = @js($initial);
            return {
                types: @js($types), motos: @js($motos), years: @js((object) $years), colorNames: @js($colorNames),
                origin: start.origin, type: start.type, name: start.name, detail: start.detail, barcode: start.barcode,
                price: start.price, wholesale: start.wholesale, cost: start.cost === '0' ? '' : start.cost, min: start.min === '0' ? '' : start.min, stock: start.stock || 1,
                selected: [], colors: [], allMotos: false, adding: '', extra: '', extraBrand: '', error: '', busy: false,

                init() {
                    // Si el formulario volvió con errores, se conserva todo lo elegido
                    start.motos.forEach(m => {
                        const moto = { brand: m.brand || '', model: m.model || '' };
                        if (!moto.model) return;
                        if (!this.motos.some(x => this.same(x, moto))) this.motos.unshift(moto);
                        const row = { ...moto, year_from: m.year_from || '', year_to: m.year_to || '', mode: 'all' };
                        if (row.year_from || row.year_to) row.mode = this.yearsOf(row).some(y => this.sameYears(row, y)) ? 'saved' : 'custom';
                        this.selected.push(row);
                    });
                    start.colors.forEach(c => {
                        if (!this.colorNames.includes(c.color)) this.colorNames.unshift(c.color);
                        this.colors.push({ color: c.color, stock: c.stock ?? 0, sale_price: c.sale_price || '' });
                    });
                    if (this.type && !this.types.includes(this.type)) this.types.unshift(this.type);
                    if (!this.type && this.origin === 'bought') this.type = this.defaultBought();
                },
                chip(on) { return on ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white'; },
                defaultBought() { return this.types.find(t => t.toLowerCase().startsWith('accesorio')) || ''; },
                setOrigin(o) {
                    if (o === this.origin) return;
                    this.origin = o;
                    const acc = this.defaultBought();
                    if (o === 'bought' && !this.type) this.type = acc;
                    else if (o === 'made' && this.type === acc) this.type = '';
                },
                addType() {
                    const t = this.extra.trim();
                    if (!t) return;
                    const found = this.types.find(x => x.toLowerCase() === t.toLowerCase());
                    if (!found) this.types.push(t);
                    this.type = found || t; this.adding = ''; this.extra = '';
                },

                same(a, b) { return (a.brand + '|' + a.model).toLowerCase() === (b.brand + '|' + b.model).toLowerCase(); },
                picked(m) { return this.selected.find(x => this.same(x, m)); },
                motoButtons() { return this.allMotos ? this.motos : this.motos.filter((m, i) => i < 12 || this.picked(m)); },
                brands() { return [...new Set(this.motos.map(m => m.brand).filter(Boolean))]; },
                toggleMoto(m) {
                    if (this.picked(m)) this.selected = this.selected.filter(x => !this.same(x, m));
                    else this.selected.push({ brand: m.brand, model: m.model, year_from: '', year_to: '', mode: '' });
                },
                // Los años: los ya usados en esa moto, todos, o escritos a mano
                yearsOf(m) { return this.years[(m.brand + '|' + m.model).toLowerCase()] || []; },
                yearText(from, to) {
                    if (from && to) return String(from) === String(to) ? String(from) : from + '–' + to;
                    return from ? 'desde ' + from : (to ? 'hasta ' + to : '');
                },
                sameYears(m, y) { return String(m.year_from || '') === String(y.from || '') && String(m.year_to || '') === String(y.to || ''); },
                isYear(m, y) { return m.mode === 'saved' && this.sameYears(m, y); },
                setYears(m, mode, y = {}) {
                    if (mode === 'custom' && m.mode === 'custom') return;
                    m.mode = mode; m.year_from = y.from || ''; m.year_to = y.to || '';
                },
                yearError(m) {
                    if (!m.mode) return this.origin === 'made' ? `Elige de qué año es la ${m.model}. Si entra en cualquiera, toca «Todos los años».` : '';
                    if (m.mode !== 'custom') return '';
                    const [from, to] = [+m.year_from || 0, +m.year_to || 0];
                    if (!from && !to) return `Escribe los años de la ${m.model} o toca «Todos los años».`;
                    if ([from, to].some(y => y && (y < 1950 || y > 2100 || !Number.isInteger(y)))) return 'Escribe el año con 4 números. Ej.: 2018.';
                    return from && to && to < from ? 'El año «Hasta» no puede ser menor que «Desde».' : '';
                },
                motoError: '',
                addMoto() {
                    const m = { brand: this.extraBrand.trim(), model: this.extra.trim() };
                    this.motoError = '';
                    if (!m.model) return;
                    if (!m.brand) { // si el modelo ya existe, se usa con su marca
                        const known = this.motos.find(x => x.brand && x.model.toLowerCase() === m.model.toLowerCase());
                        if (!known) { this.motoError = `Escribe también la marca de la ${m.model}. Ej.: Yamaha.`; return; }
                        m.brand = known.brand; m.model = known.model;
                    }
                    const found = this.motos.find(x => this.same(x, m));
                    if (!found) this.motos.unshift(m);
                    if (!this.picked(m)) this.toggleMoto(found || m);
                    this.adding = ''; this.extra = ''; this.extraBrand = '';
                },

                hasColor(c) { return this.colors.some(x => x.color.toLowerCase() === c.toLowerCase()); },
                toggleColor(c) {
                    if (this.hasColor(c)) this.colors = this.colors.filter(x => x.color.toLowerCase() !== c.toLowerCase());
                    else this.colors.push({ color: c, stock: 1, sale_price: '' });
                },
                addColor() {
                    const c = this.extra.trim();
                    if (!c) return;
                    const found = this.colorNames.find(x => x.toLowerCase() === c.toLowerCase());
                    if (!found) this.colorNames.push(c);
                    if (!this.hasColor(c)) this.toggleColor(found || c);
                    this.adding = ''; this.extra = '';
                },
                step(c, d) { c.stock = Math.max(0, (parseInt(c.stock) || 0) + d); },

                // Igual que lo arma el servidor
                preview() {
                    if (this.origin === 'bought') return this.name.trim();
                    if (!this.type) return '';
                    const models = [...new Set(this.selected.map(m => m.model))].join('/');
                    const all = [...new Set(this.selected.map(m => this.yearText(m.year_from, m.year_to)))], years = all.length === 1 ? all[0] : '';
                    return [this.type, this.detail.trim(), models, years].filter(Boolean).join(' ');
                },
                names() { const n = this.preview(); return this.colors.length ? this.colors.map(c => n + ' ' + c.color) : [n]; },
                submit(e) {
                    const stop = text => { e.preventDefault(); this.error = text; };
                    if (this.busy) { e.preventDefault(); return; }
                    if (this.origin === 'bought' && !this.name.trim()) return stop('Escribe qué compraste.');
                    if (this.origin === 'made' && !this.type) return stop('Toca qué pieza es.');
                    const badYear = this.selected.map(m => this.yearError(m)).find(Boolean);
                    if (badYear) return stop(badYear);
                    if (this.origin === 'made' && !this.colors.length) return stop('Toca al menos un color. Si aún no está pintada, toca «Sin pintar».');
                    if (!(parseFloat(this.price) > 0)) return stop('Escribe el precio.');
                    if (parseFloat(this.wholesale) > parseFloat(this.price)) return stop('El precio por mayor no puede ser más alto que el precio.');
                    this.error = ''; this.busy = true;
                },
            };
        }
        window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
    </script>
</x-app-layout>
