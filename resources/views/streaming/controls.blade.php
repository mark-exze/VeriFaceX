@if(config('streaming.enabled') && $session?->status === 'open')
<section @class(['card' => empty($inStationDialog), 'table-detail-dialog-content station-dialog-body' => !empty($inStationDialog)]) data-camera-sharing data-mode="publisher" data-url="{{ route('camera-stream.exchange', $session) }}" style="padding:18px">
    @empty($inStationDialog)<h2 class="card-title">Authorized live viewing</h2>@endempty
    <p>Share Camera A and B with the owning instructor and administrators. No audio or recording is provided. Only share when classroom viewing is authorized.</p>
    <div class="station-control-actions">
        <button type="button" class="btn btn-primary" data-stream-start>Start sharing cameras</button>
        <button type="button" class="btn btn-secondary" data-stream-stop disabled>Stop sharing</button>
        <a class="btn btn-secondary" href="{{ route('camera-stream.show', $session) }}" target="_blank" rel="noopener">Open view-only page</a>
    </div>
    <p data-stream-status role="status" aria-live="polite">Sharing is off. Viewers must sign in on the same VeriFaceX site.</p>
</section>
@vite('resources/js/camera-sharing.js')
@endif
