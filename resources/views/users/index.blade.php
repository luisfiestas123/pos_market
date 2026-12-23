<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Usuarios</h2></x-slot>
    <div class="mx-auto max-w-4xl p-4">
        @include('partials.flash')
        <form class="mb-4 flex flex-wrap gap-2">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Nombre o correo" aria-label="Buscar" class="min-w-0 flex-1 basis-48 rounded border-gray-300">
            <select name="role" aria-label="Rol" class="rounded border-gray-300"><option value="">Todos los roles</option>@foreach (['admin' => 'Administrador', 'manager' => 'Encargado', 'cashier' => 'Cajero'] as $k => $v)<option value="{{ $k }}" @selected(request('role') === $k)>{{ $v }}</option>@endforeach</select>
            <select name="state" aria-label="Estado" class="rounded border-gray-300"><option value="">Activos e inactivos</option><option value="active" @selected(request('state') === 'active')>Solo activos</option><option value="inactive" @selected(request('state') === 'inactive')>Solo inactivos</option></select>
            <button class="rounded bg-gray-800 px-4 py-2 text-white">Buscar</button>
            <a href="{{ route('users.create') }}" class="ml-auto rounded bg-indigo-600 px-4 py-2 text-white">Nuevo usuario</a>
        </form>
        <table class="cards w-full rounded bg-white text-sm shadow">
            <thead class="bg-gray-50 text-left"><tr><th class="p-2">Nombre</th><th>Correo</th><th>Rol</th><th>Sucursal</th><th>Estado</th><th></th></tr></thead>
            <tbody>@forelse ($users as $u)
                <tr class="border-t">
                    <td class="card-title p-2">{{ $u->name }}</td><td data-label="Correo" class="break-all">{{ $u->email }}</td>
                    <td data-label="Rol">{{ ['admin'=>'Administrador','manager'=>'Encargado','cashier'=>'Cajero'][$u->role->value] }}</td>
                    <td data-label="Sucursal">{{ $u->branch?->name }}</td>
                    <td data-label="Estado">{!! $u->is_active ? 'Activo' : '<span class="text-red-600">Inactivo</span>' !!}</td>
                    <td class="card-actions p-2 text-right"><a class="text-indigo-600" href="{{ route('users.edit', $u) }}">Editar</a></td>
                </tr>
            @empty
                <tr><td colspan="6" class="p-4 text-center text-gray-500">Nada coincide con la búsqueda.</td></tr>
            @endforelse</tbody>
        </table>
        <div class="mt-4">{{ $users->links() }}</div>
    </div>
</x-app-layout>
