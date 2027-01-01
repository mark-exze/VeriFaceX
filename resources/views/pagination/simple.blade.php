@if ($paginator->hasPages())
<nav class="vx-pagination is-simple" role="navigation" aria-label="Pagination">
    <div class="vx-pagination-links">
        @if ($paginator->onFirstPage())
            <span class="vx-page-link is-disabled" aria-disabled="true"><i class="ri-arrow-left-s-line"></i><span>Previous</span></span>
        @else
            <a class="vx-page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev"><i class="ri-arrow-left-s-line"></i><span>Previous</span></a>
        @endif
        @if ($paginator->hasMorePages())
            <a class="vx-page-link" href="{{ $paginator->nextPageUrl() }}" rel="next"><span>Next</span><i class="ri-arrow-right-s-line"></i></a>
        @else
            <span class="vx-page-link is-disabled" aria-disabled="true"><span>Next</span><i class="ri-arrow-right-s-line"></i></span>
        @endif
    </div>
</nav>
@endif
