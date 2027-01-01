@php
    $labels = ['clear' => 'Clear', 'pending' => 'Pending', 'needs_review' => 'Needs Review', 'no_data' => 'No Data'];
    $messages = [
        'clear' => 'Verified attendance and observed occupancy are aligned.',
        'pending' => 'Waiting for the attendance correlation window to complete.',
        'needs_review' => 'Operational count evidence should be reviewed; no cause or identity is inferred.',
        'no_data' => 'No occupancy observations are available for comparison.',
    ];
@endphp
<div class="attention-summary attention-{{ $attention['status'] }}">
    <span class="attention-badge">{{ $labels[$attention['status']] }}</span>
    <span>{{ $messages[$attention['status']] }}</span>
</div>
