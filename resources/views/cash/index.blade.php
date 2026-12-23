<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Caja</h2></x-slot>
    <div class="mx-auto max-w-3xl space-y-4 p-4">
        @include('partials.flash')

        @if ($current && $current->opened_at->lt(today()))
            <p class="rounded bg-amber-100 px-4 py-3 text-amber-900">Esta caja está abierta desde el {{ $current->opened_at->format('d/m/Y') }}. Cuéntala y ciérrala para empezar el día de hoy por separado.</p>
        @endif

        @if (! $current)
            @if (config('casamarket.auto_open_cash'))
                <p class="rounded bg-blue-50 px-4 py-3 text-blue-900">No necesitas abrirla: la caja se abre sola con el primer cobro del día{{ $carryOver > 0 ? ', con los S/ '.number_format($carryOver, 2).' que dejaste' : '' }}.</p>
            @endif
            <form method="POST" action="{{ route('cash.open') }}" class="space-y-3 rounded bg-white p-6 shadow">
                @csrf
                <h3 class="font-semibold">Abrir caja</h3>
                <label class="block">Monto inicial en efectivo (S/)
                    <input type="number" step="0.01" min="0" name="opening_amount" value="{{ old('opening_amount', $carryOver) }}" class="mt-1 w-full rounded border-gray-300" required>
                </label>
                <button class="rounded bg-indigo-600 px-4 py-2 text-white">Abrir caja</button>
            </form>
        @else
            <div class="rounded bg-white p-6 shadow">
                <h3 class="mb-3 font-semibold">Caja abierta desde {{ $current->opened_at->format('d/m/Y H:i') }}</h3>
                <dl class="grid grid-cols-2 gap-1 text-sm">
                    <dt>Monto inicial</dt><dd class="text-right">S/ {{ number_format($summary['opening'], 2) }}</dd>
                    <dt>Ventas en efectivo</dt><dd class="text-right">S/ {{ number_format($summary['cash_sales'], 2) }}</dd>
                    @foreach ($summary['other_sales'] as $m => $v)
                        <dt class="text-gray-500">Ventas {{ $m }}</dt><dd class="text-right text-gray-500">S/ {{ number_format($v, 2) }}</dd>
                    @endforeach
                    @if ($summary['order_cash'] > 0)
                        <dt>Adelantos y abonos en efectivo</dt><dd class="text-right">S/ {{ number_format($summary['order_cash'], 2) }}</dd>
                    @endif
                    @foreach ($summary['order_other'] as $m => $v)
                        <dt class="text-gray-500">Adelantos y abonos: {{ \App\Models\OrderPayment::METHODS[$m] ?? $m }}</dt><dd class="text-right text-gray-500">S/ {{ number_format($v, 2) }}</dd>
                    @endforeach
                    <dt>Ingresos</dt><dd class="text-right">S/ {{ number_format($summary['income'], 2) }}</dd>
                    <dt>Egresos</dt><dd class="text-right">− S/ {{ number_format($summary['expense'], 2) }}</dd>
                    <dt class="font-semibold">Efectivo esperado</dt><dd class="text-right font-semibold">S/ {{ number_format($summary['expected'], 2) }}</dd>
                    <dt>Ventas emitidas</dt><dd class="text-right">{{ $summary['sales_count'] }}</dd>
                </dl>
                @if ($current->movements->isNotEmpty())
                    <div class="mt-3 border-t pt-2 text-sm">
                        <p class="mb-1 font-semibold">Ingresos y egresos</p>
                        @foreach ($current->movements->sortByDesc('id') as $m)
                            <div class="flex justify-between gap-3 text-gray-600">
                                <span>{{ $m->created_at->format('d/m H:i') }} · {{ $m->concept }}</span>
                                <span class="flex-none">{{ $m->type === 'expense' ? '−' : '+' }} S/ {{ number_format($m->amount, 2) }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
                <a href="{{ route('pos.index') }}" class="mt-4 inline-block rounded bg-green-600 px-4 py-2 text-white">Ir al POS</a>
            </div>

            <form method="POST" action="{{ route('cash.movement') }}" class="grid gap-2 rounded bg-white p-4 shadow sm:grid-cols-5">
                @csrf
                <select name="type" class="rounded border-gray-300"><option value="income">Ingreso</option><option value="expense">Egreso</option></select>
                <input type="number" step="0.01" min="0.01" name="amount" placeholder="Monto" class="rounded border-gray-300" required>
                <input name="concept" placeholder="Concepto" class="rounded border-gray-300 sm:col-span-2" required>
                <button class="rounded bg-gray-800 text-white">Registrar</button>
            </form>

            <form method="POST" action="{{ route('cash.close') }}" class="space-y-3 rounded bg-white p-6 shadow" onsubmit="return confirm('¿Cerrar la caja?')"
                  x-data="{ counted: @js(old('closing_amount', '')), left: @js(old('left_amount', '')), expected: {{ $summary['expected'] }},
                            get diff() { return Math.round(((parseFloat(this.counted) || 0) - this.expected) * 100) / 100; } }">
                @csrf
                <h3 class="font-semibold">Cerrar caja</h3>
                <label class="block">Efectivo contado (S/)<input type="number" inputmode="decimal" step="0.01" min="0" name="closing_amount" x-model="counted" class="mt-1 w-full rounded border-gray-300 text-lg" required></label>
                <p x-show="counted !== ''" x-cloak class="rounded px-3 py-2" :class="diff === 0 ? 'bg-green-100 text-green-900' : 'bg-amber-100 text-amber-900'"
                   x-text="diff === 0 ? 'Cuadra exacto.' : (diff > 0 ? 'Sobran S/ ' : 'Faltan S/ ') + Math.abs(diff).toFixed(2)"></p>
                <label class="block">¿Cuánto dejas en la caja para mañana? (opcional)<input type="number" inputmode="decimal" step="0.01" min="0" name="left_amount" x-model="left" class="mt-1 w-full rounded border-gray-300 text-lg"></label>
                <label class="block">Observaciones<input name="notes" class="mt-1 w-full rounded border-gray-300"></label>
                <button class="rounded bg-red-600 px-4 py-2 text-white">Cerrar caja</button>
            </form>
        @endif

        @if ($history->isNotEmpty())
            <div class="rounded bg-white p-4 shadow">
                <h3 class="mb-2 font-semibold">Últimos cierres</h3>
                <table class="cards w-full text-sm">
                    <thead class="text-left"><tr><th>Cierre</th><th>Cajero</th><th class="text-right">Esperado</th><th class="text-right">Contado</th><th class="text-right">Dif.</th></tr></thead>
                    <tbody>@foreach ($history as $h)
                        <tr class="border-t"><td class="card-title py-1">{{ $h->closed_at->format('d/m H:i') }}</td><td data-label="Cajero">{{ $h->user->name }}</td>
                            <td class="text-right" data-label="Esperado">{{ number_format($h->expected_amount, 2) }}</td><td class="text-right" data-label="Contado">{{ number_format($h->closing_amount, 2) }}</td>
                            <td data-label="Diferencia" class="text-right {{ $h->difference != 0 ? 'font-semibold text-red-600' : '' }}">{{ number_format($h->difference, 2) }}</td></tr>
                    @endforeach</tbody>
                </table>
            </div>
        @endif
    </div>
</x-app-layout>
