@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')
@section('page-title', 'Authorized Camera Viewer')
@section('header-section', 'Monitoring')
@section('header-page', 'Live Camera Viewer')
@section('header-icon', 'ri-live-line')
@section('content')
<x-page-hero kicker="Authorized viewing" title="{{ $session->room->room_name }} · Live Cameras" summary="View-only classroom video for the owning instructor and administrators. The station operator must explicitly start sharing." icon="ri-live-line" />
<section class="card camera-viewer" data-camera-sharing data-mode="viewer" data-url="{{ route('camera-stream.exchange', $session) }}">
    <div><strong>{{ $session->offering->course->course_code }} · {{ $session->offering->instructor->full_name }}</strong>
        <p>No audio or recording is provided. Remote viewing cannot operate attendance controls or cameras.</p>
        <button type="button" class="btn btn-primary" data-stream-start>Connect to live cameras</button>
        <button type="button" class="btn btn-secondary" data-stream-stop disabled>Disconnect</button>
        <p data-stream-status role="status" aria-live="polite">Disconnected. The camera computer must remain online.</p>
    </div>
    <div class="camera-viewer-grid">
        <section><h2>Camera A · Verification</h2><video data-stream-camera="0" autoplay muted playsinline controls aria-label="Camera A live video"></video></section>
        <section><h2>Camera B · Entry / Exit</h2><video data-stream-camera="1" autoplay muted playsinline controls aria-label="Camera B live video"></video></section>
    </div>
</section>
@vite('resources/js/camera-sharing.js')
@endsection
@section('extra-styles')
<style>
.camera-viewer { padding: 18px; }
.camera-viewer-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
.camera-viewer-grid section { min-width: 0; }
.camera-viewer-grid h2 { font-size: 1rem; }
.camera-viewer-grid video { width: 100%; aspect-ratio: 16 / 10; object-fit: contain; background: #07130f; border-radius: 12px; }
@media (max-width: 900px) { .camera-viewer-grid { grid-template-columns: 1fr; } }
</style>
@endsection
