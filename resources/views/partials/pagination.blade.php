{{-- Paginación de todas las listas: en el celular solo «Anterior» y «Siguiente», en pantallas grandes también los números --}}
@if ($paginator->hasPages())
    @php($btn = 'rounded-lg border px-4 py-3 text-sm font-medium')
    <nav class="mt-4 space-y-2" aria-label="Páginas">
        <p class="text-center text-sm text-gray-600">Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }} · {{ number_format($paginator->total()) }} en total</p>
        <div class="flex items-center justify-between gap-2">
            @if ($paginator->onFirstPage())
                <span class="{{ $btn }} border-gray-200 text-gray-400" aria-disabled="true">‹ Anterior</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $btn }} border-gray-300 bg-white">‹ Anterior</a>
            @endif
            <div class="hidden flex-wrap justify-center gap-1 sm:flex">
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span class="px-2 py-2 text-gray-500">…</span>
                    @else
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span aria-current="page" class="min-w-[2.5rem] rounded-lg bg-ink px-3 py-2 text-center text-sm font-semibold text-white">{{ $page }}</span>
                            @else
                                <a href="{{ $url }}" class="min-w-[2.5rem] rounded-lg border border-gray-300 bg-white px-3 py-2 text-center text-sm" aria-label="Página {{ $page }}">{{ $page }}</a>
                            @endif
                        @endforeach
                    @endif
                @endforeach
            </div>
            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $btn }} border-gray-300 bg-white">Siguiente ›</a>
            @else
                <span class="{{ $btn }} border-gray-200 text-gray-400" aria-disabled="true">Siguiente ›</span>
            @endif
        </div>
    </nav>
@endif
