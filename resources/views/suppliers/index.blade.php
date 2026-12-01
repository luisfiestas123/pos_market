<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Proveedores</h2></x-slot>
    <div class="mx-auto max-w-5xl p-4">
        @include('partials.flash')
        <div class="mb-4 flex justify-between">
            <form class="flex gap-2"><input name="q" value="{{ request('q') }}" placeholder="Nombre o RUC" class="rounded border-gray-300"><button class="rounded bg-gray-800 px-3 text-white">Buscar</button></form>
            <a href="{{ route('suppliers.create') }}" class="rounded bg-indigo-600 px-4 py-2 text-white">Nuevo proveedor</a>
        </div>
        <table class="w-full rounded bg-white text-sm shadow">
            <thead class="bg-gray-50 text-left"><tr><th class="p-2">RUC</th><th>Nombre</th><th>Contacto</th><th>Teléfono</th><th></th></tr></thead>
            <tbody>
            @foreach ($suppliers as $s)
                <tr class="border-t"><td class="p-2">{{ $s->ruc }}</td><td>{{ $s->name }}</td><td>{{ $s->contact }}</td><td>{{ $s->phone }}</td>
                    <td class="space-x-2 p-2 text-right">
                        <a class="text-indigo-600" href="{{ route('suppliers.edit', $s) }}">Editar</a>
                        <form class="inline" method="POST" action="{{ route('suppliers.destroy', $s) }}" onsubmit="return confirm('¿Eliminar?')">@csrf @method('DELETE')<button class="text-red-600">Eliminar</button></form>
                    </td></tr>
            @endforeach
            </tbody>
        </table>
        <div class="mt-4">{{ $suppliers->links() }}</div>
    </div>
</x-app-layout>
