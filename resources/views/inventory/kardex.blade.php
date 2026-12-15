<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Kardex · {{ $product->name }}</h2></x-slot>
    <div class="mx-auto max-w-5xl p-4">
        @php($labels = ['purchase'=>'Compra','production'=>'Producción','sale'=>'Venta','adjustment_in'=>'Ajuste (+)','adjustment_out'=>'Ajuste (−)','sale_void'=>'Anulación venta','transfer_in'=>'Transf. entrada','transfer_out'=>'Transf. salida'])
        @php($byWeight = $product->allowsDecimalQuantity())
        <table class="w-full rounded bg-white text-sm shadow">
            <thead class="bg-gray-50 text-left"><tr><th class="p-2">Fecha</th><th>Movimiento</th><th class="text-right">Cantidad</th><th class="text-right">Saldo</th><th>Usuario</th><th>Nota</th></tr></thead>
            <tbody>
            @foreach ($movements as $m)
                <tr class="border-t">
                    <td class="p-2">{{ $m->created_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $labels[$m->type] ?? $m->type }}</td>
                    <td class="text-right">{{ $byWeight ? number_format($m->quantity, 3).' kg' : $m->quantity + 0 }}</td>
                    <td class="text-right font-semibold">{{ $byWeight ? number_format($m->stock_after, 3).' kg' : $m->stock_after + 0 }}</td>
                    <td>{{ $m->user?->name }}</td><td>{{ $m->notes }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="mt-4">{{ $movements->links() }}</div>
    </div>
</x-app-layout>