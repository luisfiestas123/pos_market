<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Compras</h2></x-slot>
    <div class="mx-auto max-w-5xl p-4">
        @include('partials.flash')
        <form class="mb-4 flex flex-wrap items-end gap-2">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Proveedor o N° de documento" aria-label="Buscar" class="min-w-0 flex-1 basis-48 rounded border-gray-300">
            <label class="text-sm">Desde<input type="date" name="from" value="{{ request('from') }}" class="block rounded border-gray-300"></label>
            <label class="text-sm">Hasta<input type="date" name="to" value="{{ request('to') }}" class="block rounded border-gray-300"></label>
            <select name="status" aria-label="Estado" class="rounded border-gray-300"><option value="">Todas</option><option value="received" @selected(request('status') === 'received')>Recibidas</option><option value="voided" @selected(request('status') === 'voided')>Anuladas</option></select>
            <button class="rounded bg-gray-800 px-4 py-2 text-white">Buscar</button>
            <a href="{{ route('purchases.create') }}" class="ml-auto rounded bg-indigo-600 px-4 py-2 text-white">Nueva compra</a>
        </form>
        <table class="cards w-full rounded bg-white text-sm shadow">
            <thead class="bg-gray-50 text-left"><tr><th class="p-2">Fecha</th><th>Proveedor</th><th>Documento</th><th class="text-right">Total</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @forelse ($purchases as $p)
                <tr class="border-t">
                    <td class="p-2" data-label="Fecha">{{ $p->purchase_date->format('d/m/Y') }}</td>
                    <td class="card-title">{{ $p->supplier?->name ?? '—' }}</td>
                    <td data-label="Documento">{{ $p->document_type }} {{ $p->document_number }}</td>
                    <td class="text-right" data-label="Total">S/ {{ number_format($p->total, 2) }}</td>
                    <td data-label="Estado">{{ $p->status === 'voided' ? 'Anulada' : 'Recibida' }}</td>
                    <td class="card-actions p-2 text-right"><a class="text-indigo-600" href="{{ route('purchases.show', $p) }}">Ver</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="p-4 text-center text-gray-500">{{ request()->hasAny(['q', 'from', 'to', 'status']) ? 'No hay compras con este filtro.' : 'Todavía no hay compras.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $purchases->links() }}</div>
    </div>
</x-app-layout>
