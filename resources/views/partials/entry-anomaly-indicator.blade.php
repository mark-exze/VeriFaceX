@php
    $prefix = $elementPrefix ?? 'entryIndicator';
    $historical = in_array($sessionStatus, ['closed', 'cancelled'], true);
    $label = match ($entryIndicator['status']) {
        'clear' => 'Clear',
        'pending_correlation' => 'Waiting for Attendance Verification',
        'possible_entry_anomaly' => 'Possible Entry Anomaly',
        default => 'No Occupancy Data',
    };
    $badgeClass = match ($entryIndicator['status']) {
        'clear' => 'match',
        'pending_correlation', 'possible_entry_anomaly' => 'mismatch',
        default => 'no_occupancy_data',
    };
@endphp
<div class="entry-indicator comparison-panel" data-entry-indicator>
    <div><span>{{ $historical ? 'Final Entry Review' : 'Entry Monitoring Status' }}</span><strong id="{{ $prefix }}Status" class="entry-indicator-badge comparison-badge {{ $badgeClass }} {{ $entryIndicator['status'] }}">{{ $label }}</strong></div>
    <div><span>Unresolved Count Difference</span><strong id="{{ $prefix }}Magnitude">{{ $entryIndicator['magnitude'] }}</strong></div>
</div>
<p id="{{ $prefix }}Message" class="entry-indicator-message comparison-message">
    @switch($entryIndicator['status'])
        @case('pending_correlation')
            An entry was observed; waiting briefly for attendance verification.
            @break
        @case('possible_entry_anomaly')
            Observed occupancy exceeds verified attendance by {{ $entryIndicator['magnitude'] }} after the correlation window. Review the count discrepancy.
            @break
        @case('no_occupancy_data')
            No occupancy observations are available for entry review.
            @break
        @default
            No unresolved positive entry discrepancy is indicated.
    @endswitch
</p>
