<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">{{ $user->exists ? 'Editar' : 'Nuevo' }} usuario</h2></x-slot>
    <div class="mx-auto max-w-xl p-4">
        @include('partials.flash')
        <form method="POST" class="grid gap-4 rounded bg-white p-6 shadow" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}">
            @csrf @if ($user->exists) @method('PUT') @endif
            <label>Nombre<input name="name" value="{{ old('name', $user->name) }}" class="mt-1 w-full rounded border-gray-300" required></label>
            <label>Correo<input type="email" name="email" value="{{ old('email', $user->email) }}" class="mt-1 w-full rounded border-gray-300" required></label>
            <label>Rol
                <select name="role" class="mt-1 w-full rounded border-gray-300">
                    @foreach (['cashier'=>'Cajero','manager'=>'Encargado','admin'=>'Administrador'] as $k=>$v)
                        <option value="{{ $k }}" @selected(old('role', $user->role?->value ?? $user->role) === $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </label>
            <label>Sucursal
                <select name="branch_id" class="mt-1 w-full rounded border-gray-300">
                    @foreach ($branches as $b)<option value="{{ $b->id }}" @selected(old('branch_id', $user->branch_id) == $b->id)>{{ $b->name }}</option>@endforeach
                </select>
            </label>
            <label>Contraseña {{ $user->exists ? '(deja vacío para no cambiarla)' : '' }}<input type="password" name="password" autocomplete="new-password" class="mt-1 w-full rounded border-gray-300" {{ $user->exists ? '' : 'required' }}></label>
            <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active))> Activo</label>
            <div class="flex gap-2"><button class="rounded bg-indigo-600 px-4 py-2 text-white">Guardar</button><a href="{{ route('users.index') }}" class="px-4 py-2 text-gray-600">Cancelar</a></div>
        </form>
    </div>
</x-app-layout>
