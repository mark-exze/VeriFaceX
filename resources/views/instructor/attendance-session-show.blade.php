@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')

@section('page-title', 'Attendance Session')
@section('header-icon', 'ri-calendar-check-line')
@section('header-section', 'Teaching')
@section('header-page', 'Attendance Session')

@section('content')
@include('admin.partials.teaching-navigation')
<x-page-hero kicker="Teaching" title="{{ $attendanceSession->offering->course->course_code }} Attendance Session" summary="{{ $attendanceSession->offering->section?->display_name ?? 'No section' }} · {{ $attendanceSession->session_date->format('F j, Y') }} · {{ $attendanceSession->room->room_name }}" icon="ri-calendar-check-line" id="attendanceSessionPageTitle">
    <a class="btn btn-secondary" href="{{ route(auth()->user()->teachingRoutePrefix().'attendance-sessions.index', ['date' => $attendanceSession->session_date->toDateString(), 'offering_id' => $attendanceSession->course_offering_id, 'schedule_id' => $attendanceSession->schedule_id]) }}"><i class="ri-arrow-left-line"></i> Attendance roster</a>
</x-page-hero>
<div class="session-review">
<section class="card session-overview" aria-labelledby="sessionOverviewTitle">
    <div class="card-header"><h2 id="sessionOverviewTitle" class="card-title">Session overview</h2></div>
    <div class="session-facts">
    <p><strong>Course</strong> {{ $attendanceSession->offering->course->course_title }}</p>
    <p><strong>Attendance window</strong> {{ $attendanceSession->opens_at->format('M j, Y g:i A') }} – {{ $attendanceSession->closes_at?->format('M j, Y g:i A') ?? 'No closing time' }}</p>
    <p><strong>Session status</strong><span class="status-badge status-{{ $attendanceSession->status }}">{{ ucfirst($attendanceSession->status) }}</span></p>
    </div>
    @if($attendanceSession->status === 'open' || (auth()->user()->isAdministrator() && $attendanceSession->status === 'scheduled'))
    <div class="session-actions">
        @if(auth()->user()->isAdministrator() && $attendanceSession->status === 'scheduled')
        <form method="POST" action="{{ route(auth()->user()->teachingRoutePrefix().'attendance-sessions.open', $attendanceSession) }}">@csrf<button class="btn btn-primary">Open</button></form>
        <form method="POST" action="{{ route(auth()->user()->teachingRoutePrefix().'attendance-sessions.cancel', $attendanceSession) }}">@csrf<button class="btn btn-danger">Cancel</button></form>
        @elseif($attendanceSession->status === 'open')
        <a class="btn btn-primary" href="{{ route(auth()->user()->teachingRoutePrefix().'attendance-sessions.monitor', $attendanceSession) }}">Live Monitoring</a>
        <form method="POST" action="{{ route(auth()->user()->teachingRoutePrefix().'attendance-sessions.close', $attendanceSession) }}">@csrf<button class="btn btn-primary">Close session</button></form>
        @endif
    </div>
    @endif
</section>

<div class="card session-panel">
    <div class="card-header"><h3 class="card-title">Recorded Attendance ({{ $attendanceSession->attendance_records_count }})</h3></div>
    <div class="table-container" role="region" tabindex="0" aria-label="Recent session attendance table"><table aria-label="Recent session attendance"><thead><tr><th scope="col">Student</th><th scope="col">Check-in</th><th scope="col">Attendance Status</th></tr></thead><tbody>
        @forelse($attendanceSession->attendanceRecords as $attendance)
        <tr><td><strong class="table-primary">{{ $attendance->user->full_name }}</strong><span class="table-secondary">{{ $attendance->user->university_id }}</span></td><td><strong class="table-primary">{{ $attendance->check_in_at?->format('g:i:s A') ?? 'Not recorded' }}</strong>@if($attendance->check_in_at && ! $attendance->check_in_at->isSameDay($attendanceSession->session_date))<span class="table-secondary">{{ $attendance->check_in_at->format('M j, Y') }}</span>@endif<span class="table-secondary">{{ ucwords(str_replace('_', ' ', $attendance->attendance_method->value)) }}</span></td><td>{{ $attendance->status->status_name }}</td></tr>
        @empty<tr><td colspan="3">No attendance recorded for this session.</td></tr>@endforelse
    </tbody></table></div>
</div>

<div class="card session-panel">
    <div class="card-header"><h2 class="card-title">Room occupancy</h2></div>
    <div class="session-crossings">
        <span><strong>Entries:</strong> {{ $occupancySummary['total_entries'] }}</span>
        <span><strong>Exits:</strong> {{ $occupancySummary['total_exits'] }}</span>
        @if(auth()->user()->isAdministrator() && $occupancySummary['recent_events']->isNotEmpty())
            <a class="btn btn-secondary" href="{{ route(auth()->user()->teachingRoutePrefix().'attendance-sessions.occupancy', $attendanceSession) }}">View Occupancy History</a>
        @endif
    </div>
    <h3 class="session-comparison-title">Attendance vs Occupancy</h3>
    @include('partials.occupancy-comparison', ['comparison' => $occupancyComparison, 'sessionStatus' => $attendanceSession->status, 'elementPrefix' => 'sessionComparison'])
    @unless(auth()->user()->isAdministrator())
        <section id="occupancy-history" aria-labelledby="occupancyHistoryTitle" class="session-history">
            <h3 id="occupancyHistoryTitle" class="session-comparison-title">Recent room crossings</h3>
            <div class="table-container" role="region" tabindex="0" aria-label="Recent room crossings">
                <table aria-label="Recent room crossings">
                    <thead><tr><th scope="col">Time</th><th scope="col">Direction</th><th scope="col">Room count</th><th scope="col">Camera</th></tr></thead>
                    <tbody>
                        @forelse($occupancySummary['recent_events'] as $event)
                            <tr>
                                <td>{{ ($event->observed_at ?? $event->created_at)->timezone(config('attendance.schedule_timezone'))->format('M j, Y g:i:s A') }}</td>
                                <td>{{ strtoupper($event->direction) === 'IN' ? 'Entry' : 'Exit' }}</td>
                                <td>{{ $event->resulting_occupancy ?? '—' }}</td>
                                <td>{{ $event->camera?->camera_name ?? 'Removed camera' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4">No room crossings recorded for this session.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endunless
</div>

<div class="card session-panel entry-indicator-card">
    <div class="card-header"><h2 class="card-title">Entry Anomaly Indicator</h2></div>
    @include('partials.entry-anomaly-indicator', ['entryIndicator' => $entryIndicator, 'sessionStatus' => $attendanceSession->status, 'elementPrefix' => 'sessionEntryIndicator'])
</div>

<div class="card session-panel">
    <div class="card-header"><h2 class="card-title">Attendance and occupancy review</h2></div>
    @include('partials.operational-attention', ['attention' => $operationalAttention])
</div>

<div class="card session-panel">
    <div class="card-header"><h3 class="card-title">Recent Verification Attempts</h3></div>
    <div class="table-container" role="region" tabindex="0" aria-label="Recent session verification attempts table"><table aria-label="Recent session verification attempts"><thead><tr><th scope="col">Time</th><th scope="col">Student</th><th scope="col">Check</th><th scope="col">Result</th></tr></thead><tbody>
        @forelse($attendanceSession->verificationLogs->take(10) as $verification)
        <tr><td><strong class="table-primary">{{ $verification->verified_at->format('g:i:s A') }}</strong>@if(! $verification->verified_at->isSameDay($attendanceSession->session_date))<span class="table-secondary">{{ $verification->verified_at->format('M j, Y') }}</span>@endif</td><td><strong class="table-primary">{{ $verification->user?->full_name ?? 'No student identified' }}</strong>@if($verification->user)<span class="table-secondary">{{ $verification->user->university_id }}</span>@endif</td><td>{{ $verification->type?->type_name ?? 'Unknown check' }}</td><td><span class="status-badge {{ $verification->result->value === 'accepted' ? 'status-active' : 'status-inactive' }}">{{ $verification->outcomeLabel() }}</span>@if($verification->failure_reason && $verification->failure_reason !== 'face_mismatch')<span class="table-secondary">{{ \Illuminate\Support\Str::headline($verification->failure_reason) }}</span>@endif</td></tr>
        @empty<tr><td colspan="4">No verification attempts for this session.</td></tr>@endforelse
    </tbody></table></div>
</div>

</div>
@endsection

@section('extra-styles')
<style>
.session-review { display: grid; gap: 16px; }
.session-review > .card { min-width: 0; margin: 0; }
.session-overview, .session-panel { padding: clamp(14px, 2vw, 24px); }
.session-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 225px), 1fr)); gap: 12px; }
.session-facts p { display: grid; align-content: start; justify-items: start; gap: 5px; margin: 0; padding: 12px 14px; border: 1px solid var(--vx-border); border-radius: 10px; background: var(--vx-surface-muted); }
.session-facts strong { color: var(--vx-text-muted); font-size: .8rem; }
.session-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.session-actions { margin-top: 14px; }
.session-history { margin-top: 18px; scroll-margin-top: 100px; }
.session-crossings{display:flex;gap:12px 24px;align-items:center;flex-wrap:wrap;margin-bottom:14px}.session-comparison-title{font-size:1rem;margin:0 0 10px}.comparison-panel span,.comparison-message{color:var(--vx-text-muted)!important}
.scanner-steps,.comparison-panel{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px}.scanner-steps{list-style:none;margin:15px 0;padding:0}.scanner-steps li{background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:10px;color:#166534;font-size:.85rem}.comparison-panel div{display:flex;flex-direction:column;gap:5px}.comparison-panel span{color:#64748b}.comparison-badge{width:max-content;padding:5px 9px;border-radius:6px}.comparison-badge.match{background:#dcfce7;color:#166534}.comparison-badge.mismatch{background:#fef3c7;color:#92400e}.comparison-badge.no_occupancy_data{background:#e2e8f0;color:#475569}.comparison-message{margin-top:14px;color:#475569}@media(max-width:800px){.scanner-steps,.comparison-panel{grid-template-columns:1fr 1fr}}
</style>
@endsection
