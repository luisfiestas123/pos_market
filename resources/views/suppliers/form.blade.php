<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">{{ $supplier->exists ? 'Editar' : 'Nuevo' }} proveedor</h2></x-slot>
    <div class="mx-auto max-w-2xl p-4">
        @include('partials.flash')
        <form method="POST" class="grid gap-4 rounded bg-white p-6 shadow sm:grid-cols-2"
              action="{{ $supplier->exists ? route('suppliers.update', $supplier) : route('suppliers.store') }}">
            @csrf @if ($supplier->exists) @method('PUT') @endif
            <label>RUC<input name="ruc" value="{{ old('ruc', $supplier->ruc) }}" class="mt-1 w-full rounded border-gray-300"></label>
            <label>Razón social<input name="name" value="{{ old('name', $supplier->name) }}" class="mt-1 w-full rounded border-gray-300" required></label>
            <label>Contacto<input name="contact" value="{{ old('contact', $supplier->contact) }}" class="mt-1 w-full rounded border-gray-300"></label>
            <label>Teléfono<input name="phone" value="{{ old('phone', $supplier->phone) }}" class="mt-1 w-full rounded border-gray-300"></label>
            <label>Correo<input type="email" name="email" value="{{ old('email', $supplier->email) }}" class="mt-1 w-full rounded border-gray-300"></label>
            <label>Dirección<input name="address" value="{{ old('address', $supplier->address) }}" class="mt-1 w-full rounded border-gray-300"></label>
            <input type="hidden" name="is_active" value="1">
            <div class="flex gap-2 sm:col-span-2"><button class="rounded bg-indigo-600 px-4 py-2 text-white">Guardar</button><a href="{{ route('suppliers.index') }}" class="px-4 py-2 text-gray-600">Cancelar</a></div>
        </form>
    </div>
</x-app-layout>
