<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Clientes</h2></x-slot>
    <div class="mx-auto max-w-5xl p-4">
        @include('partials.flash')
        <div class="mb-4 flex justify-between">
            <form class="flex gap-2"><input name="q" value="{{ request('q') }}" placeholder="Nombre o documento" class="rounded border-gray-300"><button class="rounded bg-gray-800 px-3 text-white">Buscar</button></form>
            <a href="{{ route('customers.create') }}" class="rounded bg-indigo-600 px-4 py-2 text-white">Nuevo cliente</a>
        </div>
        <table class="w-full rounded bg-white text-sm shadow">
            <thead class="bg-gray-50 text-left"><tr><th class="p-2">Documento</th><th>Nombre</th><th>Teléfono</th><th></th></tr></thead>
            <tbody>
            @foreach ($customers as $c)
                <tr class="border-t">
                    <td class="p-2">{{ ['0'=>'S/D','1'=>'DNI','4'=>'CE','6'=>'RUC','7'=>'PAS'][$c->doc_type] ?? '' }} {{ $c->doc_number }}</td>
                    <td>{{ $c->name }}@if ($c->is_wholesale) <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900">Mayorista</span>@endif</td><td>{{ $c->phone }}</td>
                    <td class="space-x-2 p-2 text-right">
                        <a class="text-indigo-600" href="{{ route('customers.edit', $c) }}">Editar</a>
                        @if (in_array(auth()->user()->role->value, ['admin', 'manager']) && ! ($c->doc_type === '0' && ! $c->doc_number))
                        <form class="inline" method="POST" action="{{ route('customers.destroy', $c) }}" onsubmit="return confirm('¿Eliminar?')">@csrf @method('DELETE')<button class="text-red-600">Eliminar</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <div class="mt-4">{{ $customers->links() }}</div>
    </div>
</x-app-layout>
