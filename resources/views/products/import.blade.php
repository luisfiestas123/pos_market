<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Subir productos desde Excel</h2></x-slot>
    <div class="mx-auto max-w-4xl space-y-4 p-4">
        @include('partials.flash')

        @if (session('import_labels'))
            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="font-semibold">Etiquetas de lo que acabas de subir</h3>
                <div class="mt-3 flex flex-wrap gap-2">
                    @foreach (session('import_labels') as $group)
                        <a href="{{ route('labels.index', ['items' => $group]) }}" target="_blank" class="rounded border border-green-600 bg-white px-4 py-2 font-semibold text-green-700">{{ count(session('import_labels')) === 1 ? 'Imprimir etiquetas' : 'Grupo '.$loop->iteration }}</a>
                    @endforeach
                </div>
            </section>
        @endif

        @if ($items === null)
            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="text-lg font-semibold">1. Descarga la plantilla</h3>
                <p class="mt-1 text-sm text-gray-600">Trae listas con tus piezas, motos y colores. Solo son obligatorios la pieza y el precio.</p>
                <a href="{{ route('products.import.template') }}" class="mt-3 block rounded-xl border border-green-600 py-3 text-center font-semibold text-green-700">Descargar plantilla de Excel</a>
            </section>
            <section class="rounded-xl bg-white p-4 shadow">
                <h3 class="text-lg font-semibold">2. Llénala y súbela</h3>
                <p class="mt-1 text-sm text-gray-600">Primero te mostramos cómo quedará. Nada se guarda hasta que lo confirmes.</p>
                <form method="POST" action="{{ route('products.import.upload') }}" enctype="multipart/form-data" class="mt-3 space-y-3" x-data="{ busy: false }" @submit="busy = true">
                    @csrf
                    <label class="block font-medium">Archivo de Excel
                        <input type="file" name="file" accept=".xlsx" required class="mt-1 block w-full rounded-lg border border-gray-300 bg-white p-3 text-sm font-normal"></label>
                    <button :disabled="busy" class="w-full rounded-xl bg-green-600 py-3 font-semibold text-white disabled:opacity-50" x-text="busy ? 'Revisando…' : 'Revisar el archivo'">Revisar el archivo</button>
                </form>
            </section>
        @else
            @php
                $ready = $items->where('status', 'ready');
                $failed = $items->where('status', 'error');
                $exists = $items->where('status', 'exists');
                $warned = $ready->filter(fn ($i) => $i['warnings'] !== []);
                $labels = ['type' => 'Piezas', 'brand' => 'Marcas', 'model' => 'Motos', 'color' => 'Colores'];
            @endphp
            <section class="rounded-xl bg-white p-4 shadow">
                <ul class="space-y-1">
                    <li><b>{{ $ready->count() }}</b> {{ $ready->count() === 1 ? 'producto listo' : 'productos listos' }} para subir ({{ number_format($ready->sum('stock')) }} piezas en almacén)</li>
                    @if ($failed->isNotEmpty())<li class="text-red-700"><b>{{ $failed->count() }}</b> {{ $failed->count() === 1 ? 'fila' : 'filas' }} por corregir</li>@endif
                    @if ($exists->isNotEmpty())<li class="text-gray-600"><b>{{ $exists->count() }}</b> ya {{ $exists->count() === 1 ? 'está' : 'están' }} en el sistema: no se {{ $exists->count() === 1 ? 'cambia' : 'cambian' }} ni se {{ $exists->count() === 1 ? 'repite' : 'repiten' }}</li>@endif
                </ul>
                @if ($ready->isNotEmpty())
                    <form method="POST" action="{{ route('products.import.store', $token) }}" class="mt-4" x-data="{ busy: false }" @submit="busy = true">
                        @csrf
                        <button :disabled="busy" class="w-full rounded-xl bg-green-600 py-3 font-semibold text-white disabled:opacity-50"><span x-show="!busy">Subir {{ $ready->count() === 1 ? 'el producto listo' : 'los '.$ready->count().' listos' }}</span><span x-show="busy" x-cloak>Subiendo… no cierres esta pantalla</span></button>
                    </form>
                @endif
                <a href="{{ route('products.import') }}" class="mt-2 block rounded-xl border border-gray-300 py-3 text-center font-medium">Elegir otro archivo</a>
            </section>

            @if ($failed->isNotEmpty())
                <section class="rounded-xl bg-white p-4 shadow">
                    <h3 class="font-semibold">Corrige esto en tu Excel</h3>
                    <p class="mt-1 text-sm text-gray-600">Puedes subir ahora los que están listos. Después corrige estas filas y vuelve a subir el mismo archivo.</p>
                    <ul class="mt-3 divide-y">
                        @foreach ($failed->take(200) as $i)
                            <li class="flex gap-3 py-2 text-sm"><b class="w-16 flex-none">Fila {{ $i['row'] }}</b>
                                <div>{{ $i['name'] ?: 'Sin nombre' }}@foreach ($i['errors'] as $e)<span class="block text-red-700">{{ $e }}</span>@endforeach</div></li>
                        @endforeach
                    </ul>
                    @if ($failed->count() > 200)<p class="mt-2 text-sm text-gray-600">Se muestran las primeras 200.</p>@endif
                </section>
            @endif

            @if ($new)
                <section class="rounded-xl bg-amber-50 p-4 text-sm text-amber-900">
                    <h3 class="font-semibold">Aparecen por primera vez: revisa que estén bien escritos</h3>
                    @foreach ($new as $list => $values)
                        <p class="mt-1"><b>{{ $labels[$list] }}:</b> {{ implode(', ', array_slice($values, 0, 60)) }}{{ count($values) > 60 ? '…' : '' }}</p>
                    @endforeach
                </section>
            @endif

            @if ($warned->isNotEmpty())
                <section class="rounded-xl bg-amber-50 p-4 text-sm text-amber-900">
                    <h3 class="font-semibold">Se pueden subir, pero revísalos</h3>
                    @foreach ($warned->take(50) as $i)<p class="mt-1">Fila {{ $i['row'] }}, {{ $i['name'] }}: {{ implode(' ', $i['warnings']) }}</p>@endforeach
                </section>
            @endif

            @if ($ready->isNotEmpty())
                <section class="overflow-x-auto rounded-xl bg-white shadow">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-left"><tr><th class="p-2">Fila</th><th class="p-2">Así quedará</th><th class="p-2 text-right">Precio</th><th class="p-2 text-right">Mayor</th><th class="p-2 text-right">Costo</th><th class="p-2 text-right">Hay</th></tr></thead>
                        <tbody>
                        @foreach ($ready->take(200) as $i)
                            <tr class="border-t"><td class="p-2">{{ $i['row'] }}</td>
                                <td class="p-2">{{ $i['name'] }}<span class="block text-xs text-gray-500">{{ implode(', ', array_map(fn ($f) => trim($f['brand'].' '.$f['model']), $i['fitments'])) }}</span></td>
                                <td class="p-2 text-right">{{ number_format($i['price'], 2) }}</td>
                                <td class="p-2 text-right">{{ $i['wholesale'] ? number_format($i['wholesale'], 2) : '—' }}</td>
                                <td class="p-2 text-right">{{ number_format($i['cost'], 2) }}</td>
                                <td class="p-2 text-right">{{ $i['stock'] }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                    @if ($ready->count() > 200)<p class="p-3 text-sm text-gray-600">Se muestran los primeros 200 de {{ $ready->count() }}.</p>@endif
                </section>
            @endif
        @endif
    </div>
</x-app-layout>
