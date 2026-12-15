<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Reiniciar datos del sistema</h2></x-slot>
    <div class="mx-auto max-w-3xl space-y-4 p-4">
        @include('partials.flash')

        <div class="rounded border border-red-200 bg-red-50 p-4 text-sm text-red-900">
            <p class="font-semibold">Acción irreversible.</p>
            <p class="mt-1">Borra ventas, caja, compras, clientes, proveedores, movimientos de stock y <strong>todos los productos</strong> (con sus imágenes).
                Se conserva tu usuario administrador, la empresa/SUNAT, las sucursales y las series de comprobantes.</p>
            <p class="mt-1">Antes de continuar haz una copia de seguridad (mysqldump). Los comprobantes ya enviados a SUNAT no se pueden recuperar desde aquí.</p>
        </div>

            <form method="GET" class="rounded bg-white p-4 shadow">
                <p class="mb-2 font-medium">¿Qué más quieres conservar?</p>
                <label class="mr-4 inline-flex items-center gap-2"><input type="checkbox" name="keep_categories" value="1" @checked($keepCategories)> Categorías</label>
                <label class="mr-4 inline-flex items-center gap-2"><input type="checkbox" name="keep_ai" value="1" @checked($keepAi)> Proveedor de IA</label>
                <button class="rounded border px-3 py-1 text-sm">Actualizar vista previa</button>
            </form>

            <div class="rounded bg-white p-4 shadow">
                <p class="mb-2 font-medium">Se borrará:</p>
                @forelse ($preview as $table => $n)
                    <div class="flex justify-between border-b py-1 text-sm"><span>{{ $table }}</span><span class="tabular-nums">{{ number_format($n) }} registros</span></div>
                @empty
                    <p class="text-sm text-gray-500">No hay datos que borrar.</p>
                @endforelse
            </div>

            <form method="POST" action="{{ route('system.reset') }}" class="space-y-3 rounded bg-white p-4 shadow"
                  onsubmit="return confirm('Última confirmación: se borrarán los datos mostrados. ¿Continuar?')">
                @csrf
                <input type="hidden" name="keep_categories" value="{{ $keepCategories ? 1 : 0 }}">
                <input type="hidden" name="keep_ai" value="{{ $keepAi ? 1 : 0 }}">
                <label class="block text-sm">Tu contraseña
                    <input type="password" name="password" required autocomplete="current-password" class="mt-1 w-full rounded border-gray-300">
                    @error('password')<span class="text-red-600">{{ $message }}</span>@enderror
                </label>
                <label class="block text-sm">Escribe <strong>REINICIAR</strong> para confirmar
                    <input name="confirm" required autocomplete="off" class="mt-1 w-full rounded border-gray-300">
                    @error('confirm')<span class="text-red-600">{{ $message }}</span>@enderror
                </label>
                <button class="rounded bg-red-600 px-4 py-2 font-semibold text-white">Reiniciar y empezar desde cero</button>
            </form>
    </div>
</x-app-layout>