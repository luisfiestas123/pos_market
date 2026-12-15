{{-- Después de crear productos o registrar una entrada: acceso directo a sus etiquetas --}}
@if (session('label_items'))
    <a href="{{ route('labels.index', ['items' => session('label_items')]) }}"
       class="mb-4 block rounded-lg border border-green-600 bg-white px-4 py-3 text-center font-semibold text-green-700">Imprimir sus etiquetas de código de barras</a>
@endif
