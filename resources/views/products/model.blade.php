<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Nuevo modelo con colores</h2></x-slot>
    <div class="mx-auto max-w-3xl p-4">
        @include('partials.flash')
        <form method="POST" action="{{ route('products.model.store') }}" class="space-y-6 rounded-xl bg-white p-4 shadow sm:p-6"
              x-data="modelForm(@js($colors))" @submit="if (busy || !colors.length) { $event.preventDefault(); } else { busy = true; }">
            @csrf
            <p class="text-sm text-gray-600">Escribe los datos una sola vez. Se crea un producto por cada color, con su propio código y stock.</p>

            <div class="grid gap-4 sm:grid-cols-2">
                <label class="sm:col-span-2">Nombre, sin el color
                    <input name="name" value="{{ old('name') }}" maxlength="200" placeholder="Carenado completo Bross 125" class="mt-1 w-full rounded border-gray-300" required></label>
                <label>Código base
                    <input x-model="base" @input="recode()" maxlength="40" placeholder="CC-BROSS" class="mt-1 w-full rounded border-gray-300 uppercase">
                    <span class="text-xs text-gray-500">Se le agrega el color: CC-BROSS-ROJ</span></label>
                <label>Categoría
                    <select name="category_id" class="mt-1 w-full rounded border-gray-300">
                        <option value="">—</option>
                        @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('category_id') == $c->id)>{{ $c->name }}</option>@endforeach
                    </select></label>
                <label>Costo (S/)<input type="number" inputmode="decimal" step="0.01" min="0" name="cost_price" value="{{ old('cost_price', 0) }}" class="mt-1 w-full rounded border-gray-300" required></label>
                <label>Precio de venta (S/)<input type="number" inputmode="decimal" step="0.01" min="0.01" name="sale_price" x-model="price" class="mt-1 w-full rounded border-gray-300" required></label>
                <label>Precio por mayor (opcional)<input type="number" inputmode="decimal" step="0.01" min="0.01" name="wholesale_price" value="{{ old('wholesale_price') }}" class="mt-1 w-full rounded border-gray-300"></label>
                <label>Stock mínimo por color<input type="number" inputmode="numeric" step="1" min="0" name="min_stock" value="{{ old('min_stock', 0) }}" class="mt-1 w-full rounded border-gray-300"></label>
                <label>Afectación IGV
                    <select name="igv_affectation" class="mt-1 w-full rounded border-gray-300">
                        @foreach (['10' => 'Gravado', '20' => 'Exonerado', '30' => 'Inafecto'] as $k => $v)<option value="{{ $k }}" @selected(old('igv_affectation', '10') === (string) $k)>{{ $v }}</option>@endforeach
                    </select></label>
            </div>

            <div>
                <p class="font-medium">Colores</p>
                <label class="mt-2 flex items-start gap-2 rounded-lg bg-green-50 p-3">
                    <input type="checkbox" name="auto_barcode" value="1" x-model="auto" class="mt-1">
                    <span>Generar el código de barras de cada color
                        <span class="block text-xs text-gray-600">Para piezas que fabricas tú. Al guardar podrás imprimir las etiquetas para el lector.</span></span>
                </label>
                <div class="mt-2 flex flex-wrap gap-2">
                    <template x-for="c in suggestions" :key="c">
                        <button type="button" @click="add(c)" x-show="!has(c)" x-text="'+ ' + c" class="rounded-full border border-gray-300 bg-white px-3 py-2 text-sm"></button>
                    </template>
                    <button type="button" @click="add('')" class="rounded-full border border-dashed border-gray-400 px-3 py-2 text-sm">+ Otro color</button>
                </div>
                <div class="mt-3 space-y-2">
                    <template x-for="(r, i) in colors" :key="r.key">
                        <div class="grid grid-cols-2 gap-2 rounded-lg bg-gray-50 p-3 sm:grid-cols-[1.2fr_1.4fr_6.5rem_5.5rem]">
                            <label class="text-xs text-gray-600">Color<input :name="`colors[${i}][color]`" x-model="r.color" @input="recode()" maxlength="40" required class="mt-1 w-full rounded border-gray-300 text-base text-black"></label>
                            <label class="text-xs text-gray-600">Código<input :name="`colors[${i}][code]`" x-model="r.code" @input="r.manual = true" maxlength="50" required class="mt-1 w-full rounded border-gray-300 text-base text-black"></label>
                            <label class="text-xs text-gray-600">Precio<input :name="`colors[${i}][sale_price]`" x-model="r.sale_price" type="number" inputmode="decimal" step="0.01" min="0.01" :placeholder="price || 'igual'" class="mt-1 w-full rounded border-gray-300 text-base text-black"></label>
                            <label class="text-xs text-gray-600">Stock hoy<input :name="`colors[${i}][stock]`" x-model="r.stock" type="number" inputmode="numeric" step="1" min="0" placeholder="0" class="mt-1 w-full rounded border-gray-300 text-base text-black"></label>
                            {{-- El lector termina con Enter: aquí no debe enviar el formulario --}}
                            <label class="col-span-2 text-xs text-gray-600 sm:col-span-3">Código de barras
                                <span class="mt-1 flex gap-2">
                                <input :name="`colors[${i}][barcode]`" x-model="r.barcode" @keydown.enter.prevent maxlength="50" autocomplete="off"
                                       :placeholder="auto ? 'Se genera al guardar (o escanea uno)' : 'Escanea o escribe'" class="min-w-0 flex-1 rounded border-gray-300 text-base text-black">
                                <button type="button" x-show="window.CameraScanner && CameraScanner.visible()" @click.prevent="CameraScanner.open(code => { r.barcode = code; return false; })" title="Leer código con la cámara" aria-label="Leer código con la cámara"
                                        class="flex w-12 flex-none items-center justify-center rounded border border-gray-300 bg-white text-black"><svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V5a1 1 0 011-1h3M16 4h3a1 1 0 011 1v3M20 16v3a1 1 0 01-1 1h-3M8 20H5a1 1 0 01-1-1v-3M8 8v8M11 8v8M13.5 8v8M16 8v8"/></svg></button></span></label>
                            <button type="button" @click="colors.splice(i, 1); recode()" class="col-span-2 py-1 text-sm text-red-600 sm:col-span-1 sm:self-end sm:py-2">Quitar</button>
                        </div>
                    </template>
                    <p x-show="!colors.length" class="rounded-lg bg-gray-50 py-5 text-center text-sm text-gray-500">Toca los colores que fabricas.</p>
                </div>
                <p class="mt-1 text-xs text-gray-500">Deja el precio vacío para usar el mismo en todos los colores.</p>
            </div>

            @include('products.partials.fitments', ['rows' => array_values((array) old('fitments')) ?: [['brand' => '', 'model' => '', 'year_from' => '', 'year_to' => '']]])

            <div class="flex gap-2">
                <button :disabled="busy || !colors.length" class="flex-1 rounded-xl bg-green-600 py-3 font-semibold text-white disabled:opacity-50"
                        x-text="busy ? 'Guardando…' : (colors.length ? 'Crear ' + colors.length + (colors.length === 1 ? ' producto' : ' productos') : 'Elige al menos un color')"></button>
                <a href="{{ route('products.index') }}" class="px-4 py-3 text-gray-600">Cancelar</a>
            </div>
        </form>
    </div>

    @include('partials.camera-scanner')
    <script>
        function modelForm(old) {
            let key = 0;
            return {
                auto: @js(session()->hasOldInput() ? (bool) old('auto_barcode') : true),
                base: '', price: @js(old('sale_price', '')), busy: false,
                suggestions: ['Negro', 'Rojo', 'Azul', 'Blanco', 'Amarillo', 'Verde', 'Naranja', 'Sin pintar'],
                // Si el formulario volvió con errores se respetan los códigos ya escritos
                colors: old.map(c => ({ key: ++key, manual: true, color: c.color || '', code: c.code || '', barcode: c.barcode || '', sale_price: c.sale_price || '', stock: c.stock || '' })),
                has(name) { return this.colors.some(c => c.color.trim().toLowerCase() === name.toLowerCase()); },
                add(name) {
                    this.colors.push({ key: ++key, manual: false, color: name, code: '', barcode: '', sale_price: '', stock: '' });
                    this.recode();
                },
                // Rojo → ROJ, Negro mate → NEGM, Sin pintar → SINP
                suffix(color) {
                    const w = color.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toUpperCase().replace(/[^A-Z0-9 ]/g, ' ').trim().split(/\s+/);
                    return w[0] ? w[0].slice(0, 3) + w.slice(1).map(x => x[0]).join('') : '';
                },
                recode() {
                    const used = new Set(this.colors.filter(c => c.manual).map(c => c.code.trim().toUpperCase()));
                    const base = this.base.trim().toUpperCase();
                    this.colors.filter(c => !c.manual).forEach(c => {
                        const s = this.suffix(c.color);
                        if (!base || !s) { c.code = ''; return; }
                        let code = base + '-' + s, n = 2;
                        while (used.has(code)) code = base + '-' + s + (n++);
                        used.add(code);
                        c.code = code;
                    });
                },
            };
        }
        window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
    </script>
</x-app-layout>
