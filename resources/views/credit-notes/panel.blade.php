{{-- Notas de crédito de la venta. Requiere $sale. --}}
@php
    $canManage = in_array(auth()->user()->role->value, ['admin', 'manager'], true);
    $notes = $sale->creditNotes;
    $blocked = $notes->contains(fn ($n) => $n->status !== 'rejected')
        || $sale->voidRequests->contains(fn ($r) => $r->status !== 'rejected');
    $labels = ['pending' => 'Pendiente', 'accepted' => 'Aceptada', 'rejected' => 'Rechazada', 'error' => 'Error de envío'];
@endphp

@if ($canManage && $notes->isNotEmpty())
<div class="rounded bg-white p-6 shadow">
    <h3 class="mb-2 font-semibold">Nota de crédito</h3>
    @foreach ($notes as $n)
        <div class="border-t py-2 text-sm first:border-t-0">
            <p><b>{{ $n->full_number }}</b> · {{ $labels[$n->status] ?? $n->status }} · {{ $n->issue_date->format('d/m/Y') }}
                <a class="ml-2 text-indigo-600" target="_blank" href="{{ route('credit-notes.pdf', $n) }}">PDF</a></p>
            <p class="text-gray-600">{{ \App\Models\CreditNote::REASONS[$n->reason_code] ?? '' }}: {{ $n->reason }}</p>
            @if ($n->message)<p class="text-gray-600">{{ $n->code }} {{ $n->message }}</p>@endif
            @if ($n->isOpen())
                <form method="POST" action="{{ route('credit-notes.resend', $n) }}" class="mt-2">@csrf<button class="rounded bg-yellow-500 px-3 py-1 text-white">Reenviar nota</button></form>
            @endif
            @if ($n->status === 'error' && auth()->user()->isAdmin())
                <form method="POST" action="{{ route('credit-notes.confirm', $n) }}" class="mt-2 flex flex-wrap items-center gap-2" onsubmit="return confirm('¿Confirmas que lo verificaste en SUNAT?')">
                    @csrf
                    <span>Si ya la buscaste en SUNAT:</span>
                    <button name="result" value="accepted" class="rounded bg-green-700 px-3 py-1 text-white">Figura aceptada</button>
                    <button name="result" value="not_found" class="rounded bg-gray-700 px-3 py-1 text-white">No existe</button>
                </form>
            @endif
        </div>
    @endforeach
</div>
@endif

@if ($canManage && ! $blocked && $sale->status === 'completed' && $sale->sunat_status->value === 'accepted')
<form method="POST" action="{{ route('credit-notes.store', $sale) }}" class="space-y-2 rounded bg-white p-4 shadow" onsubmit="return confirm('Se emitirá una nota de crédito por el total de la venta. ¿Continuar?')">
    @csrf
    <h3 class="font-semibold">Emitir nota de crédito por el total</h3>
    <p class="text-sm text-gray-600">Úsala si ya entregaste el comprobante o venció el plazo de baja. Si devuelves efectivo y la caja de esa venta ya cerró, registra el egreso en Caja.</p>
    <div class="flex flex-wrap gap-2">
        <select name="reason_code" class="rounded border-gray-300" required>
            @foreach (\App\Models\CreditNote::REASONS as $code => $label)
                @continue($code === '02' && $sale->document_type->value !== 'factura')
                <option value="{{ $code }}">{{ $label }}</option>
            @endforeach
        </select>
        <input name="reason" maxlength="200" placeholder="Detalle del motivo" class="flex-1 rounded border-gray-300" required>
        <button class="rounded bg-indigo-600 px-4 py-2 text-white">Emitir nota</button>
    </div>
</form>
@endif
