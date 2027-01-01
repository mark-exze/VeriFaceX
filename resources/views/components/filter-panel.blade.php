@props(['active' => false, 'label' => 'Filters', 'openWhenActive' => false])

<div {{ $attributes->class(['vx-filter-shell', 'vx-filter-shell--search' => isset($search)]) }}>
    @isset($search)
        <div class="vx-filter-search">{{ $search }}</div>
    @endisset
<details class="vx-filter-panel" data-filter-panel @if($active && $openWhenActive) open @endif>
    <summary class="vx-filter-toggle">
        <i class="ri-filter-3-line" aria-hidden="true"></i>
        <span>{{ $label }}</span>
        @if($active)<span class="vx-filter-applied">Applied</span>@endif
        <i class="ri-arrow-down-s-line vx-filter-chevron" aria-hidden="true"></i>
    </summary>
    <div class="vx-filter-content">
        {{ $slot }}
    </div>
</details>
</div>
