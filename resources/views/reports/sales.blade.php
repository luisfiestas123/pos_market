<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Reporte de ventas</h2></x-slot>
    <div class="mx-auto max-w-6xl space-y-4 p-4">
        @include('partials.flash')
        <form class="flex flex-wrap items-end gap-2">
            <label class="text-sm">Desde<input type="date" name="from" value="{{ $from }}" class="block rounded border-gray-300"></label>
            <label class="text-sm">Hasta<input type="date" name="to" value="{{ $to }}" class="block rounded border-gray-300"></label>
            <button class="rounded bg-gray-800 px-3 py-2 text-white">Ver</button>
            <a href="{{ route('assistant.index') }}" class="ml-auto rounded bg-purple-600 px-3 py-2 text-white">🎙️ Preguntar al asistente</a>
            <a href="{{ route('reports.sales.csv', ['from' => $from, 'to' => $to]) }}" class="rounded bg-green-600 px-3 py-2 text-white">Descargar CSV</a>
        </form>

        <div class="grid gap-4 sm:grid-cols-4">
            <div class="rounded bg-white p-4 shadow"><div class="text-sm text-gray-500">Ventas</div><div class="text-2xl font-bold">S/ {{ number_format($totals->total, 2) }}</div></div>
            <div class="rounded bg-white p-4 shadow"><div class="text-sm text-gray-500">Comprobantes</div><div class="text-2xl font-bold">{{ $totals->count }}</div></div>
            <div class="rounded bg-white p-4 shadow"><div class="text-sm text-gray-500">IGV</div><div class="text-2xl font-bold">S/ {{ number_format($totals->igv, 2) }}</div></div>
            <div class="rounded bg-white p-4 shadow"><div class="text-sm text-gray-500">Utilidad bruta (ref.)</div><div class="text-2xl font-bold text-green-700">S/ {{ number_format($profit, 2) }}</div></div>
        </div>

        <div class="rounded bg-white p-4 shadow">
            <h3 class="mb-2 font-semibold">Descuentos otorgados</h3>
            @if ($discounts->count > 0)
                <p class="mb-2 text-sm text-gray-600"><b>{{ $discounts->count }}</b> ventas con descuento por un total de <b class="text-amber-700">S/ {{ number_format($discounts->total, 2) }}</b>.</p>
                <table class="w-full text-sm">
                    <thead class="text-left"><tr><th>Usuario</th><th class="text-right">Ventas con descuento</th><th class="text-right">Importe sin descuento</th><th class="text-right">Descuento total</th></tr></thead>
                    <tbody>@foreach ($discountsByUser as $u)
                        <tr class="border-t"><td class="py-1">{{ $u->name }}</td><td class="text-right">{{ $u->count }}</td><td class="text-right">{{ number_format($u->gross, 2) }}</td><td class="text-right text-amber-700">{{ number_format($u->total, 2) }}</td></tr>
                    @endforeach</tbody>
                </table>
                <a href="{{ route('sales.index', ['from' => $from, 'to' => $to, 'discount' => 1]) }}" class="mt-2 inline-block text-sm text-indigo-600">Ver estas ventas</a>
            @else
                <p class="text-sm text-gray-500">No hubo ventas con descuento en el rango.</p>
            @endif
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <div class="rounded bg-white p-4 shadow">
                <h3 class="mb-2 font-semibold">Por día</h3>
                <table class="w-full text-sm">
                    <thead class="text-left"><tr><th>Fecha</th><th class="text-right">Comp.</th><th class="text-right">IGV</th><th class="text-right">Total</th></tr></thead>
                    <tbody>@forelse ($daily as $d)
                        <tr class="border-t"><td class="py-1">{{ \Illuminate\Support\Carbon::parse($d->issue_date)->format('d/m/Y') }}</td><td class="text-right">{{ $d->count }}</td><td class="text-right">{{ number_format($d->igv, 2) }}</td><td class="text-right">{{ number_format($d->total, 2) }}</td></tr>
                    @empty<tr><td colspan="4" class="py-3 text-center text-gray-500">Sin ventas en el rango.</td></tr>@endforelse</tbody>
                </table>
            </div>
            <div class="space-y-4">
                <div class="rounded bg-white p-4 shadow">
                    <h3 class="mb-2 font-semibold">Por tipo de comprobante</h3>
                    <table class="w-full text-sm"><tbody>@foreach ($byType as $t)
                        <tr class="border-t"><td class="py-1">{{ ucfirst($t->document_type->value) }}</td><td class="text-right">{{ $t->count }}</td><td class="text-right">S/ {{ number_format($t->total, 2) }}</td></tr>
                    @endforeach</tbody></table>
                </div>
                <div class="rounded bg-white p-4 shadow">
                    <h3 class="mb-2 font-semibold">Por medio de pago</h3>
                    <table class="w-full text-sm"><tbody>@foreach ($byPayment as $p)
                      @php($m = $p->method instanceof \BackedEnum ? $p->method->value : $p->method)
<tr class="border-t"><td class="py-1">{{ ['cash'=>'Efectivo','card'=>'Tarjeta','yape'=>'Yape','plin'=>'Plin','transfer'=>'Transferencia','other'=>'Otro'][$m] ?? $m }}</td><td class="text-right">S/ {{ number_format($p->total, 2) }}</td></tr>
                    @endforeach</tbody></table>
                </div>
            </div>
        </div>

        <div class="rounded bg-white p-4 shadow">
            <h3 class="mb-2 font-semibold">Top 10 productos</h3>
            <table class="w-full text-sm">
                <thead class="text-left"><tr><th>Producto</th><th class="text-right">Cant.</th><th class="text-right">Venta</th><th class="text-right">Utilidad</th></tr></thead>
                <tbody>@foreach ($top as $t)
                    <tr class="border-t"><td class="py-1">{{ $t->description }}</td><td class="text-right">{{ $t->qty + 0 }}</td><td class="text-right">{{ number_format($t->total, 2) }}</td><td class="text-right text-green-700">{{ number_format($t->profit, 2) }}</td></tr>
                @endforeach</tbody>
            </table>
            <p class="mt-2 text-xs text-gray-500">Utilidad bruta referencial: venta sin IGV menos costo sin IGV (usa el último costo de compra registrado).</p>
        </div>
    </div>
</x-app-layout>