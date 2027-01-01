@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')
@section('page-title', 'Monitoring Station')
@section('header-icon', 'ri-live-line')
@section('header-section', 'Monitoring')
@section('header-page', 'Monitoring Station')
@section('content')
@include('admin.partials.teaching-navigation')
<div data-camera-station-page data-login-url="{{ route('login') }}" data-monitoring-url="{{ route(auth()->user()->teachingRoutePrefix().'monitoring-station.show', $room) }}" data-room-id="{{ $room->room_id }}" data-room-name="{{ $room->room_name }}">
    @php($canShareCameras = config('streaming.enabled') && $session?->status === 'open')
    <x-page-hero kicker="Monitoring" title="Continuous Monitoring" :summary="'Room '.$room->room_name" icon="ri-radar-line" id="continuousMonitoringPageTitle">
        <div class="station-hero-actions">
            <button type="button" class="btn btn-secondary station-hero-icon" data-station-dialog="stationSettingsDialog" aria-haspopup="dialog" aria-controls="stationSettingsDialog" aria-label="Monitoring settings" title="Monitoring settings"><i class="ri-settings-3-line" aria-hidden="true"></i></button>
            <button type="button" class="btn btn-secondary station-hero-icon" data-station-dialog="stationSharingDialog" aria-haspopup="dialog" aria-controls="stationSharingDialog" aria-label="Camera sharing" title="Camera sharing"><i class="ri-share-line" aria-hidden="true"></i><span>Sharing</span></button>
        </div>
    </x-page-hero>

    <dialog id="stationSettingsDialog" class="station-control-dialog table-detail-dialog" aria-labelledby="stationSettingsTitle">
        <header class="table-detail-dialog-header">
            <h2 id="stationSettingsTitle">Monitoring settings</h2>
            <button type="button" class="btn btn-secondary" data-close-station-dialog autofocus>Close</button>
        </header>
        <div class="table-detail-dialog-content station-dialog-body">
            <section class="station-settings-section" aria-labelledby="stationAudioTitle">
                <h3 id="stationAudioTitle">Sound and voice</h3>
                <p>Preferences are saved automatically in this browser.</p>
                <div class="station-control-actions">
                    <button type="button" id="monitoringAudioToggle" class="btn btn-secondary" aria-pressed="true">Sound on</button>
                    <button type="button" id="monitoringVoiceToggle" class="btn btn-secondary" aria-pressed="false">Voice off</button>
                </div>
                <label class="monitoring-voice-choice" for="monitoringVoiceSelect">Announcement voice
                    <select id="monitoringVoiceSelect" class="form-input">
                        <option value="female">Female (default preference)</option>
                        <option value="male">Male (preference)</option>
                    </select>
                </label>
            </section>
            <section class="station-settings-section" aria-labelledby="stationDevicesTitle">
                <h3 id="stationDevicesTitle">Camera devices</h3>
                <p id="cameraStationNotice" role="status">Monitoring stays active while you use other instructor pages in this tab.</p>
                <div class="station-control-actions">
                    <button type="button" id="enableCameras" class="btn btn-primary" hidden>Enable Cameras</button>
                    <button type="button" id="refreshCameras" class="btn btn-secondary">Refresh Cameras</button>
                    <button type="button" id="restartCameras" class="btn btn-secondary">Restart Cameras</button>
                </div>
            </section>
        </div>
    </dialog>

    <dialog id="stationSharingDialog" class="station-control-dialog table-detail-dialog" aria-labelledby="stationSharingTitle">
        <header class="table-detail-dialog-header">
            <h2 id="stationSharingTitle">Camera sharing</h2>
            <button type="button" class="btn btn-secondary" data-close-station-dialog autofocus>Close</button>
        </header>
        @if($canShareCameras)
            @include('streaming.controls', ['inStationDialog' => true])
        @else
            <div class="table-detail-dialog-content station-dialog-body">
                <p>{{ config('streaming.enabled') ? 'Camera sharing is available during an open attendance session in this room. Reopen Monitoring Station once the session starts.' : 'Camera sharing is disabled for this deployment. Contact your VeriFaceX administrator to enable it.' }}</p>
            </div>
        @endif
    </dialog>
    <div class="station-grid">
        <section class="card camera-panel camera-a-panel">
            <header class="station-camera-heading">
                <h2>Camera A · Barcode + Face Verification</h2>
                <button type="button" id="restartCameraA" data-camera-start-restart class="btn btn-secondary">Start Camera A</button>
            </header>
            <div id="multiFactorAttendanceApp" data-auto-start="true" data-continuous-camera="true" data-barcode-url="{{ route('api.attendance.barcode') }}" data-face-url="{{ route('api.attendance.face-confirmation') }}" data-identification-url="{{ route('api.facial-identification.store') }}" data-room-id="{{ $room->room_id }}" @if($device) data-device-id="{{ $device->device_id }}" @endif data-model-path="{{ config('biometrics.model_path') }}" data-obstruction-model-path="{{ asset('models/obstruction-detection/verifacex-mask-headwear-yolov8n.onnx') }}" data-csrf-token="{{ csrf_token() }}">
                <label id="attendanceCameraLabel">Camera A Device: <select id="attendanceCamera" class="form-input"></select></label>
                <div id="attendanceVideoStage" class="video-stage"><video id="attendanceFaceVideo" autoplay muted playsinline></video><canvas id="attendanceOverlay" aria-hidden="true"></canvas></div>
                <div id="cameraAAlert" class="monitor-alert monitor-alert-neutral" role="status" aria-live="assertive"><span class="monitor-alert-icon"><i class="ri-scan-2-line"></i></span><div><span id="cameraAAlertLabel" class="monitor-alert-label">Camera A ready</span><strong id="cameraAAlertMessage">Present one student barcode</strong><small id="cameraAAlertDetail">Detected faces remain visible while the station waits for an ID.</small></div></div>
                <ol class="automatic-flow"><li>Waiting for ID</li><li>ID Detected</li><li>Verifying Face</li><li>Attendance Result</li></ol>
                <div class="camera-a-state"><div><span>Barcode scanner</span><strong id="barcodeScannerStatus">Starting</strong></div><div><span>Barcode result</span><strong id="barcodeResult">Waiting</strong></div><div class="state-wide"><span>Identified student</span><strong id="identifiedStudent">—</strong></div><div><span>Face verification</span><strong id="faceResult">Waiting for faces</strong></div><div><span>Attendance result</span><strong id="attendanceResult">—</strong></div></div>
                <div id="faceConfirmationPanel" class="face-confirmation-panel" hidden><p>Camera A compares the scanned student with up to five visible, unobstructed faces. Liveness detection is not currently enabled.</p></div>
                <details id="manualBarcodeFallback" class="recovery-fallback"><summary>Development/recovery barcode fallback</summary><form id="barcodeForm"><label>Barcode value<input id="barcodeInput" class="form-input" name="barcode" maxlength="512" autocomplete="off" required></label><button id="barcodeSubmit" class="btn btn-secondary">Submit Recovery Barcode</button></form></details>
            </div>
        </section>
        <section class="card camera-panel camera-b-panel">
            <header class="station-camera-heading">
                <h2>Camera B · Entry / Exit Monitoring</h2>
                @if($cameras->isNotEmpty())
                    <button type="button" id="startOccupancyMonitor" data-camera-start-restart class="btn btn-secondary">Start Camera B</button>
                @endif
            </header>
            @if($cameras->isNotEmpty())
            <div id="occupancyMonitorApp" data-auto-start="false" data-event-url="{{ route('api.occupancy.events.store') }}" data-model-url="{{ asset('models/people-detection/model.json') }}" data-csrf-token="{{ csrf_token() }}">
                <select id="occupancyCameraContext" hidden>@foreach($cameras as $camera)<option value="{{ $camera->camera_id }}">{{ $camera->camera_name }}</option>@endforeach</select>
                <label>Camera B Device: <select id="occupancyVideoInput" class="form-input"><option value="">Default camera</option></select></label>
                <div id="occupancyVideoStage" class="video-stage"><video id="occupancyVideo" autoplay muted playsinline></video><canvas id="occupancyOverlay"></canvas></div>

                @include('partials.occupancy-camera-controls')
                <div id="occupancyEventBanner" class="monitor-alert monitor-alert-neutral" role="status" aria-live="assertive"><span class="monitor-alert-icon"><i class="ri-walk-line"></i></span><div><span id="occupancyEventLabel" class="monitor-alert-label">Camera B starting</span><strong id="occupancyEventMessage">Preparing occupancy monitoring</strong><small id="occupancyEventDetail">Confirmed entries, exits, and count changes will appear here.</small></div></div>
                <div class="occupancy-counters" aria-label="Room occupancy totals"><div class="occupancy-counter occupancy-current"><span>People in room</span><strong id="currentOccupancy">—</strong><small id="occupancyDataState">Waiting for first crossing</small></div><div class="occupancy-counter occupancy-entered"><span>Total entered</span><strong id="occupancyEntries">0</strong><small>Confirmed IN crossings</small></div><div class="occupancy-counter occupancy-exited"><span>Total exited</span><strong id="occupancyExits">0</strong><small>Confirmed OUT crossings</small></div></div>
                <p id="occupancyStatus" class="monitor-status">Occupancy monitoring is off.</p>
            </div>
            @else<p>Camera B could not initialize for this room. Refresh the page and try again.</p>@endif
        </section>
    </div>
    @if($session && $session->status === 'open')
    <section class="card" data-presence-reconciliation
             data-session-id="{{ $session->session_id }}"
             data-state-url="{{ route('api.occupancy.sessions.presence', $session) }}"
             data-confirm-url="{{ route('api.occupancy.identity-links.store') }}"
             data-csrf-token="{{ csrf_token() }}" aria-labelledby="presenceReconciliationTitle">
        <h2 id="presenceReconciliationTitle">Student presence · Entry-first reconciliation</h2>
        <p>Camera B counts people at the doorway. Camera A verifies students at the instructor desk. A nearby scan is only a possible match; confirm a person only after independent observation.</p>
        <p data-presence-status role="status">Awaiting verified attendance and doorway events.</p>
        <p><strong data-presence-count>0</strong> students with an instructor-confirmed latest entry and no confirmed subsequent exit.</p>
        <h3>Verified student presence</h3>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>University ID</th><th>Student</th><th>Presence</th></tr></thead>
            <tbody data-presence-roster></tbody>
        </table></div>
        <h3>Doorway crossings requiring reconciliation</h3>
        <p>Selection records instructor observation. Do not assign identity based only on scan order or time.</p>
        <div class="table-responsive"><table class="table">
            <thead><tr><th>Event</th><th>Direction</th><th>Time</th><th>Verified student</th><th>Action</th></tr></thead>
            <tbody data-presence-pending></tbody>
        </table></div>
    </section>
    @endif
    <div class="card station-context">
        <div><span>Class Context</span><strong>{{ $session ? $session->offering->course->course_code.' · '.$session->schedule->start_time.'–'.$session->schedule->end_time : ($classContext === 'ambiguous_schedule' ? 'Ambiguous schedule — review required' : 'No eligible scheduled class') }}</strong></div>
        <div><span>Operating Mode</span><strong>{{ $session ? 'Attendance + occupancy' : 'Identity access + occupancy' }}</strong></div>
    </div>
</div>
<script id="occupancyInitialState" type="application/json">@json($initialState)</script>
@vite(['resources/js/live-monitoring-station.js','resources/js/attendance-multifactor.js','resources/js/occupancy-monitor.js'])
@endsection
@section('extra-styles')
<style>
.station-camera-heading{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px 12px;padding:12px 16px;border-bottom:1px solid var(--vx-border);background:linear-gradient(180deg,var(--vx-surface),var(--vx-surface-raised))}
.station-camera-heading h2{margin:0;font-size:1rem}
.station-camera-heading .btn{margin:0}
[data-camera-station-page] .camera-panel > :is(#multiFactorAttendanceApp,#occupancyMonitorApp){padding-top:8px}
[data-camera-station-page] .camera-panel :is(#attendanceCameraLabel,label:has(>#occupancyVideoInput)){margin-top:0}
.station-hero-actions{display:flex;gap:8px}
.station-hero-actions .station-hero-icon{width:44px;min-height:44px;justify-content:center;padding:0!important;font-size:1.2rem}
.station-hero-actions [data-station-dialog="stationSharingDialog"]{width:auto;padding:0 12px!important;font-size:.8rem;gap:6px}
.station-hero-actions .station-hero-icon i{font-size:1.2rem}
.station-dialog-body{display:grid;gap:14px}
.station-dialog-body p{margin:0;color:var(--vx-text-muted);line-height:1.5}
.station-settings-section{display:grid;gap:10px;min-width:0;padding:14px;border:1px solid var(--vx-border);border-radius:12px;background:var(--vx-surface-muted)}
.station-settings-section h3{margin:0;font-size:.95rem;color:var(--vx-text)}
.station-control-dialog .monitoring-voice-choice{display:grid;gap:6px}
.station-control-dialog .monitoring-voice-choice select{width:100%;max-width:none}
.station-control-dialog .btn[hidden]{display:none!important}
@media(max-width:550px){.station-control-dialog .station-control-actions{flex-direction:row}.station-control-dialog .station-control-actions .btn{flex:0 1 auto}}
.station-control-dialog .station-control-actions{justify-content:flex-start;align-items:center;flex-wrap:wrap;gap:8px;margin:0}
.station-control-dialog .station-control-actions .btn{width:auto;min-height:44px}
.monitoring-kicker{display:block;margin-bottom:6px;color:var(--vx-brand);font-size:.72rem;font-weight:800;letter-spacing:.14em;text-transform:uppercase}.station-context{display:grid;grid-template-columns:minmax(260px,2fr) minmax(220px,1fr)!important;margin-top:14px;padding:0;overflow:hidden}.station-context>div{display:flex;min-height:74px;flex-direction:column;justify-content:center;gap:5px;padding:14px 18px;border-right:1px solid var(--vx-border)}.station-context>div:last-child{border-right:0}.station-context span{color:var(--vx-text-muted);font-size:.7rem;font-weight:750;letter-spacing:.09em;text-transform:uppercase}.station-context strong{font-size:1rem}.station-controls{display:flex;align-items:center;justify-content:space-between;gap:16px}.station-controls::before{display:none}.station-control-copy{display:flex;align-items:center;gap:12px}.station-control-icon{display:grid;width:40px;height:40px;flex:0 0 40px;place-items:center;border-radius:11px;background:var(--vx-brand-soft);color:var(--vx-brand);font-size:1.15rem}.station-control-copy p{margin:4px 0 0;color:var(--vx-text-muted)}.station-control-actions,.occupancy-actions{display:flex;flex-wrap:wrap;gap:8px}.station-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:14px;align-items:start}.camera-panel{min-width:0;overflow:hidden}.monitor-alert{display:flex;min-height:100px;align-items:center;gap:14px;margin:12px 0 14px;padding:16px;border:1px solid;border-left-width:5px;border-radius:14px;box-shadow:0 8px 24px rgba(15,43,32,.07);transition:background .2s ease,border-color .2s ease,transform .2s ease}.monitor-alert-icon{display:grid;width:46px;height:46px;flex:0 0 46px;place-items:center;border-radius:13px;background:var(--vx-surface);font-size:1.4rem}.monitor-alert>div{display:flex;min-width:0;flex-direction:column}.monitor-alert-label{font-size:.68rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase}.monitor-alert strong{margin:2px 0 3px;font-size:clamp(1.1rem,1.5vw,1.4rem);line-height:1.18}.monitor-alert small{font-size:.78rem;line-height:1.35}.monitor-alert-neutral{border-color:var(--vx-border-strong);background:var(--vx-surface-muted);color:var(--vx-text)}.monitor-alert-info{border-color:var(--vx-info-border);background:var(--vx-info-soft);color:var(--vx-info-strong)}.monitor-alert-success{border-color:var(--vx-brand-border-strong);background:var(--vx-brand-soft);color:var(--vx-success-strong)}.monitor-alert-warning{border-color:var(--vx-warning-border);background:var(--vx-warning-soft);color:var(--vx-warning-strong)}.monitor-alert-danger{border-color:var(--vx-danger-border);background:var(--vx-danger-soft);color:var(--vx-danger-strong)}.camera-a-toolbar,.occupancy-toolbar{display:flex;min-height:40px;align-items:center;justify-content:space-between;gap:12px;margin:0 0 8px}.privacy-chip{display:inline-flex;align-items:center;gap:6px;color:#587067;font-size:.72rem;font-weight:700}.camera-panel label{display:block;margin:8px 0 5px;color:#435149;font-size:.76rem;font-weight:680}#attendanceVideoStage,#occupancyVideoStage{position:relative;display:block;width:100%;max-width:100%;aspect-ratio:16/10;overflow:hidden;margin:9px 0 12px;background:#07130f;border:1px solid #cbdad4;border-radius:14px;box-shadow:inset 0 0 0 1px rgba(255,255,255,.04)}#attendanceVideoStage>#attendanceFaceVideo,#attendanceVideoStage>#attendanceOverlay,#occupancyVideoStage>#occupancyVideo,#occupancyVideoStage>#occupancyOverlay{position:absolute;inset:0;display:block;width:100%;height:100%;max-width:none;margin:0;padding:0}#attendanceVideoStage>#attendanceFaceVideo,#occupancyVideoStage>#occupancyVideo{z-index:1;object-fit:contain}#attendanceVideoStage>#attendanceOverlay,#occupancyVideoStage>#occupancyOverlay{z-index:2;pointer-events:none}.automatic-flow{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;list-style:none;margin:12px 0;padding:0}.automatic-flow li{position:relative;display:flex;min-height:52px;align-items:center;padding:10px 9px 10px 36px;border:1px solid var(--vx-border);border-radius:10px;background:var(--vx-surface-faint);color:var(--vx-text-muted);font-size:.76rem;font-weight:700}.camera-a-state{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;padding:0!important;border:0!important;background:transparent!important}.camera-a-state>div{display:flex;min-height:72px;flex-direction:column;justify-content:center;gap:5px;padding:12px 14px;border:1px solid var(--vx-border);border-radius:11px;background:var(--vx-surface-raised)}.camera-a-state .state-wide{grid-column:1/-1}.camera-a-state span{color:var(--vx-text-muted);font-size:.68rem;font-weight:750;letter-spacing:.07em;text-transform:uppercase}.camera-a-state strong{color:var(--vx-text);overflow-wrap:anywhere;font-size:.94rem}.face-confirmation-panel{margin-top:12px;padding:14px;border:1px solid var(--vx-brand-border);border-radius:12px;background:var(--vx-brand-soft)}.face-confirmation-panel p{margin:0 0 10px}.occupancy-counters{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin:12px 0 16px}.occupancy-counter{display:flex;min-height:112px;flex-direction:column;justify-content:center;padding:13px;border:1px solid var(--vx-border);border-radius:14px;background:var(--vx-surface-raised)}.occupancy-counter span{color:var(--vx-text-muted);font-size:.7rem;font-weight:750;letter-spacing:.06em;text-transform:uppercase}.occupancy-counter strong{margin:4px 0;color:var(--vx-success-strong);font-size:2.1rem;line-height:1}.occupancy-counter small{color:var(--vx-text-muted);font-size:.68rem}.occupancy-entered{border-top:4px solid #10b981}.occupancy-exited{border-top:4px solid #38bdf8}.occupancy-current{border-top:4px solid var(--vx-brand)}.camera-context-label{display:flex;align-items:center;justify-content:space-between;gap:12px;margin:8px 0;padding:10px 12px;border:1px solid var(--vx-border);border-radius:10px;background:var(--vx-surface-muted)}.camera-context-label span{color:var(--vx-text-muted);font-size:.68rem;font-weight:750;letter-spacing:.08em;text-transform:uppercase}.counting-line-control{display:grid!important;grid-template-columns:1fr auto;align-items:center;gap:12px}.counting-line-control input{width:150px}.monitor-status{margin:12px 0;padding:12px 14px;border-radius:10px;background:var(--vx-surface-muted);color:var(--vx-text);font-weight:650}.monitor-status.error{background:var(--vx-danger-soft);color:var(--vx-danger-strong)}.recovery-fallback{margin-top:12px;padding:10px;border:1px dashed var(--vx-border-strong);border-radius:8px}.recovery-fallback summary{cursor:pointer;color:var(--vx-text-muted)}@media(max-width:1120px){.station-grid{grid-template-columns:1fr}.monitor-alert strong{font-size:1.35rem}}@media(max-width:900px){.station-controls{align-items:stretch;flex-direction:column}.station-context{grid-template-columns:1fr!important}.station-context>div{min-height:66px;border-right:0;border-bottom:1px solid var(--vx-border)}.station-context>div:last-child{border-bottom:0}.station-control-actions .btn{flex:1}.occupancy-counters{grid-template-columns:1fr}.camera-a-state{grid-template-columns:1fr}.camera-a-state .state-wide{grid-column:auto}}@media(max-width:550px){.automatic-flow{grid-template-columns:1fr 1fr}.monitor-alert{align-items:flex-start}.counting-line-control{grid-template-columns:1fr}.counting-line-control input{width:100%}}
.station-controls::before{display:none!important}
</style>
@endsection
