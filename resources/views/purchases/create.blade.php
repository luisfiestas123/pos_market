<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Nueva compra</h2></x-slot>
    <div class="mx-auto max-w-5xl p-4"
         x-data='{
            products: @json($products),
            items: [{ product_id: "", quantity: 1, unit_cost: 0 }],
            add() { this.items.push({ product_id: "", quantity: 1, unit_cost: 0 }) },
            remove(i) { if (this.items.length > 1) this.items.splice(i, 1) },
            fill(i) { const p = this.products.find(x => x.id == this.items[i].product_id); if (p) this.items[i].unit_cost = p.cost_price },
            get total() { return this.items.reduce((s, r) => s + r.quantity * r.unit_cost, 0) }
         }'>
        @include('partials.flash')
        <form method="POST" action="{{ route('purchases.store') }}" class="space-y-4 rounded bg-white p-6 shadow">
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
                <template x-for="(row, i) in items" :key="i">
                    <tr>
                        <td class="pr-2">
                            <select :name="`items[${i}][product_id]`" x-model="row.product_id" @change="fill(i)" class="w-full rounded border-gray-300" required>
                                <option value="">Seleccione…</option>
                                <template x-for="p in products" :key="p.id"><option :value="p.id" x-text="`${p.code} · ${p.name}`"></option></template>
                            </select>
                        </td>
                        <td class="pr-2"><input type="number" step="0.001" min="0.001" :name="`items[${i}][quantity]`" x-model.number="row.quantity" class="w-full rounded border-gray-300"></td>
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
</x-app-layout>
