<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Productos</h2></x-slot>
    <div class="mx-auto max-w-7xl p-4">
        @include('partials.flash')
        @include('partials.print-labels')
        @if ($withoutBarcode > 0)
            <form method="POST" action="{{ route('products.barcodes.missing') }}" class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded bg-amber-50 px-4 py-3 text-sm text-amber-900">
                @csrf
                <span>{{ $withoutBarcode }} {{ $withoutBarcode === 1 ? 'producto no tiene' : 'productos no tienen' }} código de barras: el lector no los encontrará.</span>
                <button class="rounded border border-amber-700 bg-white px-3 py-2 font-medium">Generar los que faltan</button>
            </form>
        @endif
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <form class="flex w-full flex-wrap gap-2 sm:w-auto">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Nombre, código o barras" aria-label="Buscar" class="min-w-0 flex-1 basis-48 rounded border-gray-300">
                <select name="category" aria-label="Categoría" class="min-w-0 flex-1 rounded border-gray-300 sm:flex-none">
                    <option value="">Todas</option>
                    @foreach ($categories as $c)<option value="{{ $c->id }}" @selected(request('category') == $c->id)>{{ $c->name }}</option>@endforeach
                </select>
                <select name="state" aria-label="Estado" class="min-w-0 flex-1 rounded border-gray-300 sm:flex-none">
                    @foreach (["" => "Todos", "low" => "Poco stock", "inactive" => "Inactivos"] as $k => $v)<option value="{{ $k }}" @selected(request('state') === $k)>{{ $v }}</option>@endforeach
                </select>
                <button class="rounded bg-gray-800 px-4 py-2 text-white">Buscar</button>
            </form>
            <div class="flex flex-wrap gap-2">
                @if (config('casamarket.parts_catalog'))
                    <a href="{{ route('products.model.create') }}" class="rounded bg-green-600 px-4 py-2 text-white">Nuevo producto</a>
                    <a href="{{ route('products.create') }}" class="rounded border border-gray-300 bg-white px-4 py-2">Formulario completo</a>
                    <a href="{{ route('products.import') }}" class="rounded border border-gray-300 bg-white px-4 py-2">Subir desde Excel</a>
                @else
                    <a href="{{ route('products.create') }}" class="rounded bg-indigo-600 px-4 py-2 text-white">Nuevo producto</a>
                @endif
            </div>
        </div>
        <div class="overflow-x-auto rounded bg-white shadow">
            <table class="cards w-full text-sm">
                <thead class="bg-gray-50 text-left"><tr>
                    <th class="p-2">Código</th><th>Producto</th><th>Categoría</th>
                    <th class="text-right">Costo</th><th class="text-right">Precio</th><th class="text-right">Stock</th><th></th>
                </tr></thead>
                <tbody>
                @forelse ($products as $p)
                    @php($stock = (float) ($p->stocks->first()->quantity ?? 0))
                    <tr class="border-t">
                        <td class="p-2" data-label="Código">{{ $p->code }}@if ($p->barcode && $p->barcode !== $p->code)<span class="block text-xs text-gray-500">{{ $p->barcode }}</span>@endif</td>
                        <td class="card-title">
                            <div class="flex items-center gap-3 py-1">
                                @if ($p->image_url)
                                    <img src="{{ $p->image_url }}" alt="" loading="lazy" class="h-10 w-10 flex-none rounded border bg-white object-contain">
                                @else
                                    <div class="flex h-10 w-10 flex-none items-center justify-center rounded bg-gray-100 text-sm font-semibold text-gray-400">{{ mb_strtoupper(mb_substr($p->name, 0, 1)) }}</div>
                                @endif
                                <span>{{ $p->name }} @unless($p->is_active)<span class="text-xs text-red-500">(inactivo)</span>@endunless
                                    @if ($p->fitments->isNotEmpty())<span class="block text-xs text-gray-500">{{ $p->fitmentLabel() }}</span>@endif</span>
                            </div>
                        </td>
                        <td data-label="Categoría">{{ $p->category?->name ?: '—' }}</td>
                        <td class="text-right" data-label="Costo">{{ number_format($p->cost_price, 2) }}</td>
                        <td class="text-right" data-label="Precio">{{ number_format($p->sale_price, 2) }}@if ($p->hasWholesalePrice())<div class="text-xs text-gray-500">Mayor: {{ number_format($p->wholesale_price, 2) }}</div>@endif</td>
                        <td data-label="Stock" class="text-right {{ $p->track_stock && $stock <= $p->min_stock ? 'font-bold text-red-600' : '' }}">{{ $p->track_stock ? $stock + 0 : '—' }}</td>
                        <td class="card-actions space-x-2 p-2 text-right">
                            <a class="text-indigo-600" href="{{ route('products.edit', $p) }}">Editar</a>
                            <form class="inline" method="POST" action="{{ route('products.destroy', $p) }}" onsubmit="return confirm('¿Eliminar producto?')">
                                @csrf @method('DELETE') <button class="text-red-600">Eliminar</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-4 text-center text-gray-500">{{ request()->hasAny(['q', 'category', 'state']) ? 'Nada coincide con la búsqueda.' : 'Sin productos.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $products->links() }}</div>
    </div>
</x-app-layout>
