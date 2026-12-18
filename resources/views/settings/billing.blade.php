<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Cobros y mensajes</h2></x-slot>
    <div class="mx-auto max-w-3xl space-y-6 p-4">
        @include('partials.flash')

        <section class="space-y-3">
            <h3 class="text-lg font-semibold">Cuentas donde te pagan</h3>
            <p class="text-sm text-gray-600">Salen en los mensajes de WhatsApp y al registrar un pago. Revisa bien cada número: ahí llegará el dinero de tus clientes.</p>
            @foreach ($accounts as $a)
                <details class="rounded-xl bg-white p-4 shadow {{ $a->is_active ? '' : 'opacity-70' }}">
                    <summary class="cursor-pointer"><b>{{ $a->name }}</b> · {{ $a->number }}<span class="block text-sm text-gray-600">{{ $a->holder }} · {{ \App\Models\PaymentAccount::USES[$a->use_for] }}{{ $a->is_active ? '' : ' · Sin usar' }}</span></summary>
                    <form method="POST" action="{{ route('billing.accounts.update', $a) }}" class="mt-4 space-y-3 border-t pt-4">
                        @csrf @method('PUT')
                        @include('settings.partials.account-fields', ['a' => $a])
                        <label class="flex items-center gap-2"><input type="checkbox" name="is_active" value="1" @checked($a->is_active) class="h-5 w-5 rounded border-gray-400">En uso</label>
                        <button class="w-full rounded-xl bg-green-600 py-3 font-semibold text-white">Guardar cambios</button>
                        <p class="text-xs text-gray-600">Último cambio: {{ $a->updated_at->format('d/m/Y H:i') }}{{ $a->editor ? ' por '.$a->editor->name : '' }}</p>
                    </form>
                    <form method="POST" action="{{ route('billing.accounts.destroy', $a) }}" class="mt-2" onsubmit="return confirm('¿Eliminar esta cuenta?')">@csrf @method('DELETE')<button class="text-sm text-red-700 underline">Eliminar</button></form>
                </details>
            @endforeach
            <details class="rounded-xl border border-dashed border-gray-500 bg-white p-4" @if ($accounts->isEmpty()) open @endif>
                <summary class="cursor-pointer font-semibold">+ Agregar cuenta</summary>
                <form method="POST" action="{{ route('billing.accounts.store') }}" class="mt-4 space-y-3">
                    @csrf
                    @include('settings.partials.account-fields', ['a' => null])
                    <button class="w-full rounded-xl bg-green-600 py-3 font-semibold text-white">Agregar cuenta</button>
                </form>
            </details>
        </section>

        <section class="space-y-3 rounded-xl bg-white p-4 shadow">
            <h3 class="text-lg font-semibold">Mensajes de WhatsApp</h3>
            <p class="text-sm text-gray-600">Lo que va entre llaves se llena solo con los datos de cada pedido. Si un dato no existe, esa línea no se envía. Para negrita, escribe el texto entre *asteriscos*.</p>
            <details class="rounded-lg bg-gray-50 p-3 text-sm">
                <summary class="cursor-pointer font-medium">Ver los datos que puedes usar</summary>
                <dl class="mt-2 space-y-1">@foreach (\App\Services\OrderMessages::PLACEHOLDERS as $k => $v)<div class="flex gap-2"><dt class="w-40 flex-none font-mono">{{ $k }}</dt><dd class="text-gray-700">{{ $v }}</dd></div>@endforeach</dl>
            </details>
            <form method="POST" action="{{ route('billing.messages') }}" class="space-y-4">
                @csrf @method('PUT')
                @foreach (\App\Services\OrderMessages::LABELS as $key => $label)
                    <label class="block font-medium">{{ $label }}<textarea name="messages[{{ $key }}]" rows="{{ min(12, substr_count($templates[$key], "\n") + 2) }}" maxlength="1500" class="mt-1 w-full rounded-lg border-gray-300 text-sm font-normal">{{ old("messages.{$key}", $templates[$key]) }}</textarea></label>
                @endforeach
                <p class="text-sm text-gray-600">Para volver al texto original, borra todo el recuadro y guarda.</p>
                <button class="w-full rounded-xl bg-green-600 py-3 font-semibold text-white">Guardar mensajes</button>
            </form>
        </section>
    </div>
</x-app-layout>
