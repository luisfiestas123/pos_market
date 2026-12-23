<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Kardex · {{ $product->name }}</h2></x-slot>
    <div class="mx-auto max-w-5xl p-4">
        @php($labels = ['purchase'=>'Compra','production'=>'Producción','sale'=>'Venta','adjustment_in'=>'Ajuste (+)','adjustment_out'=>'Ajuste (−)','sale_void'=>'Anulación venta','transfer_in'=>'Transf. entrada','transfer_out'=>'Transf. salida'])
        @php($byWeight = $product->allowsDecimalQuantity())
        <form class="mb-4 flex flex-wrap items-end gap-2">
            <select name="type" aria-label="Movimiento" class="min-w-0 flex-1 rounded border-gray-300 sm:flex-none"><option value="">Todos los movimientos</option>@foreach ($labels as $k => $v)<option value="{{ $k }}" @selected(request('type') === $k)>{{ $v }}</option>@endforeach</select>
            <label class="text-sm">Desde<input type="date" name="from" value="{{ request('from') }}" class="block rounded border-gray-300"></label>
            <label class="text-sm">Hasta<input type="date" name="to" value="{{ request('to') }}" class="block rounded border-gray-300"></label>
            <button class="rounded bg-gray-800 px-4 py-2 text-white">Filtrar</button>
            <a href="{{ route('inventory.index') }}" class="ml-auto text-sm text-indigo-600 underline">Volver al stock</a>
        </form>
        <table class="cards w-full rounded bg-white text-sm shadow">
            <thead class="bg-gray-50 text-left"><tr><th class="p-2">Fecha</th><th>Movimiento</th><th class="text-right">Cantidad</th><th class="text-right">Saldo</th><th>Usuario</th><th>Nota</th></tr></thead>
            <tbody>
            @forelse ($movements as $m)
                <tr class="border-t">
                    <td class="p-2" data-label="Fecha">{{ $m->created_at->format('d/m/Y H:i') }}</td>
                    <td data-label="Movimiento">{{ $labels[$m->type] ?? $m->type }}</td>
                    <td class="text-right" data-label="Cantidad">{{ $byWeight ? number_format($m->quantity, 3).' kg' : $m->quantity + 0 }}</td>
                    <td class="text-right font-semibold" data-label="Saldo">{{ $byWeight ? number_format($m->stock_after, 3).' kg' : $m->stock_after + 0 }}</td>
                    <td data-label="Usuario">{{ $m->user?->name ?: '—' }}</td><td data-label="Nota">{{ $m->notes ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="p-4 text-center text-gray-500">No hay movimientos con este filtro.</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $movements->links() }}</div>
    </div>
</x-app-layout>