@extends('layouts.admin')
@section('page-title', 'Password Approvals - VeriFaceX')
@section('header-section', 'Monitoring & Records')
@section('header-page', 'Password Approvals')
@section('header-icon', 'ri-key-2-line')
@section('content')
<x-page-hero kicker="Monitoring & Records" title="Password Approvals" summary="Review student password change requests and previous decisions. First-time password changes do not require approval." icon="ri-key-2-line" id="passwordApprovalsTitle" />
@include('admin.partials.monitoring-navigation')
<div class="monitoring-content-panel password-approvals">
    <section class="monitoring-metrics" aria-label="Password request summary">
        @foreach(['pending' => ['Pending review', 'ri-time-line', 'warning'], 'approved' => ['Approved', 'ri-check-line', 'positive'], 'used' => ['Completed', 'ri-lock-password-line', 'neutral'], 'rejected' => ['Rejected', 'ri-close-circle-line', 'danger']] as $key => [$label, $icon, $tone])
            <x-monitoring-metric :label="$label" :value="(int) ($counts[$key] ?? 0)" :icon="$icon" :tone="$tone" />
        @endforeach
    </section>
    <form method="GET" action="{{ route('admin.password-change-approvals.index') }}" class="password-approval-filters" role="search" aria-label="Filter password requests">
        <label for="passwordRequestSearch">Search student<input id="passwordRequestSearch" class="form-input" name="search" value="{{ $search }}" placeholder="Name or university ID" maxlength="120"></label>
        <label for="passwordRequestStatus">Request status<select id="passwordRequestStatus" class="form-input" name="status">@foreach(['pending' => 'Pending review', 'approved' => 'Approved', 'used' => 'Completed', 'rejected' => 'Rejected', 'all' => 'All requests'] as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach</select></label>
        <div class="password-filter-actions"><button class="btn btn-primary" type="submit"><i class="ri-search-line" aria-hidden="true"></i> Apply filters</button><a class="btn btn-secondary" href="{{ route('admin.password-change-approvals.index') }}">Reset</a></div>
    </form>
    <section class="card" aria-labelledby="passwordRequestListTitle">
        <div class="card-header password-request-header">
            <div><h3 class="card-title" id="passwordRequestListTitle">Password change requests</h3><p class="table-secondary">
                @if($requests->total())
                    Showing {{ $requests->firstItem() }}–{{ $requests->lastItem() }} of {{ $requests->total() }} matching requests
                @else
                    No requests to display
                @endif
            </p></div>
            @if($pendingCount > 0)
            <form method="POST" action="{{ route('admin.password-change-approvals.approve-all') }}">@csrf
                <button type="submit" class="btn btn-secondary" data-app-confirm data-confirm-title="Approve all pending password changes?" data-confirm-message="Approve all {{ $pendingCount }} pending requests, including those outside the current filters. Students must still enter their current password and choose a new password in My Profile." data-confirm-label="Approve all pending" data-confirm-tone="success"><i class="ri-check-double-line" aria-hidden="true"></i> Approve all pending ({{ $pendingCount }})</button>
            </form>
            @endif
        </div>
        <div class="table-container" role="region" tabindex="0" aria-label="Password change requests"><table aria-label="Password change requests">
            <thead><tr><th scope="col">Student</th><th scope="col">Requested</th><th scope="col">Status</th><th scope="col">Review details</th><th scope="col">Actions</th></tr></thead><tbody>
            @forelse($requests as $item)
                <tr><td><strong class="table-primary">{{ $item->student->full_name }}</strong><code class="id-badge">{{ $item->student->university_id }}</code><span class="table-secondary">{{ $item->student->academicSection?->display_name ?? 'No section assigned' }}</span></td>
                <td><strong class="table-primary">{{ $item->requested_at->format('M j, Y') }}</strong><span class="table-secondary"><i class="ri-time-line" aria-hidden="true"></i> {{ $item->requested_at->format('g:i A') }}</span></td>
                <td><span class="status-badge {{ match($item->status) { 'pending' => 'status-warning', 'approved' => 'status-active', 'rejected' => 'status-inactive', default => 'status-info' } }}">{{ $item->status === 'used' ? 'Completed' : ($item->status === 'pending' ? 'Pending review' : ucfirst($item->status)) }}</span></td>
                <td><strong class="table-primary">{{ $item->reviewer?->full_name ?? ($item->status === 'pending' ? 'Awaiting review' : '—') }}</strong><span class="table-secondary">{{ $item->reviewed_at?->format('M j, Y · g:i A') ?? 'No decision recorded' }}</span>@if($item->used_at)<span class="table-secondary">Changed {{ $item->used_at->format('M j, Y · g:i A') }}</span>@endif</td>
                <td>@if($item->status === 'pending')<div class="table-actions password-request-actions">
                    <form method="POST" action="{{ route('admin.password-change-approvals.approve', $item->request_id) }}">@csrf<button class="btn btn-primary btn-sm" type="submit" aria-label="Approve password change for {{ $item->student->full_name }}" data-app-confirm data-confirm-title="Approve password change?" data-confirm-message="Allow {{ $item->student->full_name }} ({{ $item->student->university_id }}) to change their password once in My Profile. Their current password remains active until they change it." data-confirm-label="Approve request" data-confirm-tone="success"><i class="ri-check-line" aria-hidden="true"></i> Approve</button></form>
                    <form method="POST" action="{{ route('admin.password-change-approvals.reject', $item->request_id) }}">@csrf<button class="btn btn-secondary btn-sm" type="submit" aria-label="Reject password change for {{ $item->student->full_name }}" data-app-confirm data-confirm-title="Reject password change?" data-confirm-message="Reject the request from {{ $item->student->full_name }} ({{ $item->student->university_id }}). Their current password remains active and they can request permission again." data-confirm-label="Reject request" data-confirm-tone="danger">Reject</button></form>
                </div>@else<span class="table-secondary">{{ match($item->status) { 'approved' => 'Waiting for student to change password', 'used' => 'Password change completed', default => 'Request closed' } }}</span>@endif</td></tr>
            @empty
                <tr><td colspan="5" class="empty-state empty-state--stacked"><i class="{{ $status === 'pending' && $search === '' ? 'ri-checkbox-circle-line' : 'ri-search-line' }}" aria-hidden="true"></i><strong>{{ $status === 'pending' && $search === '' ? 'All caught up' : 'No matching requests' }}</strong><span>{{ $status === 'pending' && $search === '' ? 'There are no password change requests waiting for review. First-time changes do not need approval.' : 'No password change requests match these filters.' }}</span>@if($search !== '' || $status !== 'pending')<a class="btn btn-secondary" href="{{ route('admin.password-change-approvals.index') }}">Clear filters</a>@else<a class="btn btn-secondary" href="{{ route('admin.password-change-approvals.index', ['status' => 'all']) }}">View request history</a>@endif</td></tr>
            @endforelse
            </tbody></table></div>
        <div class="password-request-pagination">{{ $requests->withQueryString()->links() }}</div>
    </section>
</div>
@endsection
@section('extra-styles')
<style>
.password-approval-filters{display:grid;grid-template-columns:minmax(220px,1fr) minmax(180px,240px) auto;align-items:end;gap:12px;margin-bottom:20px;padding:16px;border:1px solid var(--vx-border);border-radius:10px;background:var(--vx-surface-muted)}
.password-approval-filters label{display:grid;gap:6px;min-width:0;font-size:.8rem;font-weight:600;color:var(--vx-text-muted)}
.password-approval-filters .form-input{margin:0;width:100%;min-width:0}
.password-filter-actions,.password-request-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.password-approvals .password-request-header{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;padding:4px 0 16px}
.password-request-header .table-secondary{margin-top:4px}.password-approvals table{min-width:850px}.password-approvals td{vertical-align:top}.password-approvals th:first-child{width:26%}.password-request-pagination{padding-top:16px}
.password-approvals table:has(.empty-state){min-width:0}.password-approvals table:has(.empty-state) thead{display:none}
@media(max-width:1000px){.password-approval-filters{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}.password-filter-actions{grid-column:1/-1}}
@media(max-width:540px){.password-approval-filters{grid-template-columns:minmax(0,1fr);padding:12px}.password-filter-actions .btn{flex:1}.password-request-header>form,.password-request-header>form>.btn{width:100%}}
</style>
@endsection
