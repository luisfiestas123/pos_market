{{-- Motos compatibles. Recibe $rows: lista de brand, model, year_from y year_to --}}
<div x-data="{ rows: @js($rows), add() { const l = this.rows[this.rows.length - 1]; this.rows.push({ brand: l ? l.brand : '', model: '', year_from: '', year_to: '' }); } }">
    <input type="hidden" name="fitments_present" value="1">
    <p class="font-medium">Motos compatibles</p>
    <p class="text-xs text-gray-500">Sirven para buscar: «bross 2020» encontrará este producto. Deja los años vacíos si entra en todos.</p>
    <div class="mt-2 space-y-2">
        <template x-for="(r, i) in rows" :key="i">
            <div class="grid grid-cols-2 gap-2 rounded-lg bg-gray-50 p-2 sm:grid-cols-[1fr_1.4fr_5.5rem_5.5rem_auto]">
                <input :name="`fitments[${i}][brand]`" x-model="r.brand" list="moto-brands" maxlength="60" placeholder="Marca" aria-label="Marca" class="w-full rounded border-gray-300">
                <input :name="`fitments[${i}][model]`" x-model="r.model" maxlength="80" placeholder="Modelo (Bross 125)" aria-label="Modelo" class="w-full rounded border-gray-300">
                <input :name="`fitments[${i}][year_from]`" x-model="r.year_from" type="number" inputmode="numeric" min="1950" max="2100" placeholder="Desde" aria-label="Año desde" class="w-full rounded border-gray-300">
                <input :name="`fitments[${i}][year_to]`" x-model="r.year_to" type="number" inputmode="numeric" min="1950" max="2100" placeholder="Hasta" aria-label="Año hasta" class="w-full rounded border-gray-300">
                <button type="button" @click="rows.splice(i, 1)" class="col-span-2 px-2 py-1 text-sm text-red-600 sm:col-span-1">Quitar</button>
            </div>
        </template>
    </div>
    <button type="button" @click="add()" x-show="rows.length < 20" class="mt-2 rounded border border-gray-300 bg-white px-3 py-2 text-sm">+ Agregar moto</button>
    <datalist id="moto-brands">@foreach (['Honda', 'Yamaha', 'Suzuki', 'Kawasaki', 'Bajaj', 'TVS', 'KTM', 'Hero', 'Italika', 'Zongshen', 'Lifan', 'Ronco', 'Wanxin', 'RTM', 'SSenda'] as $b)<option value="{{ $b }}">@endforeach</datalist>
</div>
