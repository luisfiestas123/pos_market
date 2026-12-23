<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Ventas</h2></x-slot>
    <div class="mx-auto max-w-7xl p-4">
        @include('partials.flash')
        <form class="mb-4 flex flex-wrap items-end gap-2">
            <label class="text-sm">Desde<input type="date" name="from" value="{{ request('from') }}" class="block rounded border-gray-300"></label>
            <label class="text-sm">Hasta<input type="date" name="to" value="{{ request('to') }}" class="block rounded border-gray-300"></label>
            <select name="type" class="rounded border-gray-300">
                <option value="">Todos los tipos</option>
                @foreach (['ticket'=>'Ticket','boleta'=>'Boleta','factura'=>'Factura'] as $k=>$v)<option value="{{ $k }}" @selected(request('type')===$k)>{{ $v }}</option>@endforeach
            </select>
            <select name="sunat" class="rounded border-gray-300">
                <option value="">SUNAT: todos</option>
                @foreach (['pending'=>'Pendiente','accepted'=>'Aceptado','rejected'=>'Rechazado','error'=>'Error'] as $k=>$v)<option value="{{ $k }}" @selected(request('sunat')===$k)>{{ $v }}</option>@endforeach
            </select>
            <label class="flex items-center gap-1 pb-2 text-sm"><input type="checkbox" name="discount" value="1" @checked(request()->boolean('discount'))> Solo con descuento</label>
            <button class="rounded bg-gray-800 px-3 py-2 text-white">Filtrar</button>
            <a href="{{ route('pos.index') }}" class="ml-auto rounded bg-green-600 px-4 py-2 text-white">Ir al POS</a>
        </form>
        <div class="overflow-x-auto rounded bg-white shadow">
            <table class="cards w-full text-sm">
                <thead class="bg-gray-50 text-left"><tr><th class="p-2">Comprobante</th><th>Fecha</th><th>Cliente</th><th class="text-right">Total</th><th>SUNAT</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                @foreach ($sales as $s)
                    @php($badge = ['accepted'=>'bg-green-100 text-green-800','pending'=>'bg-yellow-100 text-yellow-800','rejected'=>'bg-red-100 text-red-800','error'=>'bg-orange-100 text-orange-800','not_applicable'=>'bg-gray-100 text-gray-600'][$s->sunat_status->value])
                    <tr class="border-t {{ $s->status === 'voided' ? 'text-gray-400 line-through' : '' }}">
                        <td class="card-title p-2"><a class="text-indigo-600" href="{{ route('sales.show', $s) }}">{{ strtoupper(substr($s->document_type->value, 0, 3)) }} {{ $s->full_number }}</a></td>
                        <td data-label="Fecha">{{ $s->issue_date->format('d/m/Y') }} {{ substr($s->issue_time, 0, 5) }}</td>
                        <td data-label="Cliente">{{ $s->customer?->name ?: '—' }}</td>
                        <td class="text-right" data-label="Total">S/ {{ number_format($s->total, 2) }}
                            @if ($s->discount_amount > 0)<div class="text-xs text-amber-700 no-underline" title="{{ $s->discount_reason }}">Desc. S/ {{ number_format($s->discount_amount, 2) }}</div>@endif
                        </td>
                        <td data-label="SUNAT"><span class="rounded px-2 py-0.5 text-xs {{ $badge }}">{{ ['accepted'=>'Aceptado','pending'=>'Pendiente','rejected'=>'Rechazado','error'=>'Error','not_applicable'=>'—'][$s->sunat_status->value] }}</span></td>
                        <td data-label="Estado">{{ $s->status === 'voided' ? 'Anulada' : 'Emitida' }}</td>
                        <td class="card-actions p-2 text-right"><a class="text-indigo-600" target="_blank" href="{{ route('sales.pdf', $s) }}">PDF</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $sales->links() }}</div>
    </div>
</x-app-layout>