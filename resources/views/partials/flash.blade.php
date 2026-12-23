@if (session('status'))
    <div class="mb-4 rounded bg-green-100 px-4 py-2 text-green-800">{{ session('status') }}</div>
@endif
@if (session('rawbt'))
    {{-- Ticketera Bluetooth de la tablet: el navegador le pasa el ticket a la app RawBT --}}
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2 rounded bg-blue-50 px-4 py-3 text-blue-900">
        <span>Si el ticket no salió solo, toca el botón.</span>
        <button type="button" onclick="window.rawbt(this.dataset.job)" data-job="{{ session('rawbt') }}" class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white">Imprimir ahora</button>
    </div>
    <script>document.addEventListener('DOMContentLoaded', () => window.rawbt(@js(session('rawbt'))));</script>
@endif
@if ($errors->any())
    <div class="mb-4 rounded bg-red-100 px-4 py-2 text-red-800">
        <ul class="list-disc pl-4">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif
