@if (session('status'))
    <div class="mb-4 rounded bg-green-100 px-4 py-2 text-green-800">{{ session('status') }}</div>
@endif
@if ($errors->any())
    <div class="mb-4 rounded bg-red-100 px-4 py-2 text-red-800">
        <ul class="list-disc pl-4">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif
