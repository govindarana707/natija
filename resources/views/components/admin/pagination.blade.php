@props(['paginator'])
@if ($paginator->hasPages())
<nav class="d-flex align-items-center gap-2 mt-2" aria-label="{{ $paginator->getPageName() }} pagination">
    @if ($paginator->previousPageUrl())<a class="btn btn-sm btn-outline-secondary" href="{{ $paginator->previousPageUrl() }}">Previous</a>@endif
    <span class="small">Page {{ $paginator->currentPage() }} of {{ $paginator->lastPage() }}</span>
    @if ($paginator->nextPageUrl())<a class="btn btn-sm btn-outline-secondary" href="{{ $paginator->nextPageUrl() }}">Next</a>@endif
</nav>
@endif
