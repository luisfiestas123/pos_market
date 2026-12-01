<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Categorías</h2></x-slot>
    <div class="mx-auto max-w-2xl p-4">
        @include('partials.flash')
        <form method="POST" action="{{ route('categories.store') }}" class="mb-4 flex gap-2">
            @csrf
            <input name="name" placeholder="Nueva categoría" class="flex-1 rounded border-gray-300" required>
            <button class="rounded bg-indigo-600 px-4 text-white">Agregar</button>
        </form>
        <ul class="divide-y rounded bg-white shadow">
            @foreach ($categories as $c)
                <li class="flex items-center justify-between gap-2 p-3">
                    <form method="POST" action="{{ route('categories.update', $c) }}" class="flex flex-1 gap-2">
                        @csrf @method('PUT')
                        <input name="name" value="{{ $c->name }}" class="flex-1 rounded border-gray-300">
                        <input type="hidden" name="is_active" value="1">
                        <button class="text-indigo-600">Guardar</button>
                    </form>
                    <span class="text-sm text-gray-500">{{ $c->products_count }} prod.</span>
                    <form method="POST" action="{{ route('categories.destroy', $c) }}" onsubmit="return confirm('¿Eliminar?')">
                        @csrf @method('DELETE') <button class="text-red-600">Eliminar</button>
                    </form>
                </li>
            @endforeach
        </ul>
    </div>
</x-app-layout>
