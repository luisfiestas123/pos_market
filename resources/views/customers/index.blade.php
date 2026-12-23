<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Clientes</h2></x-slot>
    <div class="mx-auto max-w-5xl p-4">
        @include('partials.flash')
        <div class="mb-4 flex flex-wrap justify-between gap-2">
            <form class="flex w-full flex-wrap gap-2 sm:w-auto"><input type="search" name="q" value="{{ request('q') }}" placeholder="Nombre, documento o celular" aria-label="Buscar" class="min-w-0 flex-1 basis-48 rounded border-gray-300">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="wholesale" value="1" @checked(request()->boolean('wholesale'))> Mayoristas</label><button class="rounded bg-gray-800 px-4 py-2 text-white">Buscar</button></form>
            <a href="{{ route('customers.create') }}" class="rounded bg-indigo-600 px-4 py-2 text-white">Nuevo cliente</a>
        </div>
        <table class="cards w-full rounded bg-white text-sm shadow">
            <thead class="bg-gray-50 text-left"><tr><th class="p-2">Documento</th><th>Nombre</th><th>Teléfono</th><th></th></tr></thead>
            <tbody>
            @forelse ($customers as $c)
                <tr class="border-t">
                    <td class="p-2" data-label="Documento">{{ ['0'=>'S/D','1'=>'DNI','4'=>'CE','6'=>'RUC','7'=>'PAS'][$c->doc_type] ?? '' }} {{ $c->doc_number }}</td>
                    <td class="card-title">{{ $c->name }}@if ($c->is_wholesale) <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900">Mayorista</span>@endif</td><td data-label="Celular">{{ $c->phone ?: '—' }}</td>
                    <td class="card-actions space-x-2 p-2 text-right">
                        <a class="text-indigo-600" href="{{ route('customers.edit', $c) }}">Editar</a>
                        @if (in_array(auth()->user()->role->value, ['admin', 'manager']) && ! ($c->doc_type === '0' && ! $c->doc_number))
                        <form class="inline" method="POST" action="{{ route('customers.destroy', $c) }}" onsubmit="return confirm('¿Eliminar?')">@csrf @method('DELETE')<button class="text-red-600">Eliminar</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="p-4 text-center text-gray-500">{{ request('q') || request('wholesale') ? 'Nada coincide con la búsqueda.' : 'Todavía no hay clientes.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $customers->links() }}</div>
    </div>
</x-app-layout>
