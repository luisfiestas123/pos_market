<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Diseño del pedido</h2></x-slot>
    <div class="mx-auto max-w-3xl space-y-4 p-4">
        @include('partials.flash')

        <section class="space-y-3 rounded-xl bg-white p-4 shadow">
            <h3 class="font-semibold">Así está ahora</h3>
            @if ($theme)
                <div class="relative overflow-hidden rounded-lg border">
                    <img src="{{ $theme['images']['head'] }}" alt="Cabecera actual del pedido" class="block w-full">
                    @if ($theme['name'])<p class="absolute left-[4%] top-[18%] w-[62%] text-center text-2xl font-bold italic sm:text-4xl" style="color: {{ $theme['accent'] }}">{{ mb_strtoupper($theme['name']) }}</p>@endif
                </div>
            @else
                <p class="text-sm text-gray-600">El pedido sale sin color, solo con los datos de la empresa.</p>
            @endif
            <div class="grid gap-2 sm:grid-cols-2">
                @if ($theme)<a href="{{ route('design.sample', 'order') }}" target="_blank" class="rounded-xl border border-green-600 px-4 py-3 text-center font-medium text-green-800">Ver un pedido de ejemplo</a>@endif
                <a href="{{ route('design.sample', 'label') }}" target="_blank" class="rounded-xl border border-green-600 px-4 py-3 text-center font-medium text-green-800">Ver una etiqueta de ejemplo</a>
            </div>
        </section>

        <form method="POST" action="{{ route('design.update') }}" enctype="multipart/form-data" class="space-y-4" x-data="{ style: @js(old('style', $design['style'])), busy: false }" @submit="busy = true">
            @csrf
            <section class="space-y-2 rounded-xl bg-white p-4 shadow">
                <h3 class="font-semibold">Presentación</h3>
                @foreach ($styles as $key => $label)
                    <label class="flex items-center gap-3 rounded-lg border border-gray-300 p-3"><input type="radio" name="style" value="{{ $key }}" x-model="style">{{ $label }}</label>
                @endforeach
            </section>

            <div x-show="style === 'color'" x-cloak class="space-y-4">
                <section class="space-y-4 rounded-xl bg-white p-4 shadow">
                    <h3 class="font-semibold">Logo y colores</h3>
                    @include('settings.partials.design-image', ['key' => 'logo', 'label' => 'Logo', 'help' => 'Mejor en PNG con fondo transparente. Sale en la cabecera y en la etiqueta de envío.'])
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="logo_panel" value="1" @checked(old('_token') ? old('logo_panel') : $design['logo_panel']) class="h-5 w-5 rounded border-gray-400">Poner el logo sobre un recuadro blanco (si es oscuro y no se nota)</label>
                    <div class="grid grid-cols-2 gap-3">
                        <label class="text-sm font-medium">Color principal<input type="color" name="main" value="{{ old('main', $design['main']) }}" class="mt-1 block h-12 w-full cursor-pointer rounded-lg border border-gray-300 bg-white p-1"></label>
                        <label class="text-sm font-medium">Color de fondo<input type="color" name="dark" value="{{ old('dark', $design['dark']) }}" class="mt-1 block h-12 w-full cursor-pointer rounded-lg border border-gray-300 bg-white p-1"></label>
                    </div>
                    <label class="block text-sm font-medium">Fondo<select name="pattern" class="mt-1 w-full rounded-lg border-gray-300 py-3">
                        @foreach (\App\Services\OrderDesign::PATTERNS as $key => $label)<option value="{{ $key }}" @selected(old('pattern', $design['pattern']) === $key)>{{ $label }}</option>@endforeach
                    </select></label>
                    <label class="block text-sm font-medium">Frase al pie (opcional)<input name="slogan" value="{{ old('slogan', $design['slogan']) }}" maxlength="45" placeholder="Pasión por las motos" class="mt-1 w-full rounded-lg border-gray-300 py-3"></label>
                </section>
                <section class="space-y-4 rounded-xl bg-white p-4 shadow">
                    <h3 class="font-semibold">Imágenes opcionales</h3>
                    @include('settings.partials.design-image', ['key' => 'photo', 'label' => 'Foto al pie de la hoja', 'help' => 'Una moto o un producto. En PNG con fondo transparente se ve recortada; con fondo, sale enmarcada.'])
                    @include('settings.partials.design-image', ['key' => 'header', 'label' => 'Cabecera hecha por un diseñador', 'help' => 'Reemplaza el dibujo y el logo de arriba. Medida recomendada: 2480 x 690 píxeles. El título y los datos los pone el sistema.'])
                </section>
            </div>

            <section class="rounded-xl bg-white p-4 shadow">
                <label class="block font-semibold">Condición que se imprime en cada pedido<textarea name="terms" rows="3" maxlength="300" class="mt-2 w-full rounded-lg border-gray-300 text-sm font-normal">{{ old('terms', $design['terms']) }}</textarea></label>
                <p class="mt-1 text-sm text-gray-600">Déjalo vacío si no quieres que salga ninguna. La dirección y el teléfono se cambian en <a class="underline" href="{{ route('company.edit') }}">Empresa y SUNAT</a>.</p>
            </section>
            <button :disabled="busy" class="w-full rounded-xl bg-green-600 py-3 font-semibold text-white disabled:opacity-50">Guardar diseño</button>
        </form>
    </div>
</x-app-layout>
