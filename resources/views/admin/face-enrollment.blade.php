@extends('layouts.admin')

@section('page-title', 'Face Enrollment - VeriFaceX')
@section('header-section', 'Monitoring & Records')
@section('header-page', 'Facial Enrollment')
@section('header-icon', 'ri-user-smile-line')

@section('content')
<div id="facialEnrollmentApp" data-model-path="{{ $modelPath }}" data-obstruction-model-path="{{ asset('models/obstruction-detection/verifacex-mask-headwear-yolov8n.onnx') }}" data-model-version="{{ $modelVersion }}" data-csrf-token="{{ csrf_token() }}">
    <x-page-hero kicker="Biometric administration" title="Student Face Enrollment" summary="Capture one front-facing template with visible facial points and automatic capture." icon="ri-user-smile-line" id="faceEnrollmentPageTitle">
        <dl class="vx-page-hero-stat" aria-label="Capture guidance">
            <div><dt>Front template</dt><dd>1</dd></div>
        </dl>
    </x-page-hero>
@include('admin.partials.monitoring-navigation')
<div class="monitoring-content-panel">

    <div class="consent-notice">
        <span class="notice-icon" aria-hidden="true">!</span>
        <div><strong>Consent prerequisite</strong><p>Enroll only students whose informed biometric consent is documented through the institution's approved external process. VeriFaceX privately stores one numerical template. Student re-enrollment temporarily stores an encrypted front-view reference image for Administrator review. Local YOLO mask/headwear detection and facial visibility checks prevent obstructed samples; certified liveness detection is not provided.</p></div>
    </div>


<div class="card enrollment-list-card">


        <div class="enrollment-toolbar">
            <div><h2>Active students</h2><p>Find a student and start or replace their enrollment.</p></div>

        </div>

<x-filter-panel class="face-student-toolbar" :active="request()->anyFilled(['program', 'year_level', 'section_id', 'enrollment'])">
    <x-slot:search><label for="studentSearch">Search students<span class="search-control"><i class="ri-search-line" aria-hidden="true"></i><input id="studentSearch" type="search" name="search" form="faceDirectoryFilters" class="form-input" placeholder="Name or university ID" value="{{ request('search') }}"></span></label></x-slot:search>
<form id="faceDirectoryFilters" data-dependent-filters="faces" data-filter-url="{{ route('filters.options') }}" method="GET" action="{{ route('admin.face-enrollment') }}" class="face-directory-filters">
    <div class="filter-grid">
        <label>Program<select class="form-input" name="program"><option value="">All programs</option>@foreach($sections->pluck('program')->unique() as $program)<option value="{{ $program }}" @selected(request('program') === $program)>{{ $program }}</option>@endforeach</select></label>
        <label>Year level<select class="form-input" name="year_level"><option value="">All years</option>@foreach($sections->pluck('year_level')->unique()->sort() as $year)<option value="{{ $year }}" @selected((string) request('year_level') === (string) $year)>Year {{ $year }}</option>@endforeach</select></label>
        <label>Section<select class="form-input" name="section_id"><option value="">All sections</option>@foreach($sections as $section)<option value="{{ $section->section_id }}" @selected((string) request('section_id') === (string) $section->section_id)>{{ $section->display_name }}</option>@endforeach</select></label>
        <label>Face enrollment<select class="form-input" name="enrollment"><option value="">All students</option><option value="enrolled" @selected(request('enrollment') === 'enrolled')>Enrolled</option><option value="not_enrolled" @selected(request('enrollment') === 'not_enrolled')>Not enrolled</option></select></label>
    </div>
    <button class="btn btn-primary" type="submit">Apply filters</button>
    <a class="btn btn-secondary" href="{{ route('admin.face-enrollment') }}">Clear filters</a>
</form>
</x-filter-panel>
<p class="table-secondary">{{ $students->total() }} matching students. Face enrollment is available across all sections and year levels.</p>


<div class="table-container" role="region" tabindex="0" aria-label="Student face enrollment table"><table aria-label="Student face enrollment">
            <thead><tr><th scope="col">Student</th><th scope="col">Academic Section</th><th scope="col">Enrollment</th><th scope="col">Actions</th></tr></thead>
            <tbody>
            @forelse($students as $student)
                <tr>
                    <td><strong class="student-name table-primary">{{ $student->full_name }}</strong><span class="university-id table-secondary">{{ $student->university_id }}</span></td>
                    <td>{{ $student->academicSection?->display_name ?? 'Not assigned' }}</td>
                    <td><span class="enrollment-status status-badge {{ $student->embeddings_count > 0 ? 'is-enrolled status-enrolled' : 'is-pending status-warning' }}"><span></span>{{ $student->embeddings_count > 0 ? 'Enrolled' : 'Not enrolled' }}</span><span class="table-secondary"><span class="template-count">{{ $student->embeddings_count }}</span> templates</span></td>
                    <td><div class="enrollment-actions table-actions"><button type="button" class="btn btn-sm btn-primary" data-enroll-student data-student-name="{{ $student->full_name }}" data-enrollment-url="{{ route('admin.face-enrollment.store', $student) }}">{{ $student->embeddings_count > 0 ? 'Re-enroll' : 'Enroll' }}</button></div></td>
                </tr>
            @empty<tr><td colspan="4" class="empty-state">No active Students found.</td></tr>@endforelse
            </tbody>
        </table></div>
        {{ $students->withQueryString()->links() }}
    </div>

    @include('shared.face-enrollment-scanner')

    <div id="faceImageModal" class="modal face-image-modal" role="dialog" aria-modal="true" aria-labelledby="faceImageTitle">
        <div class="modal-content face-image-dialog">
            <div class="modal-header"><div><span class="eyebrow">Protected reference</span><h3 id="faceImageTitle">Enrolled face — <span id="faceImageStudentName"></span></h3></div><button type="button" class="modal-close" data-close-face-image aria-label="Close">&times;</button></div>
            <div class="face-image-body"><img id="faceImagePreview" alt="Protected enrolled face reference"><p><i class="ri-shield-keyhole-line"></i> This private biometric image is available only to authorized Administrators.</p></div>
            <div class="modal-actions"><button type="button" class="btn btn-secondary" data-close-face-image>Close</button></div>
        </div>
    </div>
</div>
</div>
@endsection

@section('extra-styles')
<style>
.face-student-toolbar { padding:16px 24px; margin-bottom:0; border-top:1px solid var(--vx-border); }
.face-student-toolbar .vx-filter-search { max-width:760px; }
.face-student-toolbar input[type="search"] { min-height:44px; }
.face-student-toolbar .vx-filter-toggle { min-height:44px; }
.face-directory-filters { padding:16px 0 0; }
@media(max-width:640px) { .face-student-toolbar { padding:14px 16px; } }
.face-directory-filters .filter-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 12px; }
.face-directory-filters label { display: grid; gap: 6px; min-width: 0; font-size: .8rem; font-weight: 600; }
.face-directory-filters .form-input { width: 100%; min-width: 0; }
@media(max-width:900px) { .face-directory-filters .filter-grid { grid-template-columns: repeat(2,minmax(0,1fr)); } }
@media(max-width:600px) { .face-directory-filters { padding: 12px; } .face-directory-filters .filter-grid { grid-template-columns: 1fr; } }

.enrollment-toolbar p{margin:0;color:var(--vx-text-muted)}.modal .eyebrow{font-size:.72rem;font-weight:800;letter-spacing:.12em;text-transform:uppercase;color:var(--vx-brand-strong)}.consent-notice{display:flex;gap:12px;align-items:flex-start;background:var(--vx-warning-soft);border:1px solid var(--vx-warning-border);color:var(--vx-warning-strong);padding:14px 16px;border-radius:14px;margin-bottom:20px}.consent-notice p{margin:3px 0 0;color:var(--vx-warning-strong);font-size:.88rem}.notice-icon{display:grid;place-items:center;flex:0 0 24px;width:24px;height:24px;border-radius:50%;background:var(--vx-warning);color:var(--vx-surface);font-weight:900}.enrollment-list-card{overflow:hidden}.enrollment-toolbar{display:flex;align-items:center;justify-content:space-between;gap:20px;padding:22px 24px;border-bottom:1px solid var(--vx-border)}.enrollment-toolbar h2{font-size:1.05rem;margin:0 0 4px}.search-form{display:flex;gap:8px;width:min(440px,100%)}.search-form .form-input{margin:0}.university-id{font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:.85rem;color:var(--vx-text-secondary)}.student-name{color:var(--vx-text)}.enrollment-status{display:inline-flex;align-items:center;gap:7px;padding:5px 9px;border-radius:999px;font-size:.76rem;font-weight:800;white-space:nowrap}.enrollment-status span{width:7px;height:7px;border-radius:50%}.enrollment-status.is-enrolled{background:var(--vx-brand-soft);color:var(--vx-success-strong)}.enrollment-status.is-enrolled span{background:var(--vx-brand)}.enrollment-status.is-pending{background:var(--vx-surface-muted);color:var(--vx-text-muted)}.enrollment-status.is-pending span{background:var(--vx-text-soft)}.template-count{font-weight:800;color:var(--vx-text-secondary)}.enrollment-modal{width:min(980px,calc(100vw - 32px));max-width:980px;padding:0;overflow:hidden}.enrollment-modal-header{padding:22px 24px;border-bottom:1px solid var(--vx-border)}.enrollment-modal-header h3{margin:3px 0 0;font-size:1.25rem}.capture-layout{display:grid;grid-template-columns:minmax(0,1.7fr) minmax(230px,.7fr);gap:22px;padding:22px 24px}.camera-toolbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:9px;color:var(--vx-text-secondary);font-size:.8rem;font-weight:800}.camera-toolbar span{display:flex;align-items:center;gap:7px}.camera-toolbar i{width:8px;height:8px;border-radius:50%;background:#10b981;box-shadow:0 0 0 4px #d1fae5}.camera-toolbar select{width:auto;min-width:170px;padding:7px 10px}.enrollment-camera-stage{position:relative;width:100%;overflow:hidden;border:1px solid #1e293b;border-radius:16px;background:#020617;aspect-ratio:4/3;box-shadow:0 16px 36px rgba(15,23,42,.16)}.camera-preview,.enrollment-overlay{position:absolute;inset:0;width:100%;height:100%;object-fit:cover}.enrollment-overlay{pointer-events:none}.face-position-guide{position:absolute;left:50%;top:48%;width:40%;height:66%;transform:translate(-50%,-50%);border:2px dashed rgba(255,255,255,.82);border-radius:48%;box-shadow:0 0 0 999px rgba(2,6,23,.22);pointer-events:none}.camera-tip{position:absolute;bottom:14px;left:50%;transform:translateX(-50%);padding:7px 12px;border:1px solid rgba(255,255,255,.18);border-radius:999px;background:rgba(15,23,42,.72);backdrop-filter:blur(8px);color:#fff;font-size:.73rem;font-weight:700;white-space:nowrap}.capture-panel{display:flex;flex-direction:column;justify-content:space-between;padding:5px 0}.pose-stepper{display:grid;gap:0}.pose-step{position:relative;display:flex;gap:12px;min-height:72px;color:#94a3b8}.pose-step:not(:last-child)::after{content:"";position:absolute;left:15px;top:34px;bottom:4px;width:2px;background:#e2e8f0}.pose-step>span{position:relative;z-index:1;display:grid;place-items:center;flex:0 0 32px;width:32px;height:32px;border:2px solid #cbd5e1;border-radius:50%;background:#fff;font-size:.78rem;font-weight:900}.pose-step strong,.pose-step small{display:block}.pose-step strong{margin-top:1px;color:#475569}.pose-step small{margin-top:3px;font-size:.75rem}.pose-step.is-current>span{border-color:#059669;background:#059669;color:#fff;box-shadow:0 0 0 5px #d1fae5}.pose-step.is-current strong{color:#047857}.pose-step.is-complete>span{border-color:#10b981;background:#ecfdf5;color:#047857}.pose-step.is-complete:not(:last-child)::after{background:#6ee7b7}.capture-status{padding:14px;border:1px solid #dbeafe;border-radius:12px;background:#f8fafc}.capture-progress{margin:0 0 4px;font-size:.74rem;font-weight:800;text-transform:uppercase;letter-spacing:.07em;color:#64748b}.pose-instruction{font-weight:800;color:#0f172a;margin:0}.enrollment-message{min-height:20px;margin:7px 0 0;font-size:.8rem;line-height:1.4;color:#475569}.enrollment-message.error{color:#b91c1c}.modal-actions{display:flex;justify-content:flex-end;gap:10px;padding:16px 24px;border-top:1px solid #e2e8f0;background:#f8fafc}.sr-only{position:absolute;width:1px;height:1px;padding:0;margin:-1px;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0}@media(max-width:760px){.enrollment-toolbar{align-items:flex-start;flex-direction:column}.search-form{width:100%}.capture-layout{grid-template-columns:1fr;padding:16px}.pose-stepper{grid-template-columns:repeat(3,1fr);gap:8px}.pose-step{min-height:0;display:block;text-align:center}.pose-step:not(:last-child)::after{left:calc(50% + 18px);right:calc(-50% + 18px);top:15px;bottom:auto;width:auto;height:2px}.pose-step>span{margin:0 auto 7px}.pose-step small{display:none}.modal-actions{padding:14px 16px;flex-wrap:wrap}.modal-actions .btn{flex:1}.enrollment-modal-header{padding:18px 16px}}
.enrollment-actions{display:flex;align-items:center;gap:8px;white-space:nowrap}.face-image-modal{z-index:2000;align-items:center;justify-content:center;padding:20px;background:rgba(15,23,42,.72);backdrop-filter:blur(5px)}.face-image-dialog{display:block;width:min(520px,calc(100vw - 32px));padding:0;overflow:hidden;text-align:left;border-radius:18px}.face-image-dialog .modal-header{display:flex;align-items:center;justify-content:space-between;padding:20px 22px;border-bottom:1px solid var(--vx-border)}.face-image-dialog h3{margin:4px 0 0;font-size:1.05rem}.face-image-dialog .modal-close{display:grid;place-items:center;width:38px;height:38px;padding:0;border:1px solid var(--vx-border);border-radius:10px;background:var(--vx-surface);color:var(--vx-text-secondary)}.face-image-body{padding:22px}.face-image-body img{display:block;width:min(100%,360px);aspect-ratio:1;object-fit:cover;margin:0 auto;border:1px solid var(--vx-border-strong);border-radius:16px;background:var(--vx-surface-muted);box-shadow:0 14px 32px rgba(15,23,42,.16)}.face-image-body p{display:flex;align-items:flex-start;gap:8px;margin:16px 0 0;color:var(--vx-text-muted);font-size:.8rem;line-height:1.5}.face-image-body p i{color:var(--vx-brand-strong);font-size:1rem}
#enrollModal{align-items:center;justify-content:center;padding:20px;overflow-y:auto;background:rgba(15,23,42,.68);backdrop-filter:blur(5px)}
#enrollModal .enrollment-modal{display:block;width:min(980px,calc(100vw - 40px));max-width:980px;max-height:calc(100vh - 40px);margin:auto;padding:0;text-align:left;overflow:auto;border-radius:18px;box-shadow:0 24px 70px rgba(2,6,23,.32)}
#enrollModal .enrollment-modal-header{display:flex;justify-content:space-between;align-items:center;margin:0;padding:22px 24px;border-bottom:1px solid var(--vx-border)}
#enrollModal .modal-close{display:grid;place-items:center;width:40px;height:40px;padding:0;border:1px solid var(--vx-border);border-radius:10px;color:var(--vx-text-secondary);background:var(--vx-surface)}
#enrollModal .capture-layout{display:grid;grid-template-columns:minmax(0,1.7fr) minmax(230px,.7fr);gap:22px;padding:22px 24px}
#enrollModal .enrollment-camera-stage{min-width:0}
#enrollModal .camera-preview,#enrollModal .enrollment-overlay{display:block}
#enrollModal .modal-actions{display:flex;justify-content:flex-end;gap:10px;margin:0;padding:16px 24px;border-top:1px solid var(--vx-border);background:var(--vx-surface-raised)}
#enrollModal .modal-actions .btn{padding:10px 18px}
@media(max-width:760px){#enrollModal{padding:8px;align-items:flex-start}#enrollModal .enrollment-modal{width:calc(100vw - 16px);max-height:calc(100vh - 16px);border-radius:14px}#enrollModal .capture-layout{grid-template-columns:1fr;padding:16px}#enrollModal .modal-actions{padding:14px 16px;flex-wrap:wrap}#enrollModal .modal-actions .btn{flex:1}#enrollModal .enrollment-modal-header{padding:18px 16px}}
</style>
@endsection

@section('extra-scripts')
@vite('resources/js/facial-enrollment.js')
<script>
document.addEventListener('DOMContentLoaded',()=>{const modal=document.getElementById('faceImageModal');const image=document.getElementById('faceImagePreview');const name=document.getElementById('faceImageStudentName');const close=()=>{modal.style.display='none';image.removeAttribute('src');};document.querySelectorAll('[data-view-face]').forEach(button=>button.addEventListener('click',()=>{name.textContent=button.dataset.studentName;image.src=button.dataset.imageUrl;modal.style.display='flex';}));document.querySelectorAll('[data-close-face-image]').forEach(button=>button.addEventListener('click',close));document.addEventListener('keydown',event=>{if(event.key==='Escape'&&modal.style.display==='flex')close();});});
</script>
@endsection
