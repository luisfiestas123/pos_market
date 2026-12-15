<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Inventario</h2></x-slot>
    <div class="mx-auto max-w-5xl p-4">
        @include('partials.flash')
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <form class="flex items-center gap-2">
                <input name="q" value="{{ request('q') }}" placeholder="Buscar" class="rounded border-gray-300">
                <label class="flex items-center gap-1"><input type="checkbox" name="low" value="1" @checked(request('low'))> Stock bajo</label>
                <button class="rounded bg-gray-800 px-3 text-white">Filtrar</button>
            </form>
            <div class="flex items-center gap-4">
                <span class="text-sm">Valorizado: <b>S/ {{ number_format($valuation, 2) }}</b></span>
                <a href="{{ route('inventory.adjust.form') }}" class="rounded bg-indigo-600 px-4 py-2 text-white">Ajustar stock</a>
            </div>
        </div>
        <table class="w-full rounded bg-white text-sm shadow">
            <thead class="bg-gray-50 text-left"><tr><th class="p-2">Código</th><th>Producto</th><th class="text-right">Stock</th><th class="text-right">Mínimo</th><th class="text-right">Valor</th><th></th></tr></thead>
            <tbody>
            @foreach ($products as $p)
                @php($byWeight = $p->allowsDecimalQuantity())
                <tr class="border-t {{ $p->is_low ? 'bg-red-50' : '' }}">
                    <td class="p-2">{{ $p->code }}</td><td>{{ $p->name }}</td>
                    <td class="text-right font-semibold">{{ $byWeight ? number_format($p->current_stock, 3).' kg' : $p->current_stock + 0 }}</td>
                    <td class="text-right">{{ $byWeight ? number_format($p->min_stock, 3).' kg' : $p->min_stock + 0 }}</td>
                    <td class="text-right">{{ number_format($p->current_stock * $p->cost_price, 2) }}</td>
                    <td class="p-2 text-right"><a class="text-indigo-600" href="{{ route('inventory.kardex', $p) }}">Kardex</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="mt-4">{{ $products->links() }}</div>
    </div>
</x-app-layout>