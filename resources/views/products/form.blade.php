<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">{{ $product->exists ? 'Editar' : 'Nuevo' }} producto</h2></x-slot>
    <div class="mx-auto max-w-3xl p-4">
        @include('partials.flash')
        <form method="POST" enctype="multipart/form-data" class="grid grid-cols-1 gap-4 rounded bg-white p-6 shadow sm:grid-cols-2"
              x-data="barcodeGen()"
              action="{{ $product->exists ? route('products.update', $product) : route('products.store') }}">
            @csrf @if ($product->exists) @method('PUT') @endif
            <label>Código<input name="code" x-ref="code" value="{{ old('code', $product->code) }}" class="mt-1 w-full rounded border-gray-300" required></label>
            <label>Código de barras<input name="barcode" x-ref="barcode" @keydown.enter.prevent value="{{ old('barcode', $product->barcode) }}" class="mt-1 w-full rounded border-gray-300"></label>
            <div class="sm:col-span-2 -mt-2 flex flex-wrap items-center gap-3 text-sm">
                <button type="button" @click="generate()" :disabled="busy"
                        class="rounded border border-gray-300 bg-white px-3 py-1.5 font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                    <span x-text="busy ? 'Generando…' : 'Generar código de barras'"></span>
                </button>
                <span class="text-xs text-gray-500">Para productos sin código de barras: crea uno interno (EAN-13) listo para imprimir en etiquetas. Si “Código” está vacío, usa el mismo.</span>
                <span x-show="error" x-cloak class="text-red-600" x-text="error"></span>
            </div>
            <label class="sm:col-span-2">Nombre<input name="name" value="{{ old('name', $product->name) }}" class="mt-1 w-full rounded border-gray-300" required></label>
            <label>Categoría
                <select name="category_id" class="mt-1 w-full rounded border-gray-300">
                    <option value="">—</option>
                    @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('category_id', $product->category_id) == $c->id)>{{ $c->name }}</option>@endforeach
                </select>
            </label>
            <label>Unidad (SUNAT)
                <select name="unit_code" class="mt-1 w-full rounded border-gray-300">
                    @foreach (['NIU' => 'Unidad', 'KGM' => 'Kilogramo', 'LTR' => 'Litro', 'BX' => 'Caja', 'PK' => 'Paquete', 'ZZ' => 'Servicio'] as $k => $v)
                        <option value="{{ $k }}" @selected(old('unit_code', $product->unit_code) === $k)>{{ $v }} ({{ $k }})</option>
                    @endforeach
                </select>
            </label>
            <label>Costo (inc. IGV)<input type="number" step="0.0001" min="0" name="cost_price" value="{{ old('cost_price', $product->cost_price ?? 0) }}" class="mt-1 w-full rounded border-gray-300" required></label>
            <label>Precio de venta (inc. IGV)<input type="number" step="0.0001" min="0" name="sale_price" value="{{ old('sale_price', $product->sale_price) }}" class="mt-1 w-full rounded border-gray-300" required></label>
            <label>Precio por mayor (inc. IGV, opcional)<input type="number" step="0.0001" min="0" name="wholesale_price" value="{{ old('wholesale_price', $product->wholesale_price) }}" class="mt-1 w-full rounded border-gray-300">
                <span class="text-xs text-gray-500">Se aplica solo a los clientes marcados como mayoristas.</span></label>
            <label>Afectación IGV
                <select name="igv_affectation" class="mt-1 w-full rounded border-gray-300">
                    @foreach (['10' => 'Gravado', '20' => 'Exonerado', '30' => 'Inafecto'] as $k => $v)
                        <option value="{{ $k }}" @selected(old('igv_affectation', $product->igv_affectation) === (string) $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </label>
            <label>Stock mínimo<input type="number" step="0.001" min="0" name="min_stock" value="{{ old('min_stock', $product->min_stock ?? 0) }}" class="mt-1 w-full rounded border-gray-300"></label>
            <label class="flex items-center gap-2"><input type="checkbox" name="track_stock" value="1" @checked(old('track_stock', $product->track_stock))> Controlar stock</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $product->is_active))> Activo</label>

            @if (config('casamarket.parts_catalog'))
                <label>Color<input name="color" value="{{ old('color', $product->color) }}" maxlength="40" placeholder="Rojo, Sin pintar…" class="mt-1 w-full rounded border-gray-300"></label>
                <div class="sm:col-span-2">
                    @include('products.partials.fitments', ['rows' => old('fitments_present')
                        ? array_values((array) old('fitments'))
                        : $product->fitments->map->only(['brand', 'model', 'year_from', 'year_to'])->values()])
                </div>
                @if ($product->exists && $product->variant_group && ($colors = $product->siblings()->orderBy('color')->pluck('color'))->isNotEmpty())
                    <label class="flex items-start gap-2 rounded-lg bg-amber-50 p-3 sm:col-span-2">
                        <input type="checkbox" name="apply_to_colors" value="1" class="mt-1" @checked(old('apply_to_colors'))>
                        <span>Poner el mismo costo, precio, precio por mayor y motos compatibles a los otros colores
                            <span class="block text-xs text-gray-600">{{ $colors->implode(', ') }}. No cambia su código, foto ni stock.</span></span>
                    </label>
                @endif
            @endif

            {{-- Imagen del producto --}}
            <div class="sm:col-span-2" x-data="{ preview: @js($product->image_url), removing: false }">
                <span class="block">Imagen del producto</span>
                <div class="mt-1 flex items-center gap-4">
                    <div class="flex h-24 w-24 flex-none items-center justify-center overflow-hidden rounded border bg-gray-50">
                        <img x-show="preview && !removing" :src="preview" alt="Vista previa" class="h-full w-full object-contain">
                        <span x-show="!preview || removing" class="text-xs text-gray-400">Sin imagen</span>
                    </div>
                    <div class="space-y-2 text-sm">
                        <input type="file" name="image" accept="image/*"
                               @change="if ($event.target.files[0]) { preview = URL.createObjectURL($event.target.files[0]); removing = false }">
                        @if ($product->image_path)
                            <label class="flex items-center gap-2"><input type="checkbox" name="remove_image" value="1" x-model="removing"> Quitar imagen actual</label>
                        @endif
                        <p class="text-xs text-gray-500">JPG, PNG o WebP, hasta 4 MB. Se reduce automáticamente.</p>
                        @error('image')<p class="text-red-600">{{ $message }}</p>@enderror
                    </div>
                </div>
            </div>

            <div class="flex gap-2 sm:col-span-2">
                <button class="rounded bg-indigo-600 px-4 py-2 text-white">Guardar</button>
                <a href="{{ route('products.index') }}" class="px-4 py-2 text-gray-600">Cancelar</a>
            </div>
        </form>
    </div>

    <script>
        function barcodeGen() {
            return {
                busy: false, error: '',
                async generate() {
                    const code = this.$refs.code, barcode = this.$refs.barcode;
                    if (barcode.value.trim() && !confirm('Ya hay un código de barras. ¿Reemplazarlo por uno nuevo? Las etiquetas impresas dejarán de funcionar.')) return;
                    this.busy = true; this.error = '';
                    try {
                        const r = await fetch(@js(route('products.next-barcode')), { headers: { Accept: 'application/json' } });
                        if (!r.ok) throw new Error();
                        const d = await r.json();
                        barcode.value = d.code;
                        if (!code.value.trim()) code.value = d.code; // no pisa un código propio como CC-BROSS-ROJ
                    } catch (e) {
                        this.error = 'No se pudo generar el código. Intenta de nuevo.';
                    } finally { this.busy = false; }
                },
            };
        }
    </script>
</x-app-layout>