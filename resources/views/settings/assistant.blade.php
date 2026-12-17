<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Asistente IA · proveedor y modelo</h2></x-slot>

    <div class="mx-auto max-w-3xl p-4" x-data="aiSettings(@js($presets), @js(old('preset', $setting->preset)))">
        @include('partials.flash')
        @if ($usingEnv)
            <div class="mb-4 rounded bg-blue-100 px-4 py-2 text-sm text-blue-900">
                Hoy el asistente usa la configuración del archivo <code>.env</code>. Lo que guardes aquí tendrá prioridad.
            </div>
        @endif

        <form x-ref="form" method="POST" action="{{ route('assistant.settings.update') }}" class="space-y-6">
            @csrf @method('PUT')

            <section class="grid gap-4 rounded bg-white p-6 shadow sm:grid-cols-2">
                <label class="sm:col-span-2">Proveedor (atajo)
                    <select name="preset" x-model="preset" @change="applyPreset()" class="mt-1 w-full rounded border-gray-300">
                        @foreach ($presets as $key => $p)<option value="{{ $key }}">{{ $p['label'] }}</option>@endforeach
                    </select>
                    <span class="text-xs text-gray-500">Solo rellena la URL y el tipo de API; puedes editarlos. Verifica la URL en la documentación de tu proveedor.</span>
                </label>

                <label>Tipo de API
                    <select name="driver" x-model="driver" class="mt-1 w-full rounded border-gray-300">
                        <option value="openai_compatible">Compatible con OpenAI (/chat/completions)</option>
                        <option value="anthropic">Anthropic (/messages)</option>
                    </select>
                    <span x-show="driver === 'anthropic' && preset !== 'anthropic'" x-cloak class="mt-1 block text-sm text-amber-800">Para este proveedor elige «Compatible con OpenAI».</span>
                </label>
                <label>URL base de la API
                    <input name="base_url" x-model="baseUrl" placeholder="https://…/v1" class="mt-1 w-full rounded border-gray-300" required>
                </label>

                <label>Modelo
                    <input name="model" value="{{ old('model', $setting->model) }}" placeholder="Nombre exacto según tu proveedor" class="mt-1 w-full rounded border-gray-300" required>
                </label>
                <label>Token / API key
                    <span class="text-xs text-gray-500">{{ $hasKey ? '(guardado; escribe para reemplazarlo)' : '(opcional en modelos locales)' }}</span>
                    <input type="password" name="api_key" autocomplete="new-password" class="mt-1 w-full rounded border-gray-300">
                </label>
                @if ($hasKey)
                    <label class="flex items-center gap-2 text-sm sm:col-span-2"><input type="checkbox" name="clear_api_key" value="1"> Borrar el token guardado</label>
                @endif
            </section>

            <details class="rounded bg-white p-6 shadow" {{ $errors->hasAny(['max_tokens', 'temperature', 'max_tokens_param', 'extra_headers']) ? 'open' : '' }}>
                <summary class="cursor-pointer font-semibold">Opciones avanzadas</summary>
                <div class="mt-4 grid gap-4 sm:grid-cols-3">
                    <label>Máx. tokens de respuesta<input type="number" name="max_tokens" value="{{ old('max_tokens', $setting->max_tokens) }}" class="mt-1 w-full rounded border-gray-300" required></label>
                    <label>Temperatura (opcional)<input type="number" step="0.01" min="0" max="2" name="temperature" value="{{ old('temperature', $setting->temperature) }}" class="mt-1 w-full rounded border-gray-300"></label>
                    <label>Parámetro de límite
                        <select name="max_tokens_param" class="mt-1 w-full rounded border-gray-300">
                            @foreach (['max_tokens' => 'max_tokens', 'max_completion_tokens' => 'max_completion_tokens (modelos nuevos de OpenAI)', 'none' => 'No enviar'] as $k => $v)
                                <option value="{{ $k }}" @selected(old('max_tokens_param', $setting->max_tokens_param) === $k)>{{ $v }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="sm:col-span-3">Cabeceras adicionales (una por línea, "Nombre: valor")
                        <textarea name="extra_headers" rows="2" placeholder="HTTP-Referer: https://mitienda.pe" class="mt-1 w-full rounded border-gray-300 font-mono text-sm">{{ old('extra_headers', collect($setting->extra_headers ?? [])->map(fn ($v, $k) => "$k: $v")->implode("\n")) }}</textarea>
                    </label>
                </div>
            </details>

            <section class="rounded bg-white p-6 shadow">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="share_customer_names" value="1" class="mt-1" @checked(old('share_customer_names', $setting->share_customer_names))>
                    <span>Enviar nombres de clientes a la IA <span class="block text-xs text-gray-500">Si lo desactivas, la IA solo ve "Cliente 123". Con un modelo local los datos no salen de tu servidor.</span></span>
                </label>
            </section>

            <div class="flex flex-wrap items-center gap-3">
                <button class="rounded bg-indigo-600 px-6 py-2 text-white">Guardar</button>
                <button type="button" @click="runTest()" :disabled="testing" class="rounded bg-gray-800 px-4 py-2 text-white disabled:opacity-50" x-text="testing ? 'Probando…' : 'Probar conexión'"></button>
            </div>

            <div x-show="result" x-cloak class="rounded px-4 py-3 text-sm" :class="result && result.ok ? (result.tools_supported ? 'bg-green-100 text-green-900' : 'bg-yellow-100 text-yellow-900') : 'bg-red-100 text-red-900'">
                <p x-text="result && result.message"></p>
                <p x-show="result && result.latency_ms" class="mt-1 text-xs" x-text="result ? `Respuesta en ${result.latency_ms} ms` : ''"></p>
            </div>
        </form>

        <p class="mt-4 text-xs text-gray-500">
            El token se guarda cifrado y nunca se vuelve a mostrar. Compatible con cualquier proveedor que ofrezca una API con token y un modelo con
            "tool calling"; también modelos propios (Ollama, LM Studio, vLLM) apuntando a su URL.
        </p>
    </div>

    <script>
        function aiSettings(presets, current) {
            return {
                presets, preset: current, driver: @js(old('driver', $setting->driver)), baseUrl: @js(old('base_url', $setting->base_url)),
                testing: false, result: null,
                applyPreset() {
                    const p = this.presets[this.preset];
                    if (!p) return;
                    this.driver = p.driver;
                    if (p.base_url) this.baseUrl = p.base_url;
                },
                async runTest() {
                    this.testing = true; this.result = null;
                    const fd = new FormData(this.$refs.form);
                    fd.delete('_method');
                    try {
                        const r = await fetch(`{{ route('assistant.settings.test') }}`, {
                            method: 'POST', body: fd,
                            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                        });
                        const data = await r.json();
                        this.result = r.ok ? data : { ok: false, message: data.errors ? Object.values(data.errors).flat()[0] : (data.message || 'Revisa los datos del formulario.') };
                    } catch (e) {
                        this.result = { ok: false, message: 'No se pudo completar la prueba.' };
                    } finally { this.testing = false; }
                },
            };
        }
    </script>
</x-app-layout>
