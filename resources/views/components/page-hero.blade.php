@props([
    'title',
    'kicker' => null,
    'summary' => null,
    'icon' => 'ri-layout-grid-line',
    'id' => 'pageHeroTitle',
    // Retained for existing callers; all portal heroes share one size.
    'compact' => false,
])

<section {{ $attributes->class(['vx-page-hero', 'vx-page-hero--compact' => $compact]) }} aria-labelledby="{{ $id }}">
    <div class="vx-page-hero-main">
        @if($icon)
            <div class="vx-page-hero-icon" aria-hidden="true"><i class="{{ $icon }}"></i></div>
        @endif
        <div class="vx-page-hero-copy">
            @if(filled($kicker))<span class="vx-page-hero-kicker">{{ $kicker }}</span>@endif
            <h1 id="{{ $id }}">{{ $title }}</h1>
            @if(filled($summary))<p>{{ $summary }}</p>@endif
        </div>
    </div>
    @if(trim($slot->isEmpty() ? '' : $slot))
        <div class="vx-page-hero-aside">{{ $slot }}</div>
    @endif
</section>
