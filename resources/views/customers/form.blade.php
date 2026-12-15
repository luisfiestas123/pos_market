<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">{{ $customer->exists ? 'Editar' : 'Nuevo' }} cliente</h2></x-slot>
    <div class="mx-auto max-w-2xl p-4">
        @include('partials.flash')
        <form method="POST" class="grid gap-4 rounded bg-white p-6 shadow sm:grid-cols-2"
              action="{{ $customer->exists ? route('customers.update', $customer) : route('customers.store') }}">
            @csrf @if ($customer->exists) @method('PUT') @endif
            <label>Tipo de documento
                <select name="doc_type" class="mt-1 w-full rounded border-gray-300">
                    @foreach (['1'=>'DNI','6'=>'RUC','4'=>'Carnet de extranjería','7'=>'Pasaporte','0'=>'Sin documento'] as $k=>$v)
                        <option value="{{ $k }}" @selected(old('doc_type', $customer->doc_type) === (string) $k)>{{ $v }}</option>
                    @endforeach
                </select>
            </label>
            <label>Número<input name="doc_number" value="{{ old('doc_number', $customer->doc_number) }}" class="mt-1 w-full rounded border-gray-300"></label>
            <label class="sm:col-span-2">Nombre / Razón social<input name="name" value="{{ old('name', $customer->name) }}" class="mt-1 w-full rounded border-gray-300" required></label>
            <label class="sm:col-span-2">Dirección (obligatoria para RUC)<input name="address" value="{{ old('address', $customer->address) }}" class="mt-1 w-full rounded border-gray-300"></label>
            <label>Correo<input type="email" name="email" value="{{ old('email', $customer->email) }}" class="mt-1 w-full rounded border-gray-300"></label>
            <label>Teléfono<input name="phone" value="{{ old('phone', $customer->phone) }}" class="mt-1 w-full rounded border-gray-300"></label>
            <input type="hidden" name="is_active" value="1">
            @if (auth()->user()->role->value !== 'cashier')
                <div class="sm:col-span-2">
                    <input type="hidden" name="is_wholesale" value="0">
                    <label class="flex items-center gap-2"><input type="checkbox" name="is_wholesale" value="1" @checked(old('is_wholesale', $customer->is_wholesale))> Cliente mayorista</label>
                    <p class="text-xs text-gray-500">En sus ventas se usa el precio por mayor de cada producto que lo tenga.</p>
                </div>
            @endif
            <div class="flex gap-2 sm:col-span-2"><button class="rounded bg-indigo-600 px-4 py-2 text-white">Guardar</button><a href="{{ route('customers.index') }}" class="px-4 py-2 text-gray-600">Cancelar</a></div>
        </form>
    </div>
</x-app-layout>
