@extends('layouts.admin')
@section('page-title', 'Face Re-enrollment Approvals - VeriFaceX')
@section('header-section', 'Monitoring & Records')
@section('header-page', 'Face Approvals')
@section('header-icon', 'ri-shield-user-line')
@section('content')
<x-page-hero kicker="Biometric administration" title="Face Re-enrollment Approvals" summary="Review Student replacement requests before new templates become active." icon="ri-shield-user-line" id="faceReenrollmentPageTitle">
    <a class="btn btn-secondary" href="{{ route('admin.face-enrollment') }}"><i class="ri-user-smile-line"></i>Assisted Enrollment</a>
</x-page-hero>
@include('admin.partials.monitoring-navigation')
<div class="monitoring-content-panel">
<div class="card approval-notice"><i class="ri-information-line"></i><div><strong>Protected biometric review</strong><p>Review the new photo and comparison outcome before confirming identity through your approved institutional process. Numerical similarity information is confidential. The encrypted review photo is deleted after approval or rejection.</p></div></div>

<div class="card">


<div class="table-container" role="region" tabindex="0" aria-label="Face re-enrollment requests table"><table aria-label="Face re-enrollment requests"><thead><tr><th scope="col">Student</th><th scope="col">Requested<span class="table-secondary">Philippine time (UTC+08:00)</span></th><th scope="col">Face comparison</th><th scope="col">Review Status</th><th scope="col">Actions</th></tr></thead><tbody>
@forelse($requests as $request)
<tr>
    <td><strong class="table-primary">{{ $request->student->full_name }}</strong><span class="table-secondary">{{ $request->student->university_id }}</span><span class="table-secondary">{{ $request->student->academicSection?->display_name ?? 'Not assigned' }}</span></td>
    @php($requestedAt = $request->requested_at->copy()->timezone(config('attendance.schedule_timezone', 'Asia/Manila')))
    @php($reviewedAt = $request->reviewed_at?->copy()->timezone(config('attendance.schedule_timezone', 'Asia/Manila')))
    <td><time datetime="{{ $request->requested_at->toIso8601String() }}" title="Philippine time (UTC+08:00)"><strong class="table-primary">{{ $requestedAt->format('M j, Y') }}</strong><span class="table-secondary">{{ $requestedAt->format('g:i A') }} PHT</span></time></td>
    <td>
        @php($comparison = $comparisons[$request->request_id] ?? null)
        @if($request->status === 'pending')
            @if($comparison)
                <span class="status-badge {{ $comparison['matched'] ? 'status-active' : 'status-warning' }}">{{ $comparison['matched'] ? 'Comparison matched' : 'Review required' }}</span>
            @else
                <span class="table-secondary">Comparison unavailable</span>
            @endif
            @if($request->getRawOriginal('encrypted_reference_image'))
                <details class="table-row-details face-review-preview"><summary aria-haspopup="dialog" data-detail-title="New face submitted by {{ $request->student->full_name }}">View new face</summary>
                    <img src="{{ route('admin.face-reenrollment-requests.reference-image', $request) }}" loading="lazy" alt="New face submitted for administrator review" width="180" height="180">
                    <small>Temporary review photo</small>
                </details>
            @endif
        @else
            <span class="table-secondary">Temporary review data deleted</span>
        @endif
    </td>
    <td><span class="status-badge {{ match($request->status) { 'approved' => 'status-active', 'rejected' => 'status-inactive', 'pending' => 'status-warning', default => 'status-info' } }}">{{ ucfirst($request->status) }}</span><details class="table-row-details"><summary aria-haspopup="dialog" data-detail-title="Review details for {{ $request->student->full_name }}">Details</summary><dl><dt>Reviewed by</dt><dd>{{ $request->reviewer?->full_name ?? '—' }}</dd><dt>Reviewed on</dt><dd>@if($reviewedAt)<time datetime="{{ $request->reviewed_at->toIso8601String() }}">{{ $reviewedAt->format('M j, Y') }} &middot; {{ $reviewedAt->format('g:i A') }} PHT</time>@else &mdash; @endif</dd></dl></details></td>
    <td>@if($request->status === 'pending')<div class="approval-actions table-actions"><form method="POST" action="{{ route('admin.face-reenrollment-requests.approve', $request) }}">@csrf<button class="btn btn-primary" type="submit" data-app-confirm data-confirm-tone="success" data-confirm-kicker="Biometric approval" data-confirm-title="Approve Re-enrollment?" data-confirm-message="The newly submitted facial templates for {{ $request->student->full_name }} will replace the currently active templates." data-confirm-cancel="Review again" data-confirm-label="Approve request" data-confirm-icon="ri-shield-check-line"><i class="ri-check-line"></i>Approve</button></form><form method="POST" action="{{ route('admin.face-reenrollment-requests.reject', $request) }}">@csrf<button class="btn btn-danger" type="submit" data-app-confirm data-confirm-tone="danger" data-confirm-kicker="Reject biometric request" data-confirm-title="Reject Re-enrollment?" data-confirm-message="The replacement request from {{ $request->student->full_name }} will be rejected and the current facial templates will remain active." data-confirm-cancel="Keep reviewing" data-confirm-label="Reject request" data-confirm-icon="ri-close-circle-line"><i class="ri-close-line"></i>Reject</button></form></div>@else<span class="reviewed-time">Reviewed</span>@endif</td>
</tr>
@empty<tr><td colspan="5" class="empty-state empty-state--stacked"><strong>No face re-enrollment requests have been submitted.</strong><span>New replacement requests will appear here for authorized review.</span></td></tr>@endforelse
</tbody></table></div>{{ $requests->withQueryString()->links() }}</div>
</div>
@endsection
@section('extra-styles')<style>.approval-notice{display:flex;align-items:flex-start;gap:13px;border-color:var(--vx-border)!important;background:var(--vx-brand-soft)!important}.approval-notice>i{color:var(--vx-brand-strong);font-size:1.3rem}.approval-notice p{margin:4px 0 0;color:var(--vx-text-muted);font-size:.82rem}.table-container td small{display:block;margin-top:3px;color:#94a3b8}.approval-actions{display:flex;gap:7px}.approval-actions form{margin:0}.reviewed-time{color:#94a3b8;font-size:.76rem}.empty-state{text-align:center}.face-review-preview img{display:block;width:180px;max-width:100%;height:auto;max-height:220px;object-fit:contain;border-radius:12px;margin-top:10px}.face-review-preview small{display:block;margin-top:6px;color:var(--vx-text-muted)}</style>@endsection
