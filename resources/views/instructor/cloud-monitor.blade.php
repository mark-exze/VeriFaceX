@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')
@section('page-title', 'Live Attendance Monitoring')
@section('content')
@include('admin.partials.teaching-navigation')
<x-page-hero kicker="Monitoring" title="Laboratory attendance and occupancy" summary="Results synchronized from the trusted laboratory workstation." icon="ri-live-line" />
<div class="card" style="padding:24px">
    <p>Camera capture runs on the laboratory workstation. This page does not request camera permissions.</p>
    @if($session)
        <h2>{{ $session->offering->course->course_code }}  /  {{ $session->room->room_name }}</h2>
        <p id="hybridMonitorStatus" role="status">Loading synchronized results…</p>
        <dl><dt>Verified attendance</dt><dd id="hybridAttendance">—</dd><dt>Occupancy</dt><dd id="hybridOccupancy">—</dd><dt>Comparison</dt><dd id="hybridComparison">—</dd><dt>Last synchronized event</dt><dd id="hybridLastEvent">—</dd></dl>
        <a class="btn btn-secondary" href="{{ route(auth()->user()->teachingRoutePrefix().'attendance-sessions.show', $session) }}">Session details</a>
        <div id="hybridCloudMonitor" data-state-url="{{ route('api.occupancy.sessions.show', $session) }}"></div>
    @else
        <p>No attendance session is available for this room. Create or open a session before starting laboratory capture.</p>
    @endif
</div>
@endsection
@section('extra-scripts')
@vite('resources/js/hybrid-cloud-monitor.js')
@endsection
