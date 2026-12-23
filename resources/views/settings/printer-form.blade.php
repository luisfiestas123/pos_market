{{-- Formulario de una impresora. $s: su configuración; $purpose: receipt (tickets) o label (stickers). --}}
@php
    $isLabel = $purpose === 'label';
    $mine = old('purpose') === $purpose; // lo escrito antes de un error solo vuelve al formulario que se envió
    $v = fn (string $k, $default = null) => $mine ? old($k, $s->{$k} ?? $default) : ($s->{$k} ?? $default);
    $num = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format((float) $n, 1, '.', ''), '0'), '.');
    $connections = \App\Models\PrinterSetting::CONNECTIONS;
    if ($isLabel) {
        $connections = [\App\Models\PrinterSetting::SAME_AS_RECEIPT => 'La misma ticketera de los tickets'] + $connections;
    }
    $rolls = collect(\App\Models\PrinterSetting::ROLLS)->map(fn ($r) => ['w' => $r[1], 'h' => $r[2], 'cols' => $r[3], 'colgap' => $r[4]]);
    $field = 'mt-1 w-full rounded-lg border-stone-300';
@endphp

<form method="POST" action="{{ route('printer.update') }}" class="space-y-5 rounded-xl border border-stone-200 bg-white p-5 shadow-sm"
      x-data="{
          connection: @js($v('connection', $isLabel ? 'receipt' : 'network')),
          language: @js($v('language', $isLabel ? 'tspl' : 'escpos')),
          paper: @js((string) $v('paper', '80')),
          roll: @js((string) $v('roll', 'custom')),
          w: @js($num($v('label_width', 50))), h: @js($num($v('label_height', 30))),
          cols: @js((int) $v('label_cols', 1)), colgap: @js($num($v('label_col_gap', 0))),
          rolls: @js($rolls),
          applyRoll() { const r = this.rolls[this.roll]; if (r) { this.w = r.w; this.h = r.h; this.cols = r.cols; this.colgap = r.colgap; } },
          get sticker() { return @js($isLabel) && this.connection !== 'receipt' && this.language !== 'escpos'; },
          get ticket() { return !@js($isLabel) || (this.connection !== 'receipt' && this.language === 'escpos'); },
      }">
    @csrf
    <input type="hidden" name="purpose" value="{{ $purpose }}">

    <p class="text-sm text-gray-600">
        @if ($isLabel)
            Para las etiquetas con código de barras de <b>Etiquetas</b>: impresoras de stickers (rollos adhesivos) o una ticketera de papel continuo.
        @else
            Para los comprobantes de venta (ticket, boleta, factura). Son ticketeras de papel continuo de 58 u 80 mm (comandos ESC/POS: Epson, Xprinter, 3nStar, Bixolon, Star, Sunmi y la mayoría).
        @endif
    </p>

    {{-- 1. Conexión --}}
    <div>
        <p class="mb-2 font-semibold text-ink">1. ¿Cómo está conectada?</p>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach ($connections as $key => $text)
                <label class="flex cursor-pointer items-start gap-2 rounded-lg border p-3 text-sm" :class="connection === '{{ $key }}' ? 'border-2 border-indigo-500 bg-indigo-50' : 'border-stone-300'">
                    <input type="radio" name="connection" value="{{ $key }}" x-model="connection" class="mt-0.5">
                    <span>{{ $text }}</span>
                </label>
            @endforeach
        </div>
    </div>

    <div x-show="connection === 'network'" class="grid gap-3 sm:grid-cols-3">
        <label class="text-sm sm:col-span-2">IP de la impresora
            <input name="host" value="{{ $v('host') }}" placeholder="192.168.1.50" class="{{ $field }}">
        </label>
        <label class="text-sm">Puerto
            <input name="port" type="number" value="{{ $v('port', 9100) }}" class="{{ $field }}">
        </label>
        <p class="text-xs text-gray-500 sm:col-span-3">Casi todas las impresoras de red usan el puerto 9100. La IP sale al imprimir el «autotest» (mantén pulsado el botón FEED al encenderla).</p>
    </div>

    <div x-show="connection === 'windows'" class="space-y-1">
        <label class="text-sm">Nombre compartido de la impresora
            <input name="share_name" value="{{ $v('share_name') }}" placeholder="{{ $isLabel ? 'STICKERS' : 'TICKETERA' }}" class="{{ $field }}">
        </label>
        <p class="text-xs text-gray-500">Instala la impresora en Windows con su driver y compártela: Panel de control → Dispositivos e impresoras → clic derecho → Propiedades de impresora → Compartir. Escribe aquí ese mismo nombre, o <code>\\NOMBRE-PC\NOMBRE</code> si está en otra PC.</p>
    </div>

    <div x-show="connection === 'serial'" class="grid gap-3 sm:grid-cols-3">
        <label class="text-sm sm:col-span-2">Puerto
            <input name="device" value="{{ $v('device') }}" placeholder="COM3" class="{{ $field }}">
        </label>
        <label class="text-sm">Velocidad (baudios)
            <select name="baud" class="{{ $field }}">
                @foreach ([1200, 2400, 4800, 9600, 19200, 38400, 57600, 115200] as $b)
                    <option value="{{ $b }}" @selected((int) $v('baud', 9600) === $b)>{{ $b }}</option>
                @endforeach
            </select>
        </label>
        <p class="text-xs text-gray-500 sm:col-span-3">Puertos de <b>la PC donde corre el sistema</b>: impresoras Bluetooth vinculadas a esa PC (Windows les da un puerto COM «saliente»), COM, LPT1 o, en Linux, /dev/usb/lp0.</p>
    </div>

    <div x-show="connection === 'rawbt'" class="space-y-1 rounded-lg bg-blue-50 p-3 text-sm text-blue-900">
        <p class="font-semibold">Impresora Bluetooth vinculada a la tablet o al celular (Android):</p>
        <ol class="list-decimal space-y-1 pl-5">
            <li>Enciende la impresora y vincúlala en Ajustes → Bluetooth del equipo (clave usual 0000 o 1234).</li>
            <li>Instala <b>RawBT</b> desde la Play Store, elige ahí «Bluetooth» y la impresora, y toca «Test».</li>
            <li>Vuelve aquí desde Chrome en ese equipo y toca «Imprimir prueba». Si Android pregunta con qué abrir, elige RawBT y «Siempre».</li>
        </ol>
        <p class="text-xs">Cada tablet o celular que imprima necesita la impresora vinculada y RawBT. Desde la PC no se imprime con esta opción.</p>
    </div>

    <p x-show="connection === 'browser'" class="text-xs text-gray-500">
        @if ($isLabel)
            Las etiquetas se imprimen con «Generar PDF» en la pantalla de Etiquetas, eligiendo ahí el rollo. Si tu impresora de stickers está instalada en Windows, también puedes conectarla por «USB: impresora instalada en Windows y compartida» para imprimir directo.
        @else
            La ticketera se instala en la PC de la caja y el ticket se imprime desde el navegador (Chrome). Elige abajo el papel para que el PDF salga a la medida.
        @endif
    </p>

    <p x-show="connection === 'receipt'" class="rounded-lg bg-stone-50 p-3 text-sm text-gray-600">Los stickers salen en la ticketera de la pestaña «Impresora de tickets», como tickets cortos con el código de barras, uno debajo de otro.</p>

    {{-- 2. Tipo de impresora (solo stickers) --}}
    @if ($isLabel)
        <div x-show="connection !== 'receipt'" class="border-t border-stone-100 pt-4">
            <p class="mb-2 font-semibold text-ink">2. ¿Qué tipo de impresora es?</p>
            <div class="grid gap-2">
                @foreach (\App\Models\PrinterSetting::LANGUAGES as $key => [$name, $models])
                    <label class="flex cursor-pointer items-start gap-2 rounded-lg border p-3 text-sm" :class="language === '{{ $key }}' ? 'border-2 border-indigo-500 bg-indigo-50' : 'border-stone-300'">
                        <input type="radio" name="language" value="{{ $key }}" x-model="language" class="mt-0.5">
                        <span><b>{{ $name }}</b> · <span class="text-gray-600">{{ $models }}</span></span>
                    </label>
                @endforeach
            </div>
            <p class="mt-1 text-xs text-gray-500">Si no sabes cuál es, prueba primero TSPL: es la de casi todas las impresoras de stickers chinas. Si mueve el papel pero sale en blanco, prueba ZPL y luego EPL.</p>
        </div>

        {{-- 3. Rollo de stickers --}}
        <div x-show="sticker" class="border-t border-stone-100 pt-4">
            <p class="mb-2 font-semibold text-ink">3. Rollo de stickers</p>
            <label class="block text-sm">Medida del rollo
                <select name="roll" x-model="roll" @change="applyRoll()" class="{{ $field }}">
                    @foreach (\App\Models\PrinterSetting::ROLLS as $key => $r)
                        <option value="{{ $key }}">{{ $r[0] }}</option>
                    @endforeach
                    <option value="custom">Otra medida…</option>
                </select>
            </label>
            <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                <label class="text-sm">Ancho del sticker (mm)
                    <input name="label_width" type="number" step="0.5" min="10" max="120" x-model="w" @input="roll = 'custom'" class="{{ $field }}">
                </label>
                <label class="text-sm">Alto del sticker (mm)
                    <input name="label_height" type="number" step="0.5" min="8" max="300" x-model="h" @input="roll = 'custom'" class="{{ $field }}">
                </label>
                <label class="text-sm">Espacio entre stickers (mm)
                    <input name="label_gap" type="number" step="0.5" min="0" max="10" value="{{ $num($v('label_gap', 2)) }}" class="{{ $field }}">
                </label>
                <label class="text-sm">Stickers por fila
                    <select name="label_cols" x-model.number="cols" @change="roll = 'custom'" class="{{ $field }}">
                        @foreach ([1, 2, 3, 4] as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                    </select>
                </label>
                <label class="text-sm" x-show="cols > 1">Separación entre columnas (mm)
                    <input name="label_col_gap" type="number" step="0.5" min="0" max="10" x-model="colgap" @input="roll = 'custom'" class="{{ $field }}">
                </label>
                <label class="text-sm">Tipo de rollo
                    <select name="media_type" class="{{ $field }}">
                        @foreach (\App\Models\PrinterSetting::MEDIA as $key => $text)
                            <option value="{{ $key }}" @selected($v('media_type', 'gap') === $key)>{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <p class="mt-1 text-xs text-gray-500">Las medidas vienen en la caja o en la etiqueta del rollo (ancho × alto de cada sticker). Con 2 o más por fila, mide también el espacio entre una columna y otra.</p>
        </div>

        {{-- 4. Ajustes finos --}}
        <div x-show="sticker" class="border-t border-stone-100 pt-4">
            <p class="mb-2 font-semibold text-ink">4. Ajustes finos</p>
            <div class="mb-3 grid grid-cols-2 gap-3">
                <label class="text-sm">Posición del rollo
                    <select name="media_align" class="{{ $field }}">
                        @foreach (\App\Models\PrinterSetting::ALIGNS as $key => $text)
                            <option value="{{ $key }}" @selected($v('media_align', 'left') === $key)>{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm">Tamaño de la impresora
                    <select name="head_width" class="{{ $field }}">
                        @foreach (\App\Models\PrinterSetting::HEADS as $key => $text)
                            <option value="{{ $key }}" @selected((int) $v('head_width', 104) === $key)>{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
                <p class="col-span-2 text-xs text-gray-500">Si el sticker sale cortado por un lado en rollos angostos: junta las guías del rollo hacia el centro y elige «Centrado con las guías». El tamaño de la impresora está en su manual o caja (la YHD-420B y la XP-420B son de 4 pulgadas).</p>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <label class="text-sm">Resolución
                    <select name="dpi" class="{{ $field }}">
                        @foreach (\App\Models\PrinterSetting::DPIS as $key => $text)
                            <option value="{{ $key }}" @selected((int) $v('dpi', 203) === $key)>{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-sm">Oscuridad (0 a 15)
                    <input name="density" type="number" min="0" max="15" value="{{ $v('density', 8) }}" class="{{ $field }}">
                </label>
                <label class="text-sm">Velocidad (1 a 6)
                    <input name="speed" type="number" min="1" max="6" value="{{ $v('speed', 4) }}" class="{{ $field }}">
                </label>
                <label class="text-sm">Mover a la derecha (mm)
                    <input name="offset_x" type="number" step="0.5" min="-50" max="50" value="{{ $num($v('offset_x', 0)) }}" class="{{ $field }}">
                </label>
                <label class="text-sm">Mover hacia abajo (mm)
                    <input name="offset_y" type="number" step="0.5" min="-20" max="20" value="{{ $num($v('offset_y', 0)) }}" class="{{ $field }}">
                </label>
                <label class="text-sm sm:col-span-2">Al terminar cada sticker
                    <select name="label_finish" class="{{ $field }}">
                        @foreach (\App\Models\PrinterSetting::FINISHES as $key => $text)
                            <option value="{{ $key }}" @selected($v('label_finish', 'tear') === $key)>{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex items-center gap-2 text-sm sm:pt-6">
                    <input type="checkbox" name="label_rotate" value="1" @checked((bool) $v('label_rotate', false)) class="rounded border-stone-300">
                    Girar (si sale de cabeza)
                </label>
            </div>
            <div class="mt-2 rounded-lg bg-amber-50 p-3 text-xs text-amber-900">
                <p><b>Si el sticker sale en blanco, a medias o pasa de un sticker al siguiente:</b> toca «Calibrar el rollo» (abajo) cada vez que cambies de medida de rollo. La impresora avanza unos stickers, aprende dónde empieza cada uno y se detiene. Revisa que la cara que se raya con la uña vaya hacia el cabezal. Si sigue igual, revisa que el tipo de impresora (TSPL, ZPL o EPL) sea el correcto.</p>
                <p class="mt-1"><b>Para cortar:</b> la impresora tiene que traer cuchilla (cutter); la mayoría de las de escritorio, como la YHD-420B o la XP-420B, no la traen. Sin cuchilla elige «Dejar listo para arrancar»: el sticker avanza hasta el borde dentado para arrancarlo con la mano.</p>
                <p class="mt-1"><b>Si sale corrido:</b> usa «Mover a la derecha / hacia abajo» (números negativos lo mueven al otro lado). <b>Si sale muy claro:</b> sube la oscuridad.</p>
                <p class="mt-1">Las letras internas de TSPL y EPL no tienen tildes: «Edición» sale «Edicion». ZPL sí las imprime.</p>
            </div>
        </div>
    @else
        <input type="hidden" name="language" value="escpos">
    @endif

    {{-- Papel de la ticketera --}}
    <div x-show="ticket" class="border-t border-stone-100 pt-4">
        <p class="mb-2 font-semibold text-ink">{{ $isLabel ? '3' : '2' }}. Papel</p>
        <div class="grid gap-3 sm:grid-cols-3">
            <label class="text-sm">Ancho del rollo
                <select name="paper" x-model="paper" class="{{ $field }}">
                    @foreach (\App\Models\PrinterSetting::PAPERS as $key => $text)
                        <option value="{{ $key }}">{{ $text }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm" x-show="paper === 'custom'">Caracteres por línea
                <input name="columns" type="number" min="20" max="64" value="{{ $v('columns', 48) }}" class="{{ $field }}">
            </label>
            <label class="text-sm" x-show="paper === 'custom'">Puntos de ancho
                <input name="dots" type="number" min="200" max="832" value="{{ $v('dots', 576) }}" class="{{ $field }}">
            </label>
            @unless ($isLabel)
                <label class="text-sm">Largo de hoja del PDF (mm)
                    <input name="pdf_sheet_mm" type="number" min="50" max="3300" value="{{ $v('pdf_sheet_mm', 210) ?: 210 }}" class="{{ $field }}">
                </label>
            @endunless
        </div>
        <p class="mt-1 text-xs text-gray-500" x-show="paper === 'custom'">Ejemplo: rollo de 76 mm → 42 caracteres y 512 puntos; 50 mm → 28 caracteres y 336 puntos.</p>
        @unless ($isLabel)
            <p class="mt-1 text-xs text-gray-500">El largo solo se usa al imprimir el ticket desde el navegador: escribe el segundo número del «Tamaño de papel» de Chrome. Para «80(72.1) x 210 mm» escribe 210.</p>
        @endunless

        <div class="mt-3 grid gap-3 sm:grid-cols-3">
            <label class="text-sm">Tildes y ñ
                <select name="codepage" class="{{ $field }}">
                    @foreach (\App\Models\PrinterSetting::CODEPAGES as $key => $text)
                        <option value="{{ $key }}" @selected($v('codepage', 'cp858') === $key)>{{ $text }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">Corte del papel
                <select name="cut_mode" class="{{ $field }}">
                    @foreach (\App\Models\PrinterSetting::CUTS as $key => $text)
                        <option value="{{ $key }}" @selected($v('cut_mode', 'partial') === $key)>{{ $text }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">Líneas en blanco antes de cortar
                <input name="feed_before_cut" type="number" min="0" max="10" value="{{ $v('feed_before_cut', 3) }}" class="{{ $field }}">
            </label>
            @unless ($isLabel)
                <label class="text-sm">Copias del comprobante
                    <input name="copies" type="number" min="1" max="5" value="{{ $v('copies', 1) }}" class="{{ $field }}">
                </label>
                <label class="flex items-center gap-2 text-sm sm:col-span-2 sm:pt-6">
                    <input type="checkbox" name="auto_print_receipt" value="1" @checked((bool) $v('auto_print_receipt', false)) class="rounded border-stone-300">
                    Imprimir el comprobante automáticamente al cobrar
                </label>
            @endunless
        </div>
        <p class="mt-1 text-xs text-gray-500">Las portátiles Bluetooth no tienen cuchilla: elige «Sin corte».</p>
    </div>

    <div class="flex flex-wrap gap-2 border-t border-stone-100 pt-4">
        <button class="rounded-lg bg-indigo-600 px-5 py-2.5 font-semibold text-white hover:bg-indigo-700">Guardar</button>
        <button type="submit" x-show="connection !== 'browser'" formaction="{{ route('printer.test') }}" formmethod="POST"
                class="rounded-lg border border-stone-300 bg-white px-5 py-2.5 font-medium text-gray-700 hover:bg-stone-50">Imprimir prueba</button>
        @if ($isLabel)
            <button type="submit" x-show="sticker && connection !== 'browser'" formaction="{{ route('printer.calibrate') }}" formmethod="POST"
                    class="rounded-lg border border-amber-400 bg-amber-50 px-5 py-2.5 font-medium text-amber-900 hover:bg-amber-100">Calibrar el rollo</button>
        @endif
    </div>
    <p class="text-xs text-gray-500">«Imprimir prueba» usa lo que ves en el formulario, aunque todavía no hayas guardado.@if ($isLabel) En la impresora de stickers sale una fila de stickers de prueba con su medida.@endif</p>
</form>
