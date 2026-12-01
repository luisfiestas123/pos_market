<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Ajuste de stock</h2></x-slot>
    <div class="mx-auto max-w-xl p-4">
        @include('partials.flash')
        <form method="POST" action="{{ route('inventory.adjust') }}" class="space-y-4 rounded bg-white p-6 shadow">
            @csrf
            <label class="block">Producto
                <select name="product_id" class="mt-1 w-full rounded border-gray-300" required>
                    <option value="">Seleccione…</option>
                    @foreach ($products as $p)<option value="{{ $p->id }}" @selected(old('product_id') == $p->id)>{{ $p->code }} · {{ $p->name }}</option>@endforeach
                </select>
            </label>
            <label class="block">Tipo
                <select name="type" class="mt-1 w-full rounded border-gray-300">
                    <option value="adjustment_in">Entrada (+)</option><option value="adjustment_out">Salida (−) merma / pérdida</option>
                </select>
            </label>
            <label class="block">Cantidad<input type="number" step="0.001" min="0.001" name="quantity" value="{{ old('quantity') }}" class="mt-1 w-full rounded border-gray-300" required></label>
            <label class="block">Motivo<input name="notes" value="{{ old('notes') }}" class="mt-1 w-full rounded border-gray-300" required></label>
            <button class="rounded bg-indigo-600 px-4 py-2 text-white">Registrar ajuste</button>
        </form>
    </div>
</x-app-layout>
