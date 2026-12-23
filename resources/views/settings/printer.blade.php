<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-bold text-ink">Impresoras</h2></x-slot>

    <div class="mx-auto max-w-3xl space-y-4 p-4" x-data="{ tab: @js($tab) }">
        @include('partials.flash')

        <p class="text-sm text-gray-600">{{ config('app.name') }} usa dos impresoras: la <b>de tickets</b> para los comprobantes de venta y la <b>de stickers</b> para las etiquetas de los productos. Pueden ser la misma ticketera o dos equipos distintos, de cualquier marca.</p>

        <div class="grid grid-cols-2 gap-2" role="tablist">
            @foreach (\App\Models\PrinterSetting::PURPOSES as $key => $title)
                <a href="{{ route('printer.edit', ['tab' => $key]) }}" @click.prevent="tab = '{{ $key }}'" role="tab"
                   :class="tab === '{{ $key }}' ? 'border-ink bg-ink text-white' : 'border-stone-300 bg-white text-gray-700'"
                   class="rounded-xl border px-3 py-3 text-center font-semibold">{{ $title }}</a>
            @endforeach
        </div>

        <div x-show="tab === 'receipt'">
            @include('settings.printer-form', ['s' => $receipt, 'purpose' => 'receipt'])
        </div>
        <div x-show="tab === 'label'" x-cloak>
            @include('settings.printer-form', ['s' => $label, 'purpose' => 'label'])
        </div>
    </div>
</x-app-layout>
