<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Compra #{{ $purchase->id }}</h2></x-slot>
    <div class="mx-auto max-w-4xl p-4">
        @include('partials.flash')
        <div class="rounded bg-white p-6 shadow">
            <p><b>Proveedor:</b> {{ $purchase->supplier?->name ?? '—' }}</p>
            <p><b>Documento:</b> {{ $purchase->document_type }} {{ $purchase->document_number }}</p>
            <p><b>Fecha:</b> {{ $purchase->purchase_date->format('d/m/Y') }} · <b>Registró:</b> {{ $purchase->user->name }}</p>
            <table class="my-4 w-full text-sm">
                <thead class="text-left"><tr><th>Producto</th><th class="text-right">Cant.</th><th class="text-right">Costo</th><th class="text-right">Total</th></tr></thead>
                <tbody>@foreach ($purchase->items as $i)
                    <tr class="border-t"><td class="py-1">{{ $i->product->name }}</td><td class="text-right">{{ $i->quantity + 0 }}</td><td class="text-right">{{ number_format($i->unit_cost, 2) }}</td><td class="text-right">{{ number_format($i->total, 2) }}</td></tr>
                @endforeach</tbody>
            </table>
            <p class="text-right">Subtotal: S/ {{ number_format($purchase->subtotal, 2) }} · IGV: S/ {{ number_format($purchase->igv_amount, 2) }}</p>
            <p class="text-right text-lg font-semibold">Total: S/ {{ number_format($purchase->total, 2) }}</p>
            @if ($purchase->status === 'received')
                <form method="POST" action="{{ route('purchases.void', $purchase) }}" onsubmit="return confirm('¿Anular y revertir stock?')" class="mt-4">
                    @csrf <button class="text-red-600">Anular compra</button>
                </form>
            @else
                <p class="mt-4 font-semibold text-red-600">ANULADA</p>
            @endif
        </div>
    </div>
</x-app-layout>
