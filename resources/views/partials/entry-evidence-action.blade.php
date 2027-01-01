@php($entryEvidence = $event->entryEvidence)
@if($entryEvidence?->snapshot_path && (!$entryEvidence->expires_at || $entryEvidence->expires_at->isFuture()))
    <button type="button" class="btn btn-secondary face-evidence-trigger" data-face-evidence-url="{{ route('admin.evidence.entries.show', $entryEvidence) }}"><i class="ri-image-line"></i> View entry image</button>
@elseif($event->direction === 'IN' && $entryEvidence)<span class="muted">Not captured</span>
@elseif($event->direction === 'IN')<span class="muted">Pending</span>
@else<span class="muted">—</span>@endif
