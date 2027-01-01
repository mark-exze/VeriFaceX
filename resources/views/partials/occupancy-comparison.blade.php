@php
    $prefix = $elementPrefix ?? 'occupancyComparison';
    $historical = in_array($sessionStatus, ['closed', 'cancelled'], true);
    $statusLabel = match ($comparison['status']) {
        'match' => 'Match',
        'mismatch' => 'Mismatch',
        default => 'No Occupancy Data',
    };
    $differenceLabel = $comparison['difference'] === null
        ? '—'
        : ($comparison['difference'] > 0 ? '+'.$comparison['difference'] : (string) $comparison['difference']);
@endphp
<div class="comparison-panel" data-comparison-panel>
    <div><span>{{ $historical ? 'Final Attendance' : 'Current Verified Attendance' }}</span><strong id="{{ $prefix }}Attendance">{{ $comparison['attendance_count'] }}</strong></div>
    <div><span>{{ $historical ? 'Last Recorded Occupancy' : 'Current Observed Occupancy' }}</span><strong id="{{ $prefix }}Occupancy">{{ $comparison['occupancy_count'] ?? '—' }}</strong></div>
    <div><span>{{ $historical ? 'Final Difference' : 'Current Difference' }}</span><strong id="{{ $prefix }}Difference">{{ $differenceLabel }}</strong></div>
    <div><span>Status</span><strong id="{{ $prefix }}Status" class="comparison-badge {{ $comparison['status'] }}">{{ $statusLabel }}</strong></div>
</div>
<p id="{{ $prefix }}Message" class="comparison-message">
    @if($comparison['status'] === 'no_occupancy_data')
        No occupancy observations yet.
    @elseif($comparison['status'] === 'match')
        Observed occupancy matches verified attendance.
    @else
        Observed occupancy differs from verified attendance by {{ abs($comparison['difference']) }}.
    @endif
</p>
