<nav class="vx-pagination" role="navigation" aria-label="Pagination">
    @if ($paginator->total())
    <p class="vx-pagination-summary">Showing <strong>{{ $paginator->firstItem() }}</strong> to <strong>{{ $paginator->lastItem() }}</strong> of <strong>{{ $paginator->total() }}</strong> results</p>
    @endif
    @php
        $sizeName = \App\Support\PageSize::parameter($paginator->getPageName());
        $sizeQuery = request()->except([$paginator->getPageName(), $sizeName]);
        $pageSizes = collect(\App\Support\PageSize::OPTIONS)->push($paginator->perPage())->unique()->sort();
    @endphp
    <form method="get" action="{{ request()->url() }}" class="vx-pagination-size">
        @foreach (explode('&', http_build_query($sizeQuery)) as $parameter)
            @if ($parameter !== '')
                @php([$name, $value] = explode('=', $parameter, 2))
                <input type="hidden" name="{{ urldecode($name) }}" value="{{ urldecode($value) }}">
            @endif
        @endforeach
        <label class="vx-page-size-control"><span>Rows per page</span>
            <select name="{{ $sizeName }}" class="form-input" onchange="this.form.requestSubmit()">
                @foreach ($pageSizes as $size)
                    <option value="{{ $size }}" @selected($size === $paginator->perPage())>{{ $size }}</option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn btn-secondary">Apply</button></noscript>
    </form>
    @if ($paginator->hasPages())
    <div class="vx-pagination-links">
        @if ($paginator->onFirstPage())
            <span class="vx-page-link is-disabled" aria-disabled="true"><i class="ri-arrow-left-s-line"></i><span>Previous</span></span>
        @else
            <a class="vx-page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev"><i class="ri-arrow-left-s-line"></i><span>Previous</span></a>
        @endif
        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="vx-page-ellipsis" aria-hidden="true">{{ $element }}</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="vx-page-link is-active" aria-current="page">{{ $page }}</span>
                    @else
                        <a class="vx-page-link is-number" href="{{ $url }}" aria-label="Go to page {{ $page }}">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach
        @if ($paginator->hasMorePages())
            <a class="vx-page-link" href="{{ $paginator->nextPageUrl() }}" rel="next"><span>Next</span><i class="ri-arrow-right-s-line"></i></a>
        @else
            <span class="vx-page-link is-disabled" aria-disabled="true"><span>Next</span><i class="ri-arrow-right-s-line"></i></span>
        @endif
    </div>
    @endif
</nav>
