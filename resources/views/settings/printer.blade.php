<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-bold text-ink">Impresora de tickets</h2></x-slot>

    @php
        $v = fn (string $k, $default = null) => old($k, $setting->{$k} ?? $default);
    @endphp

    <div class="mx-auto max-w-3xl space-y-4 p-4"
         x-data="{ connection: @js($v('connection', 'network')), paper: @js($v('paper', '80')) }">
        @include('partials.flash')
        @if ($errors->any())
            <div class="rounded-lg bg-red-100 px-4 py-2 text-sm text-red-800">
                @foreach ($errors->all() as $e)<p>{{ $e }}</p>@endforeach
            </div>
        @endif

        <p class="text-sm text-gray-600">{{ config('app.name') }} manda los tickets y las etiquetas directo a la ticketera (comandos ESC/POS), sin ventana de impresión: sale solo el largo necesario y el papel se corta solo.</p>

        <form method="POST" action="{{ route('printer.update') }}" class="space-y-5 rounded-xl border border-stone-200 bg-white p-5 shadow-sm">
            @csrf

            <div>
                <p class="mb-2 font-semibold text-ink">1. ¿Cómo está conectada?</p>
                <div class="grid gap-2 sm:grid-cols-3">
                    @foreach (\App\Models\PrinterSetting::CONNECTIONS as $key => $label)
                        <label class="flex cursor-pointer items-start gap-2 rounded-lg border p-3 text-sm" :class="connection === '{{ $key }}' ? 'border-2 border-indigo-500 bg-indigo-50' : 'border-stone-300'">
                            <input type="radio" name="connection" value="{{ $key }}" x-model="connection" class="mt-0.5">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div x-show="connection === 'network'" class="grid gap-3 sm:grid-cols-3">
                <label class="text-sm sm:col-span-2">IP de la impresora
                    <input name="host" value="{{ $v('host') }}" placeholder="192.168.1.50" class="mt-1 w-full rounded-lg border-stone-300">
                </label>
                <label class="text-sm">Puerto
                    <input name="port" type="number" value="{{ $v('port', 9100) }}" class="mt-1 w-full rounded-lg border-stone-300">
                </label>
                <p class="text-xs text-gray-500 sm:col-span-3">Casi todas las ticketeras de red usan el puerto 9100. La IP suele salir al imprimir el «autotest» de la impresora (mantén pulsado el botón de avance al encenderla).</p>
            </div>

            <div x-show="connection === 'windows'" class="space-y-1">
                <label class="text-sm">Nombre compartido de la impresora
                    <input name="share_name" value="{{ $v('share_name') }}" placeholder="TICKETERA" class="mt-1 w-full rounded-lg border-stone-300">
                </label>
                <p class="text-xs text-gray-500">Instala la impresora en Windows y compártela: Panel de control → Dispositivos e impresoras → clic derecho en la impresora → Propiedades de impresora → pestaña Compartir → «Compartir esta impresora» y escribe aquí ese mismo nombre. Para una impresora de otra PC escribe <code>\\NOMBRE-PC\TICKETERA</code>.</p>
            </div>

            <div x-show="connection === 'serial'" class="grid gap-3 sm:grid-cols-3">
                <label class="text-sm sm:col-span-2">Puerto
                    <input name="device" value="{{ $v('device') }}" placeholder="COM3" class="mt-1 w-full rounded-lg border-stone-300">
                </label>
                <label class="text-sm">Velocidad (baudios)
                    <select name="baud" class="mt-1 w-full rounded-lg border-stone-300">
                        @foreach ([1200, 2400, 4800, 9600, 19200, 38400, 57600, 115200] as $b)
                            <option value="{{ $b }}" @selected((int) $v('baud', 9600) === $b)>{{ $b }}</option>
                        @endforeach
                    </select>
                </label>
                <p class="text-xs text-gray-500 sm:col-span-3">Sirve para puertos COM <b>de la PC donde corre el sistema</b>: impresoras Bluetooth vinculadas a esa PC (Windows les asigna un puerto COM «saliente»), LPT1 o, en Linux, /dev/usb/lp0. Si la ticketera está vinculada a la tablet o al celular, usa la opción RawBT.</p>
            </div>

            <div x-show="connection === 'rawbt'" class="space-y-1 rounded-lg bg-blue-50 p-3 text-sm text-blue-900">
                <p class="font-semibold">Para la ticketera Bluetooth que usa la tablet o el celular:</p>
                <ol class="list-decimal space-y-1 pl-5">
                    <li>Enciende la ticketera y vincúlala en la tablet: Ajustes → Bluetooth → elige la impresora (clave usual 0000 o 1234).</li>
                    <li>Instala la app <b>RawBT</b> desde la Play Store. Ábrela, entra a ajustes, elige «Bluetooth» y la impresora, y toca «Test» para probar.</li>
                    <li>Vuelve aquí desde Chrome en la tablet, elige el papel y toca «Imprimir prueba». La primera vez Android puede preguntar con qué abrir: elige RawBT y «Siempre».</li>
                </ol>
                <p class="text-xs">Cada tablet o celular que imprima necesita su ticketera vinculada y RawBT instalada. Desde la PC no se puede imprimir con esta opción.</p>
            </div>

            <p x-show="connection === 'browser'" class="text-xs text-gray-500">La ticketera se instala en la PC de la caja y el ticket se imprime desde el navegador (Chrome). Elige abajo el papel para que el PDF salga a la medida.</p>

            <div class="border-t border-stone-100 pt-4">
                <p class="mb-2 font-semibold text-ink">2. Papel</p>
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="text-sm">Ancho del rollo
                        <select name="paper" x-model="paper" class="mt-1 w-full rounded-lg border-stone-300">
                            @foreach (\App\Models\PrinterSetting::PAPERS as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm" x-show="paper === 'custom'">Caracteres por línea
                        <input name="columns" type="number" min="20" max="64" value="{{ $v('columns', 48) }}" class="mt-1 w-full rounded-lg border-stone-300">
                    </label>
                    <label class="text-sm" x-show="paper === 'custom'">Puntos de ancho
                        <input name="dots" type="number" min="200" max="832" value="{{ $v('dots', 576) }}" class="mt-1 w-full rounded-lg border-stone-300">
                    </label>
                    <label class="text-sm">Largo de hoja del PDF (mm)
                        <input name="pdf_sheet_mm" type="number" min="50" max="3300" value="{{ $v('pdf_sheet_mm', 210) ?: 210 }}" class="mt-1 w-full rounded-lg border-stone-300">
                    </label>
                </div>
                <p class="mt-1 text-xs text-gray-500" x-show="paper === 'custom'">Ejemplo: rollo de 76 mm → 42 caracteres y 512 puntos; 50 mm → 28 caracteres y 336 puntos.</p>
                <p class="mt-1 text-xs text-gray-500">El largo solo se usa al imprimir el ticket desde el navegador: escribe el segundo número del «Tamaño de papel» de Chrome. Para «80(72.1) x 210 mm» escribe 210; para «50mm x 80mm» elige rollo de 58 mm y escribe 80. Si el ticket no entra en una hoja, sigue en la siguiente.</p>
            </div>

            <div class="border-t border-stone-100 pt-4">
                <p class="mb-2 font-semibold text-ink">3. Opciones</p>
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="text-sm">Tildes y ñ
                        <select name="codepage" class="mt-1 w-full rounded-lg border-stone-300">
                            @foreach (\App\Models\PrinterSetting::CODEPAGES as $key => $label)
                                <option value="{{ $key }}" @selected($v('codepage', 'cp858') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm">Corte del papel
                        <select name="cut_mode" class="mt-1 w-full rounded-lg border-stone-300">
                            @foreach (\App\Models\PrinterSetting::CUTS as $key => $label)
                                <option value="{{ $key }}" @selected($v('cut_mode', 'partial') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm">Líneas en blanco antes de cortar
                        <input name="feed_before_cut" type="number" min="0" max="10" value="{{ $v('feed_before_cut', 3) }}" class="mt-1 w-full rounded-lg border-stone-300">
                    </label>
                    <label class="text-sm">Copias del comprobante
                        <input name="copies" type="number" min="1" max="5" value="{{ $v('copies', 1) }}" class="mt-1 w-full rounded-lg border-stone-300">
                    </label>
                    <label class="flex items-center gap-2 text-sm sm:col-span-2 sm:pt-6">
                        <input type="checkbox" name="auto_print_receipt" value="1" @checked((bool) $v('auto_print_receipt', false)) class="rounded border-stone-300">
                        Imprimir el comprobante automáticamente al cobrar
                    </label>
                </div>
            </div>

            <div class="flex flex-wrap gap-2 border-t border-stone-100 pt-4">
                <button class="rounded-lg bg-indigo-600 px-5 py-2.5 font-semibold text-white hover:bg-indigo-700">Guardar</button>
                <button type="submit" x-show="connection !== 'browser'" formaction="{{ route('printer.test') }}" formmethod="POST"
                        class="rounded-lg border border-stone-300 bg-white px-5 py-2.5 font-medium text-gray-700 hover:bg-stone-50">Imprimir prueba</button>
            </div>
            <p class="text-xs text-gray-500">«Imprimir prueba» usa lo que ves en el formulario, aunque todavía no hayas guardado. Si las tildes salen mal, cambia «Tildes y ñ»; si el ticket sale cortado, revisa el ancho del rollo.</p>
        </form>
    </div>
</x-app-layout>