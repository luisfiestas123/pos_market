<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Registrar ingreso al taller</h2></x-slot>
    <div class="mx-auto max-w-3xl p-4">
        @include('partials.flash')
        <form method="POST" action="{{ route('intakes.store') }}" enctype="multipart/form-data" class="space-y-4" x-data="intakeForm()" @submit="check($event)" @photos-busy="photosBusy = $event.detail">
            @csrf <input type="hidden" name="token" value="{{ $token }}"><input type="hidden" name="kind" :value="kind">

            <section class="space-y-3 rounded-xl bg-white p-4 shadow">
                @if ($order)
                    <input type="hidden" name="order_id" value="{{ $order->id }}">
                    <p class="font-semibold">{{ $order->customer->name }} <span class="font-normal text-gray-600">· Pedido {{ $order->number }}</span></p>
                @else
                    <h3 class="font-semibold">¿De quién es?</h3>
                    <input type="hidden" name="customer_id" :value="customer ? customer.id : ''">
                    <div x-show="customer" x-cloak class="flex items-center justify-between gap-2 rounded-lg bg-gray-50 p-3"><b class="min-w-0 truncate" x-text="customer ? customer.name : ''"></b><button type="button" @click="customer = null" class="text-sm underline">Cambiar</button></div>
                    <div x-show="!customer" class="space-y-2">
                        <input name="new_customer_name" x-model="name" @input.debounce.300ms="find()" @keydown.enter.prevent :disabled="!!customer" maxlength="255" autocomplete="off" placeholder="Nombre del cliente" aria-label="Nombre del cliente" class="w-full rounded-lg border-gray-300 py-3">
                        <div x-show="found.length" x-cloak class="rounded-lg bg-gray-50 p-3"><p class="mb-2 text-sm">Ya registrados. Tócalo si es uno de estos:</p>
                            <div class="flex flex-wrap gap-2"><template x-for="c in found" :key="c.id"><button type="button" @click="customer = c; found = []" class="rounded-lg border border-gray-400 bg-white px-4 py-3 text-left" x-text="c.name + (c.doc_number ? ' · ' + c.doc_number : '')"></button></template></div></div>
                        <input name="new_customer_phone" x-show="name.trim().length > 1" x-cloak :disabled="!!customer" value="{{ old('new_customer_phone') }}" type="tel" maxlength="20" placeholder="Celular, si es cliente nuevo" aria-label="Celular" class="w-full rounded-lg border-gray-300 py-3">
                    </div>
                @endif
            </section>

            <section class="space-y-3 rounded-xl bg-white p-4 shadow">
                <div class="grid grid-cols-2 gap-2">
                    @foreach (['bike' => 'Dejó la moto', 'parts' => 'Dejó solo piezas'] as $key => $label)
                        <button type="button" @click="kind = '{{ $key }}'" :aria-pressed="kind === '{{ $key }}'" :class="kind === '{{ $key }}' ? 'border-ink bg-ink text-white' : 'border-gray-300 bg-white'" class="rounded-xl border py-3 font-semibold">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="text-sm sm:col-span-2"><span x-text="kind === 'bike' ? '¿Qué moto es?' : '¿De qué moto son? (opcional)'"></span><input name="bike" value="{{ old('bike', $order?->bike) }}" :required="kind === 'bike'" maxlength="100" placeholder="Yamaha R1 2015 azul" class="mt-1 w-full rounded-lg border-gray-300 py-3 text-base"></label>
                    <label class="text-sm">Placa (opcional)<input name="plate" value="{{ old('plate', $order?->bike_plate) }}" maxlength="15" class="mt-1 w-full rounded-lg border-gray-300 py-3 text-base uppercase"></label>
                </div>
            </section>

            <section class="rounded-xl bg-white p-4 shadow">
                <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="font-semibold" x-text="kind === 'bike' ? '¿Con qué llegó?' : '¿Qué piezas dejó?'"></h3>
                    <span class="text-sm" :class="left() ? 'text-amber-800' : 'text-green-700'" x-show="rows().length" x-text="left() ? `Faltan marcar ${left()}` : 'Todo marcado'"></span></div>
                <button type="button" x-show="kind === 'bike' && left()" @click="rows().forEach(r => { if (!r.state) r.state = 'yes'; })" class="mt-2 w-full rounded-xl border border-green-600 py-3 font-medium text-green-800">Trae todo lo que falta marcar</button>
                <ul class="mt-2 divide-y">
                    <template x-for="(r, i) in rows()" :key="r.uid">
                        <li class="space-y-2 py-3" :class="error && !r.state ? 'bg-amber-50' : ''">
                            <div class="flex items-center gap-2">
                                <input type="hidden" :name="`items[${i}][name]`" :value="r.name"><input type="hidden" :name="`items[${i}][state]`" :value="r.state">
                                <b class="min-w-0 flex-1 font-medium" x-text="r.name"></b>
                                <button type="button" @click="r.state = 'yes'" :aria-pressed="r.state === 'yes'" :class="r.state === 'yes' ? 'border-green-600 bg-green-600 text-white' : 'border-gray-300 bg-white'" class="rounded-lg border px-4 py-2">Sí</button>
                                <button type="button" x-show="r.fixed" @click="r.state = 'no'" :aria-pressed="r.state === 'no'" :class="r.state === 'no' ? 'border-red-700 bg-red-700 text-white' : 'border-gray-300 bg-white'" class="rounded-lg border px-3 py-2">No trae</button>
                                <button type="button" x-show="!r.fixed" @click="rows().splice(i, 1)" class="h-10 w-9 text-red-700" aria-label="Quitar">✕</button>
                            </div>
                            <div x-show="r.state === 'yes'" class="flex flex-wrap items-center gap-2">
                                <label class="flex items-center gap-1 text-sm">Cant.<input type="number" inputmode="numeric" min="1" max="999" :name="`items[${i}][quantity]`" x-model="r.qty" :disabled="r.state !== 'yes'" class="w-16 rounded-lg border-gray-300 text-center text-base"></label>
                                <select :name="`items[${i}][condition]`" x-model="r.condition" :disabled="r.state !== 'yes'" aria-label="Estado" class="rounded-lg border-gray-300 text-base" :class="r.condition !== 'ok' ? 'bg-amber-50' : ''">@foreach (\App\Models\WorkshopIntakeItem::CONDITIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
                                <input :name="`items[${i}][notes]`" x-model="r.notes" maxlength="150" placeholder="Detalle: lado izquierdo, marca…" aria-label="Detalle" class="min-w-0 flex-1 basis-40 rounded-lg border-gray-300 text-base">
                            </div>
                        </li>
                    </template>
                </ul>
                <div class="mt-3 space-y-2 border-t pt-3">
                    <p class="text-sm font-medium">Agregar otra cosa</p>
                    <div class="flex gap-2"><input x-model="extra" @keydown.enter.prevent="add(extra)" maxlength="80" placeholder="Ej.: maletero, alarma, pernos" aria-label="Otra pieza o accesorio" class="min-w-0 flex-1 rounded-lg border-gray-300 py-3"><button type="button" @click="add(extra)" class="rounded-lg bg-ink px-4 text-white">Agregar</button></div>
                    <div class="flex flex-wrap gap-2"><template x-for="s in chips()" :key="s"><button type="button" @click="add(s)" class="rounded-full border border-gray-400 px-4 py-2 text-sm" x-text="'+ ' + s"></button></template></div>
                </div>
            </section>

            <section class="space-y-3 rounded-xl bg-white p-4 shadow">
                <h3 class="font-semibold">Fotos y observaciones</h3>
                @include('intakes.partials.photos', ['max' => \App\Models\WorkshopIntake::MAX_PHOTOS])
                <label class="block text-sm">Golpes, rayones o lo que pidió el cliente<textarea name="notes" rows="3" maxlength="1000" class="mt-1 w-full rounded-lg border-gray-300 text-base">{{ old('notes', $order?->bike_notes) }}</textarea></label>
            </section>

            <p x-show="error" x-cloak class="rounded-lg bg-red-100 px-4 py-3 text-red-800" x-text="error" role="alert"></p>
            <button :disabled="busy || photosBusy" class="w-full rounded-xl bg-green-600 py-4 text-lg font-semibold text-white disabled:opacity-50" x-text="busy ? 'Guardando…' : (photosBusy ? 'Preparando fotos…' : 'Registrar ingreso')">Registrar ingreso</button>
        </form>
    </div>
    <script>
        function intakeForm() {
            const checklist = @js($checklist), old = @js($rows), oldKind = @js($kind), known = checklist.map(c => c.name.toLowerCase());
            let uid = 0;
            const row = (name, qty, fixed, state = '', condition = 'ok', notes = '') => ({ uid: uid++, name, qty, fixed, state, condition, notes });
            const lists = { bike: checklist.map(c => row(c.name, c.quantity, true)), parts: [] };
            if (old) lists[oldKind] = old.map(r => row(r.name, r.qty, oldKind === 'bike' && known.includes(r.name.toLowerCase()), r.state, r.condition || 'ok', r.notes));
            return {
                kind: oldKind, lists, customer: @js($customer), name: @js((string) old('new_customer_name', '')), found: [], term: '',
                suggestions: @js($suggestions), extra: '', error: '', busy: false, photosBusy: false, fixedCustomer: @js($order !== null),
                rows() { return this.lists[this.kind]; },
                left() { return this.rows().filter(r => !r.state).length; },
                has(name) { return this.rows().some(r => r.name.toLowerCase() === name.trim().toLowerCase()); },
                chips() { return this.suggestions.concat(this.kind === 'parts' ? checklist.map(c => c.name) : []).filter(s => !this.has(s)).slice(0, 16); },
                add(name) {
                    name = name.trim();
                    if (!name) return;
                    if (this.has(name)) { this.error = `«${name}» ya está en la lista: cambia su cantidad.`; return; }
                    const usual = checklist.find(c => c.name.toLowerCase() === name.toLowerCase());
                    this.rows().push(row(name, usual ? usual.quantity : 1, false, 'yes'));
                    this.extra = ''; this.error = '';
                },
                async find() {
                    const term = this.term = this.name.trim();
                    if (term.length < 2) { this.found = []; return; }
                    try {
                        const r = await fetch(@js(route('pos.customers')) + '?q=' + encodeURIComponent(term), { headers: { Accept: 'application/json' } });
                        const data = r.ok ? await r.json() : [];
                        if (term === this.term && !this.customer) this.found = data;
                    } catch (e) { this.found = []; }
                },
                check(e) {
                    const stop = m => { e.preventDefault(); this.error = m; };
                    if (this.busy || this.photosBusy) return e.preventDefault();
                    if (!this.fixedCustomer && !this.customer && !this.name.trim()) return stop('Escribe de quién es.');
                    if (this.extra.trim()) return stop(`Escribiste «${this.extra.trim()}» pero no tocaste «Agregar».`);
                    if (!this.rows().length) return stop('Anota al menos una pieza.');
                    if (this.left()) return stop(`Marca «Sí» o «No trae» en: ${this.rows().filter(r => !r.state).map(r => r.name).join(', ')}.`);
                    this.error = ''; this.busy = true;
                },
            };
        }
        window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
    </script>
</x-app-layout>
