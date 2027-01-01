@extends('layouts.admin')

@section('page-title', 'Occupancy Logs - VeriFaceX')
@section('header-section', 'Monitoring & Records')
@section('header-page', 'Occupancy Logs')
@section('header-icon', 'ri-group-line')

@section('content')
<x-page-hero kicker="Monitoring & Records" title="Occupancy Logs" summary="Review room crossings and compare scheduled session occupancy with attendance." icon="ri-group-line" id="occupancyLogsPageTitle" />
@include('admin.partials.monitoring-navigation')
<div class="monitoring-content-panel">
<x-filter-panel :active="request()->anyFilled(['session_id', 'course_id', 'room_id', 'date'])">
<div class="card filter-card"><form data-dependent-filters="occupancy" data-filter-url="{{ route('filters.options') }}" method="GET" action="{{ route('admin.occupancy-logs') }}" class="filter-bar">
    <label>Session ID<input class="form-input" type="number" min="1" name="session_id" value="{{ request('session_id') }}"></label>
    <label>Course<select class="form-input" name="course_id"><option value="">All courses</option>@foreach($courses as $course)<option value="{{ $course->course_id }}" @selected((string) request('course_id') === (string) $course->course_id)>{{ $course->course_code }}</option>@endforeach</select></label>
    <label>Room<select class="form-input" name="room_id"><option value="">All rooms</option>@foreach($rooms as $room)<option value="{{ $room->room_id }}" @selected((string) request('room_id') === (string) $room->room_id)>{{ $room->room_name }}</option>@endforeach</select></label>
    <label>Date<input class="form-input" type="date" name="date" value="{{ request('date') }}"></label>
    <button class="btn btn-primary">Apply Filters</button>
</form></div>
</x-filter-panel>

@if($directLogs->isNotEmpty())

<div class="card direct-observations">


    <div class="card-header"><div><h2 class="card-title">Direct / Off-schedule Observations</h2><small>Camera B crossings recorded when no eligible class schedule was active.</small></div><span class="direct-count">{{ $directLogs->count() }} events</span></div>

<div class="table-container" role="region" tabindex="0" aria-label="Direct occupancy observations table"><table aria-label="Direct occupancy observations"><thead><tr><th scope="col">Date / Time</th><th scope="col">Room / Camera</th><th scope="col">Direction</th><th scope="col">Occupancy</th><th scope="col">Entry Face</th></tr></thead><tbody>
        @foreach($directLogs as $event)<tr><td><strong class="table-primary">{{ $event->observed_at->format('M j, Y') }}</strong><span class="table-secondary">{{ $event->observed_at->format('g:i:s A') }}</span></td><td><strong class="table-primary">{{ $event->camera?->room?->room_name ?? 'Room unavailable' }}</strong><span class="table-secondary">{{ $event->camera?->camera_name ?? 'Removed camera' }}</span></td><td><strong class="direction-badge direction-{{ strtolower($event->direction) }}">{{ $event->direction }}</strong></td><td>{{ $event->resulting_occupancy }}</td><td>@include('partials.entry-evidence-action', ['event' => $event])</td></tr>@endforeach
    </tbody></table></div>
</div>
@endif

@foreach($sessions as $session)
    @php($summary = $sessionSummaries[$session->session_id])
    @php($comparison = $sessionComparisons[$session->session_id])
    @php($entryIndicator = $sessionEntryIndicators[$session->session_id])
    @php($attention = $sessionAttention[$session->session_id])
    <div class="card occupancy-session">
        <div class="card-header"><div><h2 class="card-title">{{ $session->offering->course->course_code }} — {{ $session->offering->course->course_title }}</h2><small>{{ $session->session_date->format('M j, Y') }} · {{ ucfirst($session->status) }}</small></div></div>
        <div class="audit-summary">
            <div><span>Section</span><strong>{{ $session->offering->section?->display_name ?? 'No section' }}</strong></div>
            <div><span>Instructor</span><strong>{{ $session->offering->instructor->full_name }}</strong></div>
            <div><span>Room</span><strong>{{ $session->room->room_name }}</strong></div>
            <div><span>{{ $session->status === 'open' ? 'Current Occupancy' : 'Last Recorded Occupancy' }}</span><strong>{{ $summary['current_occupancy'] }}</strong></div>
            <div><span>Total Entries</span><strong>{{ $summary['total_entries'] }}</strong></div>
            <div><span>Total Exits</span><strong>{{ $summary['total_exits'] }}</strong></div>
        </div>
        <div class="comparison-audit"><h3>Attendance vs Occupancy</h3>@include('partials.occupancy-comparison', ['comparison' => $comparison, 'sessionStatus' => $session->status, 'elementPrefix' => 'adminComparison'.$session->session_id])</div>
        <div class="comparison-audit"><h3>Entry Anomaly Indicator</h3>@include('partials.entry-anomaly-indicator', ['entryIndicator' => $entryIndicator, 'sessionStatus' => $session->status, 'elementPrefix' => 'adminEntryIndicator'.$session->session_id])</div>
        <div class="comparison-audit"><h3>Operational Attention</h3>@include('partials.operational-attention', ['attention' => $attention])</div>
        <div class="table-container" role="region" tabindex="0" aria-label="Occupancy events for {{ $session->offering->course->course_code }} on {{ $session->session_date->format('M j, Y') }} table"><table aria-label="Occupancy events for {{ $session->offering->course->course_code }} on {{ $session->session_date->format('M j, Y') }}"><thead><tr><th scope="col">Time / Camera</th><th scope="col">Direction</th><th scope="col">Occupancy</th><th scope="col">Entry Face</th></tr></thead><tbody>
            @forelse($summary['recent_events'] as $event)<tr><td><strong class="table-primary">{{ $event->observed_at->format('g:i:s A') }}</strong><span class="table-secondary">{{ $event->camera?->camera_name ?? 'Removed camera' }}</span></td><td><strong class="direction-badge direction-{{ strtolower($event->direction) }}">{{ $event->direction }}</strong></td><td>{{ $event->resulting_occupancy }}</td><td>@include('partials.entry-evidence-action', ['event' => $event])</td></tr>@empty<tr><td colspan="4" class="empty-state">No occupancy events have been recorded for this session.</td></tr>@endforelse
        </tbody></table></div>
    </div>
@endforeach
@if($sessions->count() === 0 && $directLogs->isEmpty())<div class="card empty-state">No occupancy observations found for the selected filters.</div>@endif
{{ $sessions->withQueryString()->links() }}
@include('partials.face-evidence-dialog')
</div>
@endsection

@section('extra-styles')
<style>.filter-card{padding:20px;margin-bottom:18px}.filter-bar{display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap}.filter-bar label{display:flex;flex-direction:column;gap:5px;color:#64748b}.direct-observations,.occupancy-session{margin-bottom:18px}.direct-count,.direction-badge{display:inline-flex;align-items:center;border-radius:999px;font-size:.75rem;font-weight:800}.direct-count{padding:7px 11px;background:#e8f8f1;color:#087a55}.direction-badge{min-width:44px;justify-content:center;padding:4px 8px}.direction-in{background:#dcfce7;color:#166534}.direction-out{background:#e0f2fe;color:#075985}.audit-summary,.comparison-panel{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:15px;padding:18px}.audit-summary div,.comparison-panel div{display:flex;flex-direction:column;gap:4px}.audit-summary span,.comparison-panel span{color:#64748b;font-size:.85rem}.comparison-audit{border-top:1px solid #e2e8f0;padding:18px}.comparison-audit .comparison-panel{padding:12px 0}.comparison-badge{width:max-content;padding:5px 9px;border-radius:6px}.comparison-badge.match{background:#dcfce7;color:#166534}.comparison-badge.mismatch{background:#fef3c7;color:#92400e}.comparison-badge.no_occupancy_data{background:#e2e8f0;color:#475569}.comparison-message{color:#475569}</style>
@endsection
