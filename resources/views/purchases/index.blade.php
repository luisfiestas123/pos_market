<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Compras</h2></x-slot>
    <div class="mx-auto max-w-5xl p-4">
        @include('partials.flash')
        <div class="mb-4 text-right"><a href="{{ route('purchases.create') }}" class="rounded bg-indigo-600 px-4 py-2 text-white">Nueva compra</a></div>
        <table class="w-full rounded bg-white text-sm shadow">
            <thead class="bg-gray-50 text-left"><tr><th class="p-2">Fecha</th><th>Proveedor</th><th>Documento</th><th class="text-right">Total</th><th>Estado</th><th></th></tr></thead>
            <tbody>
            @foreach ($purchases as $p)
                <tr class="border-t">
                    <td class="p-2">{{ $p->purchase_date->format('d/m/Y') }}</td>
                    <td>{{ $p->supplier?->name ?? '—' }}</td>
                    <td>{{ $p->document_type }} {{ $p->document_number }}</td>
                    <td class="text-right">S/ {{ number_format($p->total, 2) }}</td>
                    <td>{{ $p->status === 'voided' ? 'Anulada' : 'Recibida' }}</td>
                    <td class="p-2 text-right"><a class="text-indigo-600" href="{{ route('purchases.show', $p) }}">Ver</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="mt-4">{{ $purchases->links() }}</div>
    </div>
</x-app-layout>
