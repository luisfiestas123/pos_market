{{-- $options y $selected: efectivo, cada cuenta y los demás medios --}}
@php($old = old('account_id') ? 'acc:'.old('account_id') : old('method'))
@foreach ($options as $o)<option value="{{ $o['value'] }}" @selected(($old ?? $selected) === $o['value'])>{{ $o['label'] }}</option>@endforeach
