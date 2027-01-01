@php
    $monitoringLinks = [
        ['Facial Enrollment', 'admin.face-enrollment', 'admin.face-enrollment*', 'ri-user-smile-line'],
        ['Face Approvals', 'admin.face-reenrollment-requests.index', 'admin.face-reenrollment-requests*', 'ri-shield-user-line'],
        ['Password Approvals', 'admin.password-change-approvals.index', 'admin.password-change-approvals.*', 'ri-key-2-line'],
        ['Live Monitoring', 'admin.live-monitoring.index', 'admin.live-monitoring*', 'ri-live-line'],
        ['Attendance Logs', 'admin.attendance-logs', 'admin.attendance-logs*', 'ri-calendar-check-line'],
        ['Verification Activity', 'admin.verification-activity', 'admin.verification-activity*', 'ri-shield-check-line'],
        ['Occupancy Logs', 'admin.occupancy-logs', 'admin.occupancy-logs*', 'ri-group-line'],
    ];
@endphp
<nav class="monitoring-navigation no-print" aria-label="Monitoring and record sections">
@foreach($monitoringLinks as [$label, $destination, $pattern, $icon])
<a href="{{ route($destination, $destination === 'admin.reports' ? ['report' => 'audit'] : []) }}" @if(request()->routeIs($pattern)) aria-current="page" @endif><i class="{{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span></a>
@endforeach
</nav>
