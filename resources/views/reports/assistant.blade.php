@php
    $suggestions = ['Dame un resumen de hoy',
                    '¿Cuánto vendió cada cajero hoy?',
                    'Prepárame las ventas del mes en Excel',
                    '¿Cómo van las ventas de esta semana comparadas con la pasada?',
                    '¿Cuáles son los 5 productos más vendidos del mes?',
                    '¿Qué clientes compraron más esta semana?',
                    '¿A qué hora vendo más?',
                    '¿Qué productos se están por agotar?',
                    '¿Cómo van mis comprobantes con SUNAT?',];
@endphp
<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Asistente del negocio</h2></x-slot>

    <div class="mx-auto max-w-3xl p-4" x-data="assistant()" x-init="init()">
        @unless ($enabled)
            <div class="mb-4 rounded bg-yellow-100 px-4 py-3 text-yellow-900">
                El asistente aún no está activado.
                @if ($isAdmin)
                    <a href="{{ route('assistant.settings.edit') }}" class="font-semibold underline">Configura el proveedor de IA</a> (cualquier servicio con token de API).
                @else
                    Pide a un administrador que configure el proveedor de IA en Ajustes.
                @endif
            </div>
        @endunless

        <div class="flex h-[72vh] flex-col rounded bg-white shadow">
            {{-- Conversación --}}
            <div x-ref="log" class="flex-1 space-y-3 overflow-y-auto p-4">
                <div x-show="!messages.length" class="space-y-3 text-gray-600">
                    <p class="text-lg font-semibold text-gray-800">¿Qué quieres saber de tu negocio?</p>
                    <p class="text-sm">{{ config('casamarket.orders_enabled') ? 'Pregúntame por pedidos, stock, ventas, clientes, deudas, gastos o ganancias.' : 'Pregúntame por tus ventas, clientes, productos, stock o por lo que vendió cada cajero.' }} También puedo prepararte un informe en Excel, Word o PDF. Puedes escribir o hablar con el micrófono 🎙️.</p>
                    <div class="flex flex-wrap gap-2">
                        <template x-for="s in suggestions" :key="s">
                            <button type="button" @click="send(s)" class="rounded-full border px-3 py-1 text-sm hover:bg-gray-50" x-text="s"></button>
                        </template>
                    </div>
                </div>

                <template x-for="(m, i) in messages" :key="i">
                    <div :class="m.role === 'user' ? 'flex justify-end' : 'flex justify-start'">
                        <div :class="m.role === 'user' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-900'" class="max-w-[85%] rounded-lg px-3 py-2">
                            <p class="whitespace-pre-wrap text-sm" x-text="m.text"></p>

                            {{-- Documentos generados por el asistente --}}
                            <template x-for="d in (m.downloads || [])" :key="d.url">
                                <a :href="d.url" class="mt-2 flex items-center gap-2 rounded bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-700">
                                    <span>📎 Descargar</span><span class="truncate font-normal" x-text="d.name"></span>
                                </a>
                            </template>
                            <p x-show="(m.downloads || []).length" class="mt-1 text-xs text-gray-500">El enlace vence en 10 minutos.</p>

                            <div x-show="m.role === 'assistant'" class="mt-1 flex items-center gap-2 text-xs text-gray-500">
                                <button type="button" x-show="ttsOk" @click="say(m.text)" title="Escuchar">🔊 Escuchar</button>
                                <span x-show="m.tools && m.tools.length" x-text="'· consultó: ' + (m.tools || []).map(t => toolNames[t] || t).join(', ')"></span>
                            </div>
                        </div>
                    </div>
                </template>

                <div x-show="busy" class="text-sm text-gray-500">Consultando los datos de tu negocio…</div>
            </div>

            {{-- Entrada --}}
            <div class="border-t p-3">
                <p x-show="error" x-cloak class="mb-2 rounded bg-red-100 px-3 py-1 text-sm text-red-800" x-text="error"></p>

                <form class="flex items-center gap-2" @submit.prevent="send()">
                    <button type="button" @click="toggleMic()" x-show="sttOk"
                            :class="listening ? 'animate-pulse bg-red-600 text-white' : 'bg-gray-100'"
                            class="rounded-full px-3 py-2 text-lg" :title="listening ? 'Detener' : 'Hablar'" x-text="listening ? '⏹' : '🎙️'"></button>
                    <input x-model="input" :placeholder="listening ? 'Te escucho…' : 'Escribe tu pregunta…'" maxlength="600"
                           class="flex-1 rounded border-gray-300" :disabled="busy">
                    <button class="rounded bg-indigo-600 px-4 py-2 text-white disabled:opacity-50" :disabled="busy || !input.trim()">Enviar</button>
                </form>

                <div class="mt-2 flex flex-wrap items-center gap-4 text-sm text-gray-600">
                    <label class="flex items-center gap-1" x-show="ttsOk"><input type="checkbox" x-model="speak" @change="savePrefs()"> Leer respuestas en voz alta</label>
                    <label class="flex items-center gap-1" x-show="sttOk"><input type="checkbox" x-model="autoSend" @change="savePrefs()"> Enviar al terminar de hablar</label>
                    <button type="button" x-show="speaking" @click="stopSpeaking()" class="text-red-600">⏹ Detener voz</button>
                    <button type="button" x-show="messages.length" @click="messages = []; stopSpeaking()" class="ml-auto text-gray-500">Nueva conversación</button>
                </div>
                <p x-show="!sttOk" class="mt-1 text-xs text-gray-500">Tu navegador no permite dictado por voz; usa Chrome, Edge o Safari para hablar con el asistente.</p>
                <p x-show="sttOk && micWarn" x-text="micWarn" class="mt-1 text-xs text-amber-700"></p>
            </div>
        </div>

        <p class="mt-3 text-xs text-gray-500">
            El asistente solo lee datos de tu sucursal y no modifica nada. Para responder, se envían a la IA cifras resumidas
            (ventas, productos, clientes con DNI/RUC parcialmente oculto, y el nombre y rol del personal que registró las ventas).
            Los documentos que genera se arman en tu servidor con datos reales; verifica las cifras importantes en los reportes.
        </p>
    </div>

    <script>
        function assistant() {
            return {
                messages: [], input: '', busy: false, error: '',
                listening: false, speaking: false, sttOk: false, ttsOk: false,
                speak: true, autoSend: true, heardFinal: false, recog: null, voice: null,
                micWarn: '', micTimer: null, gotText: false, manualStop: false,
                suggestions: @js(config('casamarket.orders_enabled') ? [
                    '¿Cómo va el negocio?', '¿Qué pedidos tengo que entregar esta semana?', '¿Quién me debe y cuánto?', '¿Cuánto cobré y cuánto gasté este mes?',
                    '¿Qué falta fabricar?', '¿Cuánto stock tengo y cuánto vale?', '¿Cuáles son mis mejores clientes del mes?', 'Prepárame el inventario en Excel',
                ] : $suggestions),
                toolNames: {
                    sales_summary: 'ventas', compare_periods: 'comparación', top_products: 'productos', top_customers: 'clientes',
                    sales_by_user: 'ventas por usuario', users_list: 'usuarios', export_report: 'documento',
                    payment_methods: 'medios de pago', sales_by_hour: 'horarios', low_stock: 'stock', sunat_status: 'SUNAT', cash_status: 'caja',
                },

                init() {
                    try {
                        const p = JSON.parse(localStorage.getItem('assistant_prefs') || '{}');
                        if (typeof p.speak === 'boolean') this.speak = p.speak;
                        if (typeof p.autoSend === 'boolean') this.autoSend = p.autoSend;
                    } catch (e) {}

                    // Dictado por voz (Web Speech API)
                    const SR = window.SpeechRecognition || window.webkitSpeechRecognition;
                    if (SR) {
                        const noText = 'No recibí texto del dictado. Habla cerca del micrófono; si usas Opera u otro navegador sin dictado, prueba con Chrome o Edge, o escribe tu pregunta.';
                        const r = new SR();
                        r.lang = 'es-PE'; r.interimResults = true; r.continuous = false; r.maxAlternatives = 1;

                        r.onstart = () => {
                            this.gotText = false; this.manualStop = false;
                            clearTimeout(this.micTimer);
                            // Si en 8 segundos no llega nada, el navegador probablemente no transcribe: se avisa en vez de quedarse mudo
                            this.micTimer = setTimeout(() => {
                                if (this.listening && !this.gotText) {
                                    this.error = noText;
                                    try { this.recog.stop(); } catch (e) {}
                                }
                            }, 8000);
                        };
                        r.onresult = (e) => {
                            this.gotText = true;
                            clearTimeout(this.micTimer);
                            let t = '';
                            for (let i = e.resultIndex; i < e.results.length; i++) {
                                t += e.results[i][0].transcript;
                                if (e.results[i].isFinal) this.heardFinal = true;
                            }
                            this.input = t;
                        };
                        r.onend = () => {
                            clearTimeout(this.micTimer);
                            this.listening = false;
                            if (!this.gotText && !this.error && !this.manualStop) this.error = noText;
                            if (this.heardFinal && this.autoSend && this.input.trim()) this.send();
                            this.heardFinal = false; this.manualStop = false;
                        };
                        r.onerror = (e) => {
                            clearTimeout(this.micTimer);
                            this.listening = false;
                            if (e.error === 'aborted') return;
                            const msgs = {
                                'not-allowed': 'Permite el acceso al micrófono en tu navegador (se requiere HTTPS o localhost).',
                                'service-not-allowed': 'Permite el acceso al micrófono en tu navegador (se requiere HTTPS o localhost).',
                                'no-speech': 'No te escuché, inténtalo otra vez.',
                                'audio-capture': 'No encuentro un micrófono conectado.',
                                'network': 'El dictado necesita internet y un navegador compatible. Usa Chrome o Edge, o escribe tu pregunta.',
                                'language-not-supported': 'Tu navegador no admite dictado en español. Escribe tu pregunta.',
                            };
                            this.error = msgs[e.error] || ('No pude usar el micrófono (' + e.error + '). Prueba con Chrome o Edge, o escribe tu pregunta.');
                        };
                        this.recog = r; this.sttOk = true;

                        // Opera expone la API pero suele no transcribir
                        if (/OPR\/|Opera/.test(navigator.userAgent)) {
                            this.micWarn = 'Estás usando Opera: el dictado por voz puede no funcionar. Si el micrófono no transcribe, abre el asistente en Chrome o Edge, o escribe tu pregunta.';
                        }
                    }

                    // Voz de respuesta (Speech Synthesis)
                    this.ttsOk = 'speechSynthesis' in window;
                    if (this.ttsOk) {
                        this.pickVoice();
                        speechSynthesis.onvoiceschanged = () => this.pickVoice();
                    }
                },

                savePrefs() { try { localStorage.setItem('assistant_prefs', JSON.stringify({ speak: this.speak, autoSend: this.autoSend })); } catch (e) {} },

                pickVoice() {
                    const v = speechSynthesis.getVoices();
                    this.voice = v.find(x => x.lang === 'es-PE') || v.find(x => x.lang === 'es-MX') || v.find(x => x.lang === 'es-US')
                        || v.find(x => x.lang.toLowerCase().startsWith('es')) || null;
                },

                toggleMic() {
                    if (this.listening) { this.manualStop = true; this.recog.stop(); return; }
                    this.stopSpeaking(); this.error = ''; this.input = ''; this.heardFinal = false;
                    try { this.recog.start(); this.listening = true; } catch (e) {}
                },

                // Convierte el texto a algo que suene natural al leerlo
                clean(t) {
                    return t
                        .replace(/S\/\s?([\d.,]+)/g, (_, n) => {
                            const [ent, dec] = n.replace(/,/g, '').split('.');
                            return dec && parseInt(dec) > 0 ? `${ent} soles con ${dec.padEnd(2, '0').slice(0, 2)} céntimos` : `${ent} soles`;
                        })
                        .replace(/[*_`#>|~]/g, '').replace(/^\s*[-•]\s+/gm, '').replace(/\s+/g, ' ').trim();
                },

                say(text) {
                    if (!this.ttsOk) return;
                    speechSynthesis.cancel();
                    const parts = (this.clean(text).match(/[^.!?\n]+[.!?]*/g) || []).reduce((acc, s) => {
                        const last = acc[acc.length - 1];
                        last && (last + s).length < 180 ? acc[acc.length - 1] = last + s : acc.push(s);
                        return acc;
                    }, []);
                    if (!parts.length) return;
                    parts.forEach((p, i) => {
                        const u = new SpeechSynthesisUtterance(p.trim());
                        u.lang = this.voice ? this.voice.lang : 'es-PE';
                        if (this.voice) u.voice = this.voice;
                        u.rate = 1;
                        if (i === parts.length - 1) { u.onend = () => this.speaking = false; u.onerror = () => this.speaking = false; }
                        speechSynthesis.speak(u);
                    });
                    this.speaking = true;
                },

                stopSpeaking() { if (this.ttsOk) speechSynthesis.cancel(); this.speaking = false; },

                // iOS/Safari solo habla si la voz se activa dentro de un gesto del usuario
                unlockSpeech() { if (this.ttsOk && this.speak) speechSynthesis.speak(new SpeechSynthesisUtterance('')); },

                scroll() { this.$nextTick(() => { this.$refs.log.scrollTop = this.$refs.log.scrollHeight; }); },

                async send(text) {
                    text = (text ?? this.input).trim();
                    if (!text || this.busy) return;

                    this.unlockSpeech(); this.stopSpeaking();
                    if (this.listening) { this.manualStop = true; try { this.recog.stop(); } catch (e) {} }
                    this.error = ''; this.input = ''; this.busy = true;
                    const history = this.messages.slice(-6).map(m => ({ role: m.role, content: m.text }));
                    this.messages.push({ role: 'user', text });
                    this.scroll();

                    try {
                        const r = await fetch(`{{ route('assistant.ask') }}`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                            body: JSON.stringify({ message: text, history, voice: this.speak && this.ttsOk }),
                        });
                        const data = await r.json();
                        if (!r.ok) {
                            this.error = data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'No pude responder.');
                            return;
                        }

                        // El servidor agrega un marcador [[descarga|nombre|url]] por cada documento generado: se muestra como botón
                        const downloads = [];
                        const reply = String(data.reply).replace(/\n?\[\[descarga\|([^|\]]+)\|([^\]]+)\]\]/g, (_, name, url) => {
                            downloads.push({ name, url });
                            return '';
                        }).trim();

                        this.messages.push({ role: 'assistant', text: reply, tools: data.tools || [], downloads });
                        if (this.speak) this.say(reply);
                    } catch (e) {
                        this.error = 'Error de conexión. Intenta nuevamente.';
                    } finally {
                        this.busy = false; this.scroll();
                    }
                },
            };
        }
    </script>
</x-app-layout>