@props(['label', 'value', 'icon' => 'ri-bar-chart-line', 'tone' => 'neutral'])
<article class="monitoring-metric monitoring-metric--{{ $tone }}">
    <span class="monitoring-metric-icon" aria-hidden="true"><i class="{{ $icon }}"></i></span>
    <div><span>{{ $label }}</span><strong>{{ number_format($value) }}</strong></div>
</article>
