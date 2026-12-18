<div>
    <label class="block text-sm font-medium">{{ $label }}
        <input type="file" name="{{ $key }}" accept=".png,.jpg,.jpeg,.webp" class="mt-1 block w-full rounded-lg border border-gray-300 bg-white p-3 text-sm font-normal"></label>
    <p class="mt-1 text-sm text-gray-600">{{ $help }}</p>
    @if ($design[$key])<label class="mt-1 flex items-center gap-2 text-sm text-red-700"><input type="checkbox" name="remove[]" value="{{ $key }}" class="h-5 w-5 rounded border-gray-400">Quitar la que está guardada</label>@endif
</div>
