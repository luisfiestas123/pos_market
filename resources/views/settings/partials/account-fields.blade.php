{{-- $a: cuenta guardada o null si es nueva --}}
<div class="grid gap-3 sm:grid-cols-2" x-data="{ method: @js($a?->method ?? 'yape') }">
    <label class="text-sm">Tipo<select name="method" x-model="method" class="mt-1 w-full rounded-lg border-gray-300 text-base">@foreach (\App\Models\PaymentAccount::METHODS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
    <label class="text-sm">Se usa para<select name="use_for" class="mt-1 w-full rounded-lg border-gray-300 text-base">@foreach (\App\Models\PaymentAccount::USES as $k => $v)<option value="{{ $k }}" @selected(($a?->use_for ?? 'both') === $k)>{{ $v }}</option>@endforeach</select></label>
    <label class="text-sm"><span x-text="method === 'transfer' ? 'Banco y tipo de cuenta' : 'Nombre para reconocerla (opcional)'"></span><input name="label" value="{{ $a?->label }}" maxlength="60" :placeholder="method === 'transfer' ? 'Cuenta BCP Soles' : 'Yape del taller'" class="mt-1 w-full rounded-lg border-gray-300 text-base"></label>
    <label class="text-sm"><span x-text="method === 'transfer' ? 'Número de cuenta' : 'Celular'"></span><input name="number" value="{{ $a?->number }}" maxlength="40" inputmode="numeric" required class="mt-1 w-full rounded-lg border-gray-300 text-base"></label>
    <label x-show="method === 'transfer'" x-cloak class="text-sm">Cuenta interbancaria (CCI)<input name="cci" value="{{ $a?->cci }}" maxlength="30" inputmode="numeric" class="mt-1 w-full rounded-lg border-gray-300 text-base"></label>
    <label class="text-sm">A nombre de<input name="holder" value="{{ $a?->holder }}" maxlength="120" required class="mt-1 w-full rounded-lg border-gray-300 text-base"></label>
</div>
