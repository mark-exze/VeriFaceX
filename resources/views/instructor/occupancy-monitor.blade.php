@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')

@section('title', 'Occupancy Monitor')
@section('page-title', 'Occupancy Monitor')
@section('header-icon', 'ri-group-line')
@section('header-section', 'Monitoring')
@section('header-page', 'Occupancy Monitor')

@section('content')
@include('admin.partials.teaching-navigation')
<x-page-hero kicker="Monitoring" title="Occupancy Monitor" summary="Camera B monitoring is session-bound and server-authoritative." icon="ri-group-line" id="occupancyMonitorPageTitle">
    <a class="btn btn-secondary" href="{{ route(auth()->user()->teachingRoutePrefix().'attendance-sessions.index') }}">Attendance Sessions</a>
</x-page-hero>

@if (! $summary)
    <div class="card empty-state">No owned open attendance session is currently available. Open a session from Attendance Sessions first.</div>
@else
    @php($session = $summary['session'])
    <div class="card session-header">
        <div><span>Course</span><strong>{{ $session->offering->course->course_code }} — {{ $session->offering->course->course_title }}</strong></div>
        <div><span>Section</span><strong>{{ $session->offering->section?->display_name ?? 'No section' }}</strong></div>
        <div><span>Room</span><strong>{{ $session->room->room_name }}</strong></div>
        <div><span>Session date</span><strong>{{ $session->session_date->format('M j, Y') }}</strong></div>
        <div><span>Status</span><strong class="status-badge {{ $session->status }}">{{ ucfirst($session->status) }}</strong></div>
        <div><span>Monitoring</span><strong>{{ $summary['monitoring_eligible'] ? 'Available' : 'Read-only history' }}</strong></div>
    </div>

    <div class="occupancy-counters">
        <div class="counter-card"><span>{{ $session->status === 'open' ? 'Current Occupancy' : 'Last Recorded Occupancy' }}</span><strong id="currentOccupancy">{{ $summary['has_occupancy_data'] ? $summary['current_occupancy'] : '—' }}</strong><small id="occupancyDataState" @if($summary['has_occupancy_data']) hidden @endif>No occupancy observations yet.</small></div>
        <div class="counter-card"><span>Total Entries</span><strong id="occupancyEntries">{{ $summary['total_entries'] }}</strong></div>
        <div class="counter-card"><span>Total Exits</span><strong id="occupancyExits">{{ $summary['total_exits'] }}</strong></div>
    </div>

    <div class="card comparison-card">
        <div class="card-header"><h2 class="card-title">Attendance vs Occupancy</h2></div>
        @include('partials.occupancy-comparison', ['comparison' => $comparison, 'sessionStatus' => $session->status, 'elementPrefix' => 'monitorComparison'])
    </div>

    <div class="card entry-indicator-card">
        <div class="card-header"><h2 class="card-title">Entry Anomaly Indicator</h2></div>
        @include('partials.entry-anomaly-indicator', ['entryIndicator' => $entryIndicator, 'sessionStatus' => $session->status, 'elementPrefix' => 'monitorEntryIndicator'])
    </div>

    <div class="card" id="occupancyMonitorApp"
         data-event-url="{{ route('api.occupancy.events.store') }}"
         data-entry-evidence-url="{{ route('api.occupancy.entry-evidence.store') }}"
         data-face-model-path="{{ asset('models/face-api') }}"
         data-state-url="{{ route('api.occupancy.sessions.show', $session) }}"
         data-model-url="{{ asset('models/people-detection/model.json') }}"
         data-poll-interval="{{ config('occupancy.state_poll_interval_ms') }}"
         data-csrf-token="{{ csrf_token() }}">
        <div class="card-header"><h2 class="card-title">Camera B Monitor</h2></div>
        <div class="monitor-grid">
            <label>Registered Camera B
                <select id="occupancyCameraContext" class="form-input" @disabled(! $summary['monitoring_eligible'])>
                    @forelse($summary['cameras'] as $camera)<option value="{{ $camera->camera_id }}">{{ $camera->camera_name }}</option>@empty<option>No active Camera B</option>@endforelse
                </select>
            </label>
            <label>Browser Video Input
                <select id="occupancyVideoInput" class="form-input" @disabled(! $summary['monitoring_eligible'])><option value="">Default camera</option></select>
            </label>

        </div>

        @include('partials.occupancy-camera-controls')
        @if($summary['monitoring_eligible'])
            <div class="video-stage"><video id="occupancyVideo" playsinline muted></video><canvas id="occupancyOverlay"></canvas></div>
            <p id="occupancyStatus" class="monitor-status">Ready. Server counters were restored from persisted events.</p>
            <div class="monitor-actions"><button type="button" class="btn btn-primary" id="startOccupancyMonitor">Start Monitoring</button><button type="button" class="btn btn-secondary" id="stopOccupancyMonitor" disabled>Stop Monitoring</button></div>
        @else
            <p id="occupancyStatus" class="monitor-status">Live monitoring is unavailable because this session is {{ $session->status }}. Historical events remain available below.</p>
        @endif
        <p><small>Registered Camera B is server context; Browser Video Input is the physical local webcam. Stopping or refreshing resets anonymous tracks only—it never resets persisted occupancy.</small></p>
    </div>

    <div class="card history-card">
        <div class="card-header"><h2 class="card-title">Occupancy Event History</h2></div>
        <div class="table-container" role="region" tabindex="0" aria-label="Occupancy event history table"><table aria-label="Occupancy event history"><thead><tr><th scope="col">Date &amp; Time</th><th scope="col">Direction</th><th scope="col">Occupancy</th><th scope="col">Camera</th></tr></thead>
            <tbody id="occupancyRecentEvents">@forelse($summary['recent_events'] as $event)<tr><td>{{ $event->observed_at->format('M j, Y g:i:s A') }}</td><td><strong>{{ $event->direction }}</strong></td><td>{{ $event->resulting_occupancy }}</td><td>{{ $event->camera?->camera_name ?? 'Removed camera' }}</td></tr>@empty<tr data-empty-event><td colspan="4" class="empty-state">No occupancy events recorded for this session.</td></tr>@endforelse</tbody>
        </table></div>
    </div>

    <script id="occupancyInitialState" type="application/json">@json($initialState)</script>
    @vite('resources/js/occupancy-monitor.js')
@endif
@endsection

@section('extra-styles')
<style>
.session-header,.occupancy-counters,.monitor-grid,.comparison-panel{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:15px}.session-header{padding:20px;margin-bottom:18px}.session-header div,.counter-card,.comparison-panel div{display:flex;flex-direction:column;gap:5px}.session-header span,.counter-card span,.comparison-panel span{color:#64748b}.occupancy-counters{margin-bottom:18px}.counter-card{background:#fff;border-radius:12px;padding:20px;border-left:4px solid #006341}.counter-card strong{font-size:2rem;color:#006341}.comparison-card{padding:20px}.comparison-badge{width:max-content;padding:5px 9px;border-radius:6px}.comparison-badge.match{background:#dcfce7;color:#166534}.comparison-badge.mismatch{background:#fef3c7;color:#92400e}.comparison-badge.no_occupancy_data{background:#e2e8f0;color:#475569}.comparison-message{margin-top:14px;color:#475569}.monitor-grid{padding:20px}.monitor-grid label{display:flex;flex-direction:column;gap:6px}.video-stage{position:relative;max-width:760px;margin:0 20px;background:#111827;aspect-ratio:4/3}.video-stage video{width:100%;height:100%;object-fit:contain}.video-stage canvas{position:absolute;inset:0;width:100%;height:100%}.monitor-status,.monitor-actions,.history-card>p,#occupancyMonitorApp>p{margin:15px 20px}.monitor-status.error{color:#b91c1c}.monitor-actions{display:flex;gap:10px}.history-card{margin-top:18px}.status-badge{width:max-content}
</style>
@endsection
