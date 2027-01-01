@extends('layouts.admin')
@section('page-title', 'Room Monitoring - VeriFaceX')
@section('header-section', 'Monitoring & Records')
@section('header-page', 'Room Monitoring')
@section('header-icon', 'ri-live-line')
@section('content')
<x-page-hero kicker="Monitoring & Records" title="{{ $room->room_name }} Live Monitoring" summary="Review classroom activity, attendance, occupancy, and explicitly shared live cameras." icon="ri-live-line" id="roomMonitoringPageTitle" />
@include('admin.partials.monitoring-navigation')
<div class="monitoring-content-panel">
@if(config('streaming.enabled') && $session?->status === 'open')
<div class="card" style="padding:16px"><strong>Authorized camera viewing</strong><p>The station must start sharing before live video is available.</p><a class="btn btn-secondary" href="{{ route('camera-stream.show', $session) }}">View shared cameras</a></div>
@endif
<section id="adminLiveMonitor" data-url="{{ route('admin.live-monitoring.state', $room) }}" aria-label="Live room operations">
<script type="application/json" id="initialMonitoringState">@json($monitoringState)</script>
<section class="live-overview"><h2>Classroom Overview</h2><dl class="live-room-grid">
@foreach(['room' => 'Room', 'course' => 'Current class', 'instructor' => 'Instructor', 'section' => 'Section', 'status' => 'Session status'] as $key => $label)<div><dt>{{ $label }}</dt><dd data-context="{{ $key }}">{{ $key === 'room' ? $room->room_name : 'Loading…' }}</dd></div>@endforeach
</dl></section>
<section class="monitoring-metrics" aria-label="Room monitoring statistics" style="margin-top:16px">
@foreach(['scans' => 'Total Barcode Scans', 'verified' => 'Verified Students', 'recorded' => 'Recorded Attendance', 'occupancy' => 'Current Room Occupancy'] as $key => $label)<article class="monitoring-metric"><div><span>{{ $label }}</span><strong data-metric="{{ $key }}">—</strong></div></article>@endforeach
</section>
<section class="card"><div class="card-header"><div><h2 class="card-title">Recent Classroom Activity</h2><p id="monitorScope">Newest recorded events first.</p></div></div>
<div class="table-container" role="region" tabindex="0" aria-label="Room activity feed"><table aria-label="Room activity feed"><thead><tr><th scope="col">Time</th><th scope="col">Activity type</th><th scope="col">Student</th><th scope="col">Result</th></tr></thead><tbody id="monitorEvents">@forelse($monitoringState['events'] as $event)<tr><td>{{ $event['occurred_at'] ? \Illuminate\Support\Carbon::parse($event['occurred_at'])->format('M j, g:i:s A') : 'Not recorded' }}<small class="live-feed-note">{{ $event['provenance'] }}{{ $event['delayed'] ? ' · Delayed '.$event['delay_seconds'].'s' : '' }}</small></td><td>{{ $event['event'] }}</td><td>{{ $event['student'] ?? '—' }}</td><td><span class="status-badge {{ in_array($event['result'], ['Rejected', 'Error']) ? 'status-inactive' : 'status-active' }}">{{ $event['source'] === 'Camera B' ? ($event['event'] === 'Person entered' ? 'Entry' : 'Exit') : ($event['result'] === 'Accepted' ? 'Verified' : $event['result']) }}</span></td></tr>@empty<tr><td colspan="4" class="empty-state">No operational events recorded for this selection.</td></tr>@endforelse</tbody></table></div>
<div class="live-feed-footer"><button type="button" class="btn btn-secondary" id="monitorPrevious" disabled>Newer</button><span id="monitorPage">Page 1</span><button type="button" class="btn btn-secondary" id="monitorNext" disabled>Older</button></div></section>
<section class="live-status"><h2>Monitoring Status</h2>
<dl class="live-room-grid"><div><dt>Camera A connectivity</dt><dd data-context="cameraA">No data</dd></div><div><dt>Camera B connectivity</dt><dd data-context="cameraB">No data</dd></div><div><dt>Last received event</dt><dd id="monitorReceived">No data</dd></div><div><dt>Attendance / occupancy</dt><dd id="monitorComparison">No data</dd></div><div><dt>Operational alert</dt><dd id="monitorAttention">No data</dd></div></dl>
<div class="live-connection" role="status" aria-live="polite"><strong id="monitorConnection">Connecting…</strong><span id="monitorActivity"></span></div></section>
<details class="live-technical"><summary>Technical Details</summary>
<dl class="live-room-grid"><div><dt>Schedule</dt><dd data-context="schedule">No data</dd></div><div><dt>Last successful refresh</dt><dd id="monitorUpdated">No data</dd></div><div><dt>Present / Late</dt><dd data-metric="attendance">No data</dd></div><div><dt>Rejected attempts</dt><dd data-metric="rejected">No data</dd></div></dl>
<div class="live-panels">
<section class="card"><h2>Camera A — Verification Activity</h2><dl>@foreach(['barcode' => 'Last barcode result', 'face' => 'Facial verification result', 'attendance' => 'Latest attendance result', 'last_activity' => 'Last verification activity'] as $key => $label)<div><dt>{{ $label }}</dt><dd data-camera-a="{{ $key }}">—</dd></div>@endforeach</dl><p class="live-feed-note">Barcode acceptance alone does not establish facial matching or completed attendance.</p></section>
<section class="card"><h2>Camera B — Occupancy Activity</h2><dl>@foreach(['occupancy' => 'Current occupancy', 'entries' => 'Total entries', 'exits' => 'Total exits', 'direction' => 'Last crossing', 'last_activity' => 'Last crossing activity'] as $key => $label)<div><dt>{{ $label }}</dt><dd data-camera-b="{{ $key }}">—</dd></div>@endforeach</dl><p class="live-feed-note">Camera B crossings are anonymous. No student identity is inferred.</p></section>
</div>
<div class="live-alert-summary"><ul id="monitorAttentionReasons"></ul><a href="{{ route('admin.operational-attention', ['room_id' => $room->room_id]) }}" class="text-link">Review session evidence</a></div>
<p class="live-feed-note">Records refresh every five seconds. Registration does not prove camera availability; no camera heartbeat is available. Video remains local. Cloud events may arrive after laboratory synchronization and retain original timestamps. Off-schedule laboratory events are not synchronized. Missing evidence is not a confirmed mismatch.</p>
</details>
</section>
</div>
@endsection
@section('extra-scripts')
@vite('resources/js/admin-live-monitor.js')
@endsection
