<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Series y correlativos</h2></x-slot>
    <div class="mx-auto max-w-3xl space-y-4 p-4">
        @include('partials.flash')
        <table class="cards w-full rounded bg-white text-sm shadow">
            <thead class="bg-gray-50 text-left"><tr><th class="p-2">Tipo</th><th>Serie</th><th class="text-right">Último N°</th><th>Estado</th><th></th></tr></thead>
            <tbody>@foreach ($series as $s)
                <tr class="border-t">
                    <td class="card-title p-2">{{ $s->document_type->label() }}</td><td data-label="Serie">{{ $s->series }}</td>
                    <td class="text-right" data-label="Último N°">{{ $s->correlative }}</td>
                    <td data-label="Estado">{!! $s->is_active ? '<span class="text-green-700">Activa</span>' : '<span class="text-gray-400">Inactiva</span>' !!}</td>
                    <td class="card-actions p-2 text-right">@unless ($s->is_active)
                        <form method="POST" action="{{ route('series.activate', $s) }}">@csrf<button class="text-indigo-600">Activar</button></form>
                    @endunless</td>
                </tr>
            @endforeach</tbody>
        </table>

        <form method="POST" action="{{ route('series.store') }}" class="grid gap-3 rounded bg-white p-4 shadow sm:grid-cols-4">
            @csrf
            <select name="document_type" class="rounded border-gray-300">
                <option value="boleta">Boleta (B…)</option><option value="factura">Factura (F…)</option><option value="ticket">Ticket (T…)</option><option value="nota_credito">Nota de crédito (F… o B…)</option>
            </select>
            <input name="series" placeholder="Ej: B002" maxlength="4" class="rounded border-gray-300 uppercase" required>
            <input type="number" min="0" name="correlative" placeholder="Último N° usado" class="rounded border-gray-300">
            <button class="rounded bg-indigo-600 text-white">Crear y activar</button>
            <p class="text-xs text-gray-500 sm:col-span-4">Solo una serie activa por tipo; las notas de crédito llevan dos: una que empieza con F para facturas (ej. FC01) y otra con B para boletas (ej. BC01). Si ya emitías con otro sistema, indica el último número usado para continuar la numeración.</p>
        </form>
    </div>
</x-app-layout>
