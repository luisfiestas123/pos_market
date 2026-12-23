<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Proveedores</h2></x-slot>
    <div class="mx-auto max-w-5xl p-4">
        @include('partials.flash')
        <div class="mb-4 flex flex-wrap justify-between gap-2">
            <form class="flex w-full gap-2 sm:w-auto"><input type="search" name="q" value="{{ request('q') }}" placeholder="Nombre o RUC" aria-label="Buscar" class="min-w-0 flex-1 rounded border-gray-300"><button class="rounded bg-gray-800 px-4 py-2 text-white">Buscar</button></form>
            <a href="{{ route('suppliers.create') }}" class="rounded bg-indigo-600 px-4 py-2 text-white">Nuevo proveedor</a>
        </div>
        <table class="cards w-full rounded bg-white text-sm shadow">
            <thead class="bg-gray-50 text-left"><tr><th class="p-2">RUC</th><th>Nombre</th><th>Contacto</th><th>Teléfono</th><th></th></tr></thead>
            <tbody>
            @forelse ($suppliers as $s)
                <tr class="border-t"><td class="p-2" data-label="RUC">{{ $s->ruc ?: '—' }}</td><td class="card-title">{{ $s->name }}</td><td data-label="Contacto">{{ $s->contact ?: '—' }}</td><td data-label="Teléfono">{{ $s->phone ?: '—' }}</td>
                    <td class="card-actions space-x-2 p-2 text-right">
                        <a class="text-indigo-600" href="{{ route('suppliers.edit', $s) }}">Editar</a>
                        <form class="inline" method="POST" action="{{ route('suppliers.destroy', $s) }}" onsubmit="return confirm('¿Eliminar?')">@csrf @method('DELETE')<button class="text-red-600">Eliminar</button></form>
                    </td></tr>
            @empty
                <tr><td colspan="5" class="p-4 text-center text-gray-500">{{ request('q') ? 'Nada coincide con la búsqueda.' : 'Todavía no hay proveedores.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div class="mt-4">{{ $suppliers->links() }}</div>
    </div>
</x-app-layout>
