<nav class="hub-grid" aria-label="{{ $workspaceLabel }}">
    @foreach($sections as $section)
        <a class="hub-card" href="{{ route($section['route'], $section['parameters'] ?? []) }}">
            <i class="{{ $section['icon'] }}" aria-hidden="true"></i>
            <div>
                <strong>{{ $section['title'] }}</strong>
                <span>{{ $section['description'] }}</span>
                <span>@isset($section['total']){{ number_format($section['total']) }} {{ $section['unit'] ?? 'records' }} &middot; @endisset{{ $section['action'] ?? 'View table' }}</span>
            </div>
            <i class="ri-arrow-right-line" aria-hidden="true"></i>
        </a>
    @endforeach
</nav>
