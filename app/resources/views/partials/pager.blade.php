@if ($paginator->hasPages())
    <div class="pagination px-1 pt-4">
        <span class="text-muted">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ Number::format($paginator->total(), locale: 'en') }}</span>
        <span class="flex items-center gap-2">
            @if ($paginator->onFirstPage()) <span class="btn btn-sm opacity-40">‹ Previous</span>
            @else <a class="btn btn-sm no-underline" href="{{ $paginator->previousPageUrl() }}">‹ Previous</a> @endif
            <span class="text-muted">Page {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
            @if ($paginator->hasMorePages()) <a class="btn btn-sm no-underline" href="{{ $paginator->nextPageUrl() }}">Next ›</a>
            @else <span class="btn btn-sm opacity-40">Next ›</span> @endif
        </span>
    </div>
@endif
