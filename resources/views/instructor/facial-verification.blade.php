@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')

@section('page-title', 'Facial Verification')
@section('header-icon', 'ri-user-search-line')
@section('header-section', 'Monitoring')
@section('header-page', 'Facial Verification')

@section('content')
@include('admin.partials.teaching-navigation')
<div id="facialVerificationApp"
    data-model-path="{{ $modelPath }}"
    data-obstruction-model-path="{{ asset('models/obstruction-detection/verifacex-mask-headwear-yolov8n.onnx') }}"
    data-model-version="{{ $modelVersion }}"
    data-csrf-token="{{ csrf_token() }}"
    data-endpoint-template="{{ route('api.facial-verification.verify', ['student' => '__STUDENT__']) }}"
    data-offerings='@json($offeringOptions)'>
    <x-page-hero kicker="Monitoring" title="Facial Verification" summary="Compare one live face only with the selected, actively enrolled Student. This does not record attendance." icon="ri-user-search-line" id="facialVerificationPageTitle" />
    <p class="verification-note">Local YOLO mask/headwear detection rejects obstructed captures before facial comparison. It does not provide liveness detection.</p>

    <div class="verification-card">
        @if ($offerings->isEmpty())
            <div class="empty-state">No active assigned offerings are available.</div>
        @else
            <div class="form-grid">
                <label>Course offering
                    <select id="verificationOffering"><option value="">Select an offering</option></select>
                </label>
                <label>Actively enrolled Student
                    <select id="verificationStudent" disabled><option value="">Select a Student</option></select>
                </label>
                <label id="verificationCameraLabel" hidden>Camera
                    <select id="verificationCamera"></select>
                </label>
            </div>
            <div class="camera-panel">
                <video id="verificationVideo" autoplay muted playsinline></video>
                <div id="verificationMessage" class="verification-message">Select an offering and Student to begin.</div>
                <div id="verificationResult" class="verification-result" hidden></div>
                <div class="actions">
                    <button type="button" id="startVerificationCamera" class="btn btn-secondary" disabled>Open Camera</button>
                    <button type="button" id="captureVerification" class="btn btn-primary" disabled>Verify Face</button>
                    <button type="button" id="stopVerificationCamera" class="btn btn-secondary" disabled>Close Camera</button>
                </div>
            </div>
        @endif
    </div>
</div>

<style>
    .verification-note { margin: 0 0 20px; color: #64748b; }
    .verification-card { background: white; border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px rgba(15,23,42,.08); }
    .form-grid { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 16px; margin-bottom: 20px; }
    .form-grid label { display: grid; gap: 7px; color: #334155; font-weight: 600; }
    .form-grid select { padding: 10px; border: 1px solid #cbd5e1; border-radius: 8px; background: white; }
    .camera-panel { display: grid; justify-items: center; gap: 14px; }
    #verificationVideo { width: min(100%,640px); min-height: 260px; background: #0f172a; border-radius: 10px; object-fit: cover; }
    .verification-message { color: #475569; }
    .verification-message.error { color: #b91c1c; }
    .verification-result { width: min(100%,640px); padding: 14px; border-radius: 8px; text-align: center; font-weight: 700; }
    .verification-result.match { background: #dcfce7; color: #166534; }
    .verification-result.no-match { background: #fee2e2; color: #991b1b; }
    .actions { display: flex; gap: 10px; flex-wrap: wrap; justify-content: center; }
    .btn { border: 0; border-radius: 8px; padding: 10px 18px; cursor: pointer; }
    .btn:disabled { opacity: .5; cursor: not-allowed; }
    .btn-primary { background: #006341; color: white; }
    .btn-secondary { background: #e2e8f0; color: #334155; }
    @media (max-width: 900px) { .form-grid { grid-template-columns: 1fr; } }
</style>

@vite('resources/js/facial-verification.js')
@endsection
