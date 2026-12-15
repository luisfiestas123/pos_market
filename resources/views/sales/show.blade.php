<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">{{ $sale->document_type->label() }} {{ $sale->full_number }}</h2></x-slot>
    <div class="mx-auto max-w-4xl space-y-4 p-4">
        @include('partials.flash')
        <div class="rounded bg-white p-6 shadow">
            <div class="mb-3 flex flex-wrap gap-3">
                <a target="_blank" href="{{ route('sales.pdf', $sale) }}" class="rounded bg-indigo-600 px-3 py-1 text-white">PDF</a>
                <a target="_blank" href="{{ route('sales.pdf', [$sale, 'format' => 'ticket']) }}" class="rounded bg-gray-700 px-3 py-1 text-white">Ticket</a>
                <form method="POST" action="{{ route('sales.print', $sale) }}">@csrf<button class="rounded bg-green-600 px-3 py-1 text-white">Imprimir en ticketera</button></form>
                @if (in_array(auth()->user()->role->value, ['admin', 'manager']))
                    @if (in_array($sale->sunat_status->value, ['pending', 'error']))
                        <form method="POST" action="{{ route('sales.resend', $sale) }}">@csrf<button class="rounded bg-yellow-500 px-3 py-1 text-white">Reenviar a SUNAT</button></form>                    @endif
                @endif
            </div>
            @if ($sale->order_id)
                <p class="my-2 rounded bg-blue-50 px-3 py-2 text-sm text-blue-900">Entrega del pedido @if ($sale->order)<a class="font-semibold underline" href="{{ route('orders.show', $sale->order_id) }}">{{ $sale->order->number }}</a>@endif. Los pagos están en el pedido.</p>
            @endif
            <p><b>Cliente:</b> {{ $sale->customer?->name }} {{ $sale->customer?->doc_number }}</p>
            @if ($sale->discount_amount > 0)
                <p class="my-2 rounded bg-amber-50 px-3 py-2 text-sm text-amber-900">
                    <b>Venta con descuento</b> aplicado por {{ $sale->user->name }}@if ($sale->discount_reason) · Motivo: {{ $sale->discount_reason }}@endif
                </p>
            @endif
            <p><b>Fecha:</b> {{ $sale->issue_date->format('d/m/Y') }} {{ $sale->issue_time }} · <b>Cajero:</b> {{ $sale->user->name }}</p>
            <table class="my-4 w-full text-sm">
                <thead class="text-left"><tr><th>Descripción</th><th class="text-right">Cant.</th><th class="text-right">P. unit.</th><th class="text-right">Total</th></tr></thead>
                <tbody>@foreach ($sale->items as $i)
                    <tr class="border-t"><td class="py-1">{{ $i->description }}@if ($i->price_type === 'wholesale')<div class="text-xs text-amber-800">Precio por mayor</div>@elseif ($i->price_type === 'special')<div class="text-xs text-amber-800">Precio especial puesto por {{ $sale->user->name }} (correspondía S/ {{ number_format($i->list_price, 2) }})</div>@endif</td><td class="text-right">{{ $i->quantity + 0 }}</td><td class="text-right">{{ number_format($i->unit_price, 2) }}</td><td class="text-right">{{ number_format($sale->discount_amount > 0 ? round($i->quantity * $i->unit_price, 2) : $i->total, 2) }}</td></tr>
                @endforeach</tbody>
            </table>
            <div class="text-right text-sm">
                @if ($sale->discount_amount > 0)
                    <p>Subtotal: S/ {{ number_format($sale->subtotal_before_discount, 2) }}</p>
                    <p class="font-medium text-red-700">Descuento{{ $sale->discount_type === 'percent' ? ' ('.($sale->discount_value + 0).'%)' : '' }}: - S/ {{ number_format($sale->discount_amount, 2) }}</p>
                @endif
                @if ($sale->taxable_amount > 0)<p>Op. gravadas: S/ {{ number_format($sale->taxable_amount, 2) }}</p>@endif
                @if ($sale->exonerated_amount > 0)<p>Op. exoneradas: S/ {{ number_format($sale->exonerated_amount, 2) }}</p>@endif
                @if ($sale->unaffected_amount > 0)<p>Op. inafectas: S/ {{ number_format($sale->unaffected_amount, 2) }}</p>@endif
                <p>IGV: S/ {{ number_format($sale->igv_amount, 2) }}</p>
                <p class="text-lg font-semibold">Total: S/ {{ number_format($sale->total, 2) }}</p>
                <p class="text-gray-500">Pagos: @foreach ($sale->paymentLinesForReceipt() as $line){{ ['cash'=>'efectivo','card'=>'tarjeta','yape'=>'Yape','plin'=>'Plin','transfer'=>'transferencia','other'=>'otro'][$line['method']] }} {{ number_format($line['amount'], 2) }}@unless($loop->last), @endunless @endforeach
                    @if ($sale->change_amount > 0) · <b>Vuelto: S/ {{ number_format($sale->change_amount, 2) }}</b>@endif</p>
            </div>
        </div>

        @if ($sale->document_type->requiresSunat())
        <div class="rounded bg-white p-6 shadow">
            <h3 class="mb-2 font-semibold">SUNAT</h3>
            <p><b>Estado:</b> {{ $sale->sunat_status->value }} @if($sale->sunat_code)(código {{ $sale->sunat_code }})@endif</p>
            <p class="text-sm text-gray-600">{{ $sale->sunat_message }}</p>
            @if ($sale->hash)<p class="mt-1 break-all text-xs text-gray-500">Hash: {{ $sale->hash }}</p>@endif
            <p class="text-xs text-gray-500">Intentos de envío: {{ $sale->send_attempts }}</p>
        </div>
        @endif

        @if ($sale->voidRequests->isNotEmpty())
        <div class="rounded bg-white p-6 shadow">
            <h3 class="mb-2 font-semibold">Anulación ante SUNAT</h3>
            @foreach ($sale->voidRequests as $r)
                <div class="border-t py-2 text-sm first:border-0">
                    <b>{{ $r->identifier }}</b> ·
                    {{ ['pending'=>'En cola','sent'=>'Enviada, esperando respuesta de SUNAT','accepted'=>'Aceptada','rejected'=>'Rechazada','error'=>'Error (se reintentará)'][$r->status] }}
                    @if ($r->message)<div class="text-gray-600">{{ $r->code }} {{ $r->message }}</div>@endif
                    <div class="text-xs text-gray-500">Motivo: {{ $r->reason }}</div>
                </div>
            @endforeach
        </div>
        @endif

        @include('credit-notes.panel')

        @if ($sale->status === 'completed' && $sale->sunat_status->value === 'error' && auth()->user()->isAdmin())
        <div class="mb-4 rounded bg-yellow-50 p-4 text-sm shadow">
            <h3 class="mb-1 font-semibold">¿Ya lo verificaste en SUNAT?</h3>
            <p class="mb-3">Primero usa «Reenviar». Si el error continúa, busca el comprobante en la consulta de validez de SUNAT y registra lo que aparece.</p>
            <form method="POST" action="{{ route('sales.confirm-sunat', $sale) }}" class="flex flex-wrap gap-2" onsubmit="return confirm('¿Confirmas que lo verificaste en SUNAT? Esto cambia el estado del comprobante.')">
                @csrf
                <button name="result" value="accepted" class="rounded bg-green-700 px-4 py-2 text-white">Figura aceptado</button>
                <button name="result" value="not_found" class="rounded bg-gray-700 px-4 py-2 text-white">No existe en SUNAT</button>
            </form>
        </div>
        @endif

        @if ($sale->status === 'completed' && in_array(auth()->user()->role->value, ['admin', 'manager']))
        <form method="POST" action="{{ route('sales.void', $sale) }}" class="flex gap-2 rounded bg-white p-4 shadow" onsubmit="return confirm('¿Anular esta venta?')">
            @csrf
            <input name="reason" placeholder="Motivo de anulación" class="flex-1 rounded border-gray-300" required>
            <button class="rounded bg-red-600 px-4 text-white">Anular venta</button>
        </form>
        @elseif ($sale->status === 'voided')
            <p class="font-semibold text-red-600">ANULADA: {{ $sale->void_reason }}</p>
        @endif
    </div>
</x-app-layout>