<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Usuarios</h2></x-slot>
    <div class="mx-auto max-w-4xl p-4">
        @include('partials.flash')
        <div class="mb-4 text-right"><a href="{{ route('users.create') }}" class="rounded bg-indigo-600 px-4 py-2 text-white">Nuevo usuario</a></div>
        <table class="w-full rounded bg-white text-sm shadow">
            <thead class="bg-gray-50 text-left"><tr><th class="p-2">Nombre</th><th>Correo</th><th>Rol</th><th>Sucursal</th><th>Estado</th><th></th></tr></thead>
            <tbody>@foreach ($users as $u)
                <tr class="border-t">
                    <td class="p-2">{{ $u->name }}</td><td>{{ $u->email }}</td>
                    <td>{{ ['admin'=>'Administrador','manager'=>'Encargado','cashier'=>'Cajero'][$u->role->value] }}</td>
                    <td>{{ $u->branch?->name }}</td>
                    <td>{!! $u->is_active ? 'Activo' : '<span class="text-red-600">Inactivo</span>' !!}</td>
                    <td class="p-2 text-right"><a class="text-indigo-600" href="{{ route('users.edit', $u) }}">Editar</a></td>
                </tr>
            @endforeach</tbody>
        </table>
    </div>
</x-app-layout>
