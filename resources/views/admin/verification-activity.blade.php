@extends('layouts.admin')

@section('page-title', 'Verification Activity - VeriFaceX')
@section('header-section', 'Monitoring & Records')
@section('header-page', 'Verification Activity')
@section('header-icon', 'ri-shield-check-line')

@section('content')
<x-page-hero kicker="Security audit trail" title="Verification Activity" summary="Every barcode/QR scan and facial verification outcome, including scheduled attendance and off-schedule access." icon="ri-shield-check-line" id="verificationActivityPageTitle">
    <a class="btn btn-secondary" href="{{ route('admin.attendance-logs') }}"><i class="ri-file-list-line"></i> Attendance Records</a>
</x-page-hero>
@include('admin.partials.monitoring-navigation')
<div class="monitoring-content-panel">

<section class="monitoring-metrics" aria-label="Verification activity summary">
@foreach(['total' => ['All activity','ri-pulse-line'], 'accepted' => ['Accepted','ri-checkbox-circle-line'], 'rejected' => ['Rejected','ri-close-circle-line'], 'mismatches' => ['Face mismatches','ri-user-unfollow-line'], 'off_schedule' => ['Off-schedule','ri-time-line']] as $key => [$label, $icon])
<x-monitoring-metric :label="$label" :value="$summary[$key]" :icon="$icon" :tone="in_array($key, ['rejected', 'mismatches']) ? 'danger' : ($key === 'off_schedule' ? 'warning' : 'positive')" />
@endforeach
</section>

<x-filter-panel :active="request()->anyFilled(['type', 'result', 'context', 'student_id', 'date_from', 'date_to'])">
<div class="card filter-card">
    <form data-dependent-filters="verification" data-filter-url="{{ route('filters.options') }}" method="GET" action="{{ route('admin.verification-activity') }}" class="filter-grid">
        <label>Verification<select name="type" class="form-input"><option value="">Barcode and Face</option>@foreach($types as $type)<option value="{{ $type->type_name }}" @selected(request('type') === $type->type_name)>{{ $type->type_name === 'Face' ? 'Facial Recognition (includes completed multi-verification)' : 'Barcode' }}</option>@endforeach</select></label>
        <label>Outcome<select name="result" class="form-input"><option value="">All outcomes</option><option value="accepted" @selected(request('result') === 'accepted')>Accepted</option><option value="rejected" @selected(request('result') === 'rejected')>Rejected</option></select></label>
        <label>Context<select name="context" class="form-input"><option value="">Scheduled and off-schedule</option><option value="scheduled" @selected(request('context') === 'scheduled')>Scheduled class</option><option value="off_schedule" @selected(request('context') === 'off_schedule')>Off-schedule</option></select></label>
        <label>Student<select name="student_id" class="form-input"><option value="">All students</option>@foreach($students as $student)<option value="{{ $student->user_id }}" @selected((string) request('student_id') === (string) $student->user_id)>{{ $student->university_id }} — {{ $student->full_name }}</option>@endforeach</select></label>
        <label>From<input type="date" name="date_from" class="form-input" value="{{ request('date_from') }}"></label>
        <label>To<input type="date" name="date_to" class="form-input" value="{{ request('date_to') }}"></label>
        <div class="filter-actions"><button class="btn btn-primary"><i class="ri-filter-3-line"></i> Apply</button><a class="btn btn-secondary" href="{{ route('admin.verification-activity') }}">Clear</a></div>
    </form>
</div>
</x-filter-panel>


<div class="card activity-table-card">


    <div class="card-header"><div><h2 class="card-title">Chronological activity</h2><p>Newest verification events appear first. Facial similarity scores, biometric descriptors and raw barcode values are confidential; only verification outcomes are displayed.</p></div><span class="record-count">{{ $logs->total() }} records</span></div>

<div class="table-container" role="region" tabindex="0" aria-label="Verification activity table"><table class="activity-table" aria-label="Verification activity">
        <thead><tr><th scope="col">Date / Time</th><th scope="col">Student</th><th scope="col">Verification stage</th><th scope="col">Result / Failure reason</th><th scope="col">Class Context</th><th scope="col">Face Evidence</th></tr></thead>
        <tbody>
        @forelse($logs as $log)
            @php
                $stage = $stages[$log->verification_id];
                $metadata = is_array($log->metadata) ? $log->metadata : [];
                $metadataRoom = isset($metadata['room_id']) ? $rooms->get((int) $metadata['room_id']) : null;
                $room = $log->session?->room ?? $log->device?->room ?? $metadataRoom;
                $metadataInstructor = isset($metadata['instructor_id']) ? $instructors->get((int) $metadata['instructor_id']) : null;
                $instructor = $log->session?->opener ?? $metadataInstructor;
                $scheduled = $log->session_id !== null;
                $displayTime = $log->verified_at?->copy()->timezone('Asia/Manila');
            @endphp
            <tr>
                <td class="time-cell"><strong>{{ $displayTime?->format('M j, Y') ?? '—' }}</strong><span>{{ $displayTime?->format('g:i:s A') ?? '—' }} <small>PHT</small></span></td>
                <td>@if($log->user)<strong class="table-primary">{{ $log->user->full_name }}</strong><span class="table-secondary">{{ $log->user->university_id }}</span>@else<span class="muted">Unresolved ID</span>@endif</td>
                <td><span class="status-badge {{ $stage['complete'] ? 'status-active' : 'status-info' }}">{{ $stage['stage'] }}</span><details class="table-row-details"><summary aria-haspopup="dialog">Stage details</summary><p>{{ $stage['detail'] }}</p><dl><dt>Recorded factor</dt><dd>{{ $stage['factor'] }}</dd><dt>Event ID</dt><dd>{{ $log->verification_id }}</dd></dl></details></td>
                <td><span class="status-badge {{ match($log->result->value) { 'accepted' => 'status-active', 'rejected', 'error' => 'status-inactive', default => 'status-info' } }}">{{ $stage['result'] }}</span>@if($stage['reason'])<span class="table-secondary verification-reason"><strong>Reason:</strong> {{ $stage['reason'] }}</span>@if($stage['reason'] === 'Face enrollment required')<span class="table-secondary">Facial matching not performed</span>@endif @endif</td>
                <td>@if($log->session?->offering?->course)<strong class="table-primary">{{ $log->session->offering->course->course_code }}</strong>@endif<span class="table-secondary">{{ $room?->room_name ?? 'Room unavailable' }}</span><div class="table-meta"><span class="context-badge {{ $scheduled ? 'scheduled' : 'off-schedule' }}">{{ $scheduled ? 'Scheduled class' : 'Off-schedule' }}</span></div><details class="table-row-details"><summary aria-haspopup="dialog">Details</summary><dl><dt>Instructor</dt><dd>{{ $instructor?->full_name ?? 'Not available' }}</dd></dl></details></td>
                <td>
                    @if($log->evidence?->snapshot_path && (!$log->evidence->expires_at || $log->evidence->expires_at->isFuture()))
                        <button type="button" class="btn btn-secondary face-evidence-trigger" data-face-evidence-url="{{ route('admin.evidence.verifications.show', $log->evidence) }}"><i class="ri-image-line"></i> View face</button>
                    @elseif($log->type?->type_name === 'Face')<span class="muted">Not captured</span>@else<span class="muted">—</span>@endif
                </td>
            </tr>
        @empty<tr><td colspan="6" class="empty-state empty-state--stacked"><i class="ri-inbox-line"></i><strong>No verification activity found</strong><span>Try clearing or changing the selected filters.</span></td></tr>@endforelse
        </tbody>
    </table></div>
    {{ $logs->withQueryString()->links() }}
</div>
@include('partials.face-evidence-dialog')
</div>
@endsection

@section('extra-styles')
<style>
.card-header p{color:#64748b;margin-top:5px}.filter-card{padding:18px;border-color:#dbe7e1}.filter-grid{display:grid;grid-template-columns:repeat(3,minmax(150px,1fr));gap:14px;align-items:end}.filter-grid label{display:flex;flex-direction:column;gap:6px;color:#475569;font-size:.78rem;font-weight:700}.filter-actions{display:flex;gap:8px}.activity-table-card{padding:0;overflow:hidden}.activity-table-card .card-header{padding:20px;margin:0;border-bottom:1px solid #e5ede9}.record-count{background:#ecfdf5;color:#047857;border:1px solid #a7f3d0;border-radius:999px;padding:6px 11px;font-size:.75rem;font-weight:800}.activity-table th{white-space:nowrap;background:#f7faf8}.activity-table td{vertical-align:middle}.activity-table tbody tr:hover{background:#f8fcfa}.time-cell strong,.time-cell span{display:block;white-space:nowrap}.time-cell span,.muted{color:#94a3b8}.time-cell small{font-size:.65rem;font-weight:800;letter-spacing:.04em}.activity-type,.outcome,.context-badge{display:inline-flex;align-items:center;gap:6px;border-radius:999px;padding:5px 9px;font-size:.72rem;font-weight:800;white-space:nowrap}.type-barcode{background:#eff6ff;color:#1d4ed8}.type-face{background:#f0fdf4;color:#15803d}.outcome-accepted{background:#dcfce7;color:#166534}.outcome-rejected{background:#fee2e2;color:#991b1b}.context-badge.scheduled{background:#eef2ff;color:#4338ca}.context-badge.off-schedule{background:#fff7ed;color:#c2410c}@media(max-width:1100px){.filter-grid{grid-template-columns:repeat(2,1fr)}}@media(max-width:700px){.activity-header{align-items:flex-start;flex-direction:column}.filter-actions{grid-column:1/-1}}
</style>
@endsection
