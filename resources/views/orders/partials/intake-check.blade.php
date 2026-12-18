{{-- Antes de entregar: la moto o las piezas del cliente deben salir revisadas --}}
@if ($inside = $order->intakes->first(fn ($i) => $i->isInside()))
    <div class="mb-3 space-y-2 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
        <p><b>Falta la revisión de salida</b> de lo que dejó el cliente ({{ $inside->title }}).</p>
        <a href="{{ route('intakes.show', $inside) }}" class="block rounded-lg bg-ink px-4 py-3 text-center font-semibold text-white">Revisar ahora</a>
        @if ($canManage)<label class="flex items-center gap-2"><input type="checkbox" name="skip_intake" value="1" class="h-5 w-5 rounded border-gray-400">Entregar sin revisar (por ejemplo, la moto se queda)</label>@endif
    </div>
@endif
