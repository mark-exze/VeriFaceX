@extends('layouts.admin')
@section('page-title', 'Manage Instructors - VeriFaceX')
@section('header-section', 'User Management')
@section('header-page', 'Instructors')
@section('header-icon', 'ri-team-line')
@section('content')
@if($credential = session('created_instructor_credentials'))
<section class="instructor-credential-notice" aria-labelledby="instructorCredentialTitle">
<div class="instructor-credential-icon" aria-hidden="true"><i class="ri-key-2-line"></i></div>
<div class="instructor-credential-copy"><span>Temporary access generated</span><h2 id="instructorCredentialTitle">{{ $credential['name'] }}</h2><p>{{ ($credential['email_sent'] ?? false) ? 'The email was accepted by the transport; delivery is unconfirmed. The password is shown once below.' : 'Email acceptance failed or the outcome is unknown. Save this password now; it is shown only on this page load.' }}</p></div>
<div class="instructor-credential-value"><span>{{ $credential['university_id'] }}</span><code>{{ $credential['temporary_password'] }}</code></div>
</section>
@endif
<x-page-hero kicker="User management" title="Manage Instructors" summary="Manage instructor identities, teaching access, and account security." icon="ri-team-line" id="facultyPageTitle">
    <dl class="vx-page-hero-stat directory-hero-stats" aria-label="Instructor account summary">
        <div><dt>Total</dt><dd><strong>{{ number_format($facultySummary['total']) }}</strong><span>{{ Str::plural('instructor', $facultySummary['total']) }}</span></dd></div>
        <div><dt><i class="ri-checkbox-circle-fill" aria-hidden="true"></i>Active</dt><dd>{{ number_format($facultySummary['active']) }} Active</dd></div>
        <div><dt><i class="ri-forbid-2-line" aria-hidden="true"></i>Inactive</dt><dd>{{ number_format($facultySummary['inactive']) }} Inactive</dd></div>
    </dl>
</x-page-hero>
@include('admin.partials.section-tabs')
<div class="card faculty-directory">


<div class="card-header management-header"><div class="management-actions"><button class="btn btn-primary" type="button" data-open-modal="instructorAddModal"><i class="ri-user-add-line"></i> Add Instructor</button>
<div class="faculty-selection-actions"><span class="selection-count" aria-live="polite"><strong id="selectedInstructorCount">0</strong> selected</span>
<button type="button" class="btn btn-danger" id="bulkInstructorDeactivate" disabled><i class="ri-user-unfollow-line"></i> Deactivate active</button>
<button type="button" class="btn btn-primary" id="bulkInstructorReactivate" disabled><i class="ri-user-follow-line"></i> Reactivate inactive</button></div></div></div>
<form id="bulkInstructorForm" method="POST" action="{{ route('admin.faculty.bulk-status') }}" hidden>@csrf @method('PUT')<input type="hidden" name="status" id="bulkInstructorStatus"><div id="bulkInstructorInputs"></div><button type="submit" id="bulkInstructorSubmit" data-app-confirm data-confirm-title="Update selected Instructor accounts?" data-confirm-message="Only selected accounts with a different status will change. Teaching and attendance history will be preserved." data-confirm-label="Confirm update">Confirm</button></form>
<x-filter-panel :active="request()->anyFilled(['status', 'sort', 'direction'])">
<x-slot:search>
<label class="filter-search"><span>Search instructors</span><span class="search-control"><i class="ri-search-line" aria-hidden="true"></i><input type="search" name="search" form="admin-instructor-filters" class="form-input" value="{{ request('search') }}" placeholder="Name, university ID, or email" autocomplete="off"></span></label>
</x-slot:search>
<form id="admin-instructor-filters" method="GET" action="{{ route('admin.faculty') }}" class="faculty-filters" data-auto-filter>
<label><span>Status</span><select class="form-input" name="status"><option value="">All statuses</option><option value="Active" @selected(request('status') === 'Active')>Active</option><option value="Inactive" @selected(request('status') === 'Inactive')>Inactive</option></select></label>
<label><span>Sort by</span><select class="form-input" name="sort">@foreach(['name' => 'Name', 'university_id' => 'University ID', 'email' => 'Email', 'status' => 'Status'] as $field => $label)<option value="{{ $field }}" @selected(request('sort', 'name') === $field)>{{ $label }}</option>@endforeach</select></label>
<label><span>Order</span><select class="form-input" name="direction"><option value="asc" @selected(request('direction', 'asc') === 'asc')>Ascending</option><option value="desc" @selected(request('direction') === 'desc')>Descending</option></select></label>
@if(request()->anyFilled(['search','status']))<a class="btn btn-secondary clear-filters" href="{{ route('admin.faculty') }}">Clear filters</a>@endif
</form>
</x-filter-panel>
@php
$sortLink = function (string $field) { $active = request('sort', 'name') === $field; $direction = $active && request('direction', 'asc') === 'asc' ? 'desc' : 'asc'; return request()->fullUrlWithQuery(['sort' => $field, 'direction' => $direction, 'page' => null]); };
$sortIcon = fn (string $field) => request('sort', 'name') === $field ? (request('direction', 'asc') === 'desc' ? 'ri-arrow-down-line' : 'ri-arrow-up-line') : 'ri-expand-up-down-line';
@endphp

<div class="table-container faculty-table" role="region" aria-label="Instructor accounts" tabindex="0"><table aria-label="Instructor accounts"><thead><tr><th scope="col" class="faculty-selection-cell"><input type="checkbox" id="selectAllInstructors" aria-label="Select all instructors on this page"></th><th scope="col"><a class="sort-link" href="{{ $sortLink('university_id') }}">ID <i class="{{ $sortIcon('university_id') }}"></i></a></th><th scope="col"><a class="sort-link" href="{{ $sortLink('name') }}">Name <i class="{{ $sortIcon('name') }}"></i></a></th><th scope="col"><a class="sort-link" href="{{ $sortLink('email') }}">Email <i class="{{ $sortIcon('email') }}"></i></a></th><th scope="col"><a class="sort-link" href="{{ $sortLink('status') }}">Status <i class="{{ $sortIcon('status') }}"></i></a></th><th scope="col" class="directory-actions">Actions</th></tr></thead><tbody>
@forelse($faculty as $member)
<tr><td class="faculty-selection-cell" data-label="Select"><input type="checkbox" class="instructor-selector" value="{{ $member->user_id }}" data-status="{{ $member->status }}" aria-label="Select {{ $member->full_name }}"></td><td data-label="ID"><span class="faculty-id">{{ $member->university_id }}</span></td><td data-label="Name" class="faculty-identity"><strong class="table-primary">{{ $member->name_with_middle_initial }}</strong></td><td data-label="Email"><a class="faculty-email table-secondary" href="mailto:{{ $member->email }}">{{ $member->email }}</a></td><td data-label="Status"><span class="status-badge status-{{ strtolower($member->status) }}"><span class="status-dot"></span>{{ $member->status }}</span></td><td class="action-list directory-actions" data-label="Actions">
<details class="action-menu"><summary class="btn btn-sm btn-secondary" aria-label="More actions for {{ $member->full_name }}"><i class="ri-more-2-fill"></i> More</summary><div class="action-menu-panel directory-action-menu" popover="manual">
        <button class="neutral-action" type="button" onclick="editInstructor({{ Illuminate\Support\Js::from($member->only(['user_id','university_id','first_name','middle_name','last_name','email','status'])) }})"><i class="ri-pencil-line"></i> Edit</button>
<button class="neutral-action" type="button" onclick="resetManagedPassword({{ Illuminate\Support\Js::from($member->user_id) }}, {{ Illuminate\Support\Js::from($member->full_name) }})"><i class="ri-lock-password-line"></i> Reset Password</button>

@if($member->status === 'Active')<form method="POST" action="{{ route('admin.faculty.destroy', $member) }}">@csrf @method('DELETE')<button class="directory-deactivate" type="submit" data-app-confirm data-confirm-tone="danger" data-confirm-kicker="Account access" data-confirm-title="Deactivate Instructor?" data-confirm-message="{{ $member->name_with_middle_initial }} will no longer be able to sign in. Teaching, attendance, and other historical records will remain available." data-confirm-cancel="Keep account active" data-confirm-label="Deactivate account" data-confirm-icon="ri-user-unfollow-line"><i class="ri-user-unfollow-line"></i> Deactivate</button></form>
@else<form method="POST" action="{{ route('admin.faculty.reactivate', $member) }}">@csrf @method('PUT')<button class="success-action" type="submit" data-app-confirm data-confirm-tone="success" data-confirm-kicker="Restore account access" data-confirm-title="Reactivate Instructor?" data-confirm-message="{{ $member->name_with_middle_initial }} will be able to sign in and use the Instructor portal again." data-confirm-cancel="Keep inactive" data-confirm-label="Reactivate account" data-confirm-icon="ri-user-follow-line"><i class="ri-user-follow-line"></i> Reactivate</button></form>@endif
<x-archive-delete button-class="directory-delete" type="users" :id="$member->user_id" /></div></details></td></tr>
@empty<tr><td colspan="6" class="empty-state"><div class="faculty-empty-content">@if(request()->anyFilled(['search','status'])) No instructors match the current filters. <a class="btn btn-sm btn-secondary" href="{{ route('admin.faculty') }}">Clear filters</a> @else No instructors have been added yet. <button class="btn btn-sm btn-primary" type="button" data-open-modal="instructorAddModal">Add the first Instructor</button> @endif</div></td></tr>@endforelse
</tbody></table></div>{{ $faculty->withQueryString()->links() }}</div>
<div id="instructorAddModal" class="modal"><div class="modal-content managed-user-modal"><div class="modal-header"><div><span class="modal-kicker">Instructor account</span><h3>Add Instructor</h3><p>A secure temporary password will be generated, emailed to the instructor, and shown once as a fallback.</p></div><button class="modal-close" type="button" data-close-modal="instructorAddModal" aria-label="Close">&times;</button></div><form method="POST" action="{{ route('admin.faculty.store') }}">@csrf<input type="hidden" name="form_context" value="create"><div class="modal-body">@include('admin.partials.managed-user-fields',['idPrefix'=>'instructorAdd','idLabel'=>'University ID','includePassword'=>false,'isCreate'=>true])</div><div class="modal-footer"><button class="btn btn-secondary" type="button" data-close-modal="instructorAddModal">Cancel</button><button class="btn btn-primary" type="submit">Create Instructor</button></div></form></div></div>
<div id="instructorEditModal" class="modal"><div class="modal-content managed-user-modal"><div class="modal-header"><div><span class="modal-kicker">Instructor account</span><h3>Edit Instructor</h3><p>Update identity information and account access.</p></div><button class="modal-close" type="button" data-close-modal="instructorEditModal" aria-label="Close">&times;</button></div><form method="POST" id="instructorEditForm">@csrf @method('PUT')<input type="hidden" name="form_context" value="edit"><input type="hidden" name="managed_user_id" id="instructorEdit_user_id"><div class="modal-body">@include('admin.partials.managed-user-fields',['idPrefix'=>'instructorEdit','idLabel'=>'University ID','includePassword'=>false])</div><div class="modal-footer"><button class="btn btn-secondary" type="button" data-close-modal="instructorEditModal">Cancel</button><button class="btn btn-primary" type="submit">Update Instructor</button></div></form></div></div>
@include('admin.partials.password-reset-modal',['accountType'=>'Instructor'])
@endsection
@section('extra-styles')
<style>
.instructor-credential-notice{align-items:center;background:linear-gradient(120deg,#073f31,#086b50);border:1px solid #137c60;border-radius:18px;box-shadow:0 14px 32px rgba(7,63,49,.2);color:#fff;display:flex;gap:16px;margin-bottom:20px;padding:18px 22px}.instructor-credential-icon{align-items:center;background:rgba(255,255,255,.13);border-radius:13px;display:flex;font-size:24px;height:48px;justify-content:center;width:48px}.instructor-credential-copy{flex:1}.instructor-credential-copy>span,.instructor-credential-value>span{color:#a9ead5;font-size:11px;font-weight:800;letter-spacing:.1em;text-transform:uppercase}.instructor-credential-copy h2{color:#fff;font-size:20px;margin:2px 0}.instructor-credential-copy p{color:#d8f2e9;margin:0}.instructor-credential-value{background:#fff;border-radius:12px;color:#12392e;display:grid;gap:3px;min-width:220px;padding:11px 14px}.instructor-credential-value>span{color:#537269}.instructor-credential-value code{font-size:18px;font-weight:800;overflow-wrap:anywhere}
.summary-active{color:#07865f}.summary-inactive{color:#d33b35}.faculty-directory{overflow:visible}.management-header{padding:22px 24px}.faculty-filters{align-items:end;background:#f5faf7;border-bottom:1px solid #dce7e1;border-top:1px solid #e3ece7;display:grid;gap:12px;grid-template-columns:repeat(3,minmax(0,1fr));padding:18px 24px}.faculty-filters label{display:grid;gap:7px}.faculty-filters label>span:first-child{font-size:12px;font-weight:700}.clear-filters{height:48px}.table-summary{align-items:center;display:flex;justify-content:space-between;padding:15px 24px}.filter-feedback{align-items:center;color:#70847b;display:flex;font-size:12px;gap:5px}.faculty-table table{min-width:560px}.sort-link{align-items:center;color:inherit;display:inline-flex;gap:4px;text-decoration:none}.sort-link i{color:#8ea2b5}.faculty-id{font-variant-numeric:tabular-nums}.faculty-email{color:#426b5e;text-decoration:none}.faculty-email:hover{text-decoration:underline}.action-list{align-items:center;display:flex;gap:8px}.action-menu{position:relative}.action-menu summary{list-style:none}.action-menu summary::-webkit-details-marker{display:none}.action-menu-panel{background:#fff;border:1px solid #d8e3de;border-radius:12px;box-shadow:0 14px 35px rgba(15,38,31,.17);display:grid;min-width:205px;padding:7px;position:absolute;right:0;top:calc(100% + 6px);z-index:15}.action-menu-panel button{align-items:center;background:transparent;border:0;border-radius:8px;color:#18362c;cursor:pointer;display:flex;font:inherit;gap:9px;padding:11px 12px;text-align:left;width:100%}.action-menu-panel form{margin:0}.faculty-directory .action-menu-panel button.danger-action{background:#c9251c!important;border-color:#c9251c!important;color:#fff!important;font-weight:700}.faculty-directory .action-menu-panel button.danger-action:hover{background:#a91e18!important}.faculty-directory .action-menu-panel button.success-action{background:#07865f!important;border-color:#07865f!important;color:#fff!important;font-weight:700}
@media(max-width:900px){.faculty-filters{grid-template-columns:1fr 1fr}.filter-search{grid-column:1/-1}.clear-filters{width:100%}}
@media(max-width:640px){.instructor-credential-notice{align-items:flex-start;flex-direction:column}.instructor-credential-value{min-width:0;width:100%}.faculty-filters{grid-template-columns:1fr;padding:16px}.filter-search{grid-column:auto}.management-header{padding:18px}.faculty-table table,.faculty-table tbody,.faculty-table tr,.faculty-table td{display:block;min-width:0}.faculty-table thead{display:none}.faculty-table tr{border-bottom:1px solid #dfe8e3;padding:14px 16px}.faculty-table td{align-items:center;border:0;display:flex;gap:18px;justify-content:space-between;padding:7px 0}.faculty-table td::before{color:#74867e;content:attr(data-label);font-size:11px;font-weight:800;text-transform:uppercase}.faculty-table td.faculty-identity{display:block}.faculty-table td.faculty-identity::before{display:none}.faculty-table .action-list{justify-content:flex-end;padding-top:12px}.faculty-table .action-list::before{margin-right:auto}.table-summary{padding:14px 16px}}
@media(max-width:640px){.faculty-table{overflow:visible}}
@media(min-width:1200px){.faculty-table{overflow:visible}}
.faculty-directory button.faculty-danger-action,
.faculty-directory button.faculty-danger-action:focus,
.faculty-directory button.faculty-danger-action:focus-visible {
    appearance: none;
    background: #c9251c !important;
    background-color: #c9251c !important;
    border: 1px solid #c9251c !important;
    color: #fff !important;
    box-shadow: none !important;
}
.faculty-directory button.faculty-danger-action:hover {
    background: #a91e18 !important;
    background-color: #a91e18 !important;
    border-color: #a91e18 !important;
    color: #fff !important;
}

/* Match the Student directory's card, toolbar, filters and table rhythm. */
.faculty-directory{border:1px solid var(--vx-border);border-radius:20px;box-shadow:var(--vx-shadow);overflow:visible}
.faculty-directory .management-header{background:linear-gradient(180deg,var(--vx-surface),var(--vx-surface-raised));border-radius:20px 20px 0 0;padding:20px 24px}
.faculty-directory .management-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;width:100%}
.faculty-directory .management-actions .btn{border-radius:10px;min-height:44px;padding-inline:16px}
.faculty-directory .faculty-filters{background:var(--vx-surface-raised);border-color:var(--vx-border);grid-template-columns:repeat(4,minmax(0,1fr))}
.faculty-directory .faculty-filters .form-input{background:var(--vx-surface);color:var(--vx-text);border-color:var(--vx-border-strong);border-radius:10px;min-height:46px}
.faculty-directory .faculty-table{max-height:none!important;overflow-x:auto!important;overflow-y:visible!important;border-radius:0!important;margin-bottom:0!important}
.faculty-table table{border-collapse:separate;border-spacing:0;width:100%}
.faculty-table th:first-child{width:42px}
.faculty-table thead{background:var(--vx-surface-raised);box-shadow:0 1px 0 var(--vx-border)}
.faculty-table th{color:var(--vx-text-secondary);font-size:.72rem;letter-spacing:.045em;padding-block:13px}
.faculty-table td{border-bottom-color:var(--vx-border);padding-block:13px}
.faculty-table tbody tr:hover td{background:var(--vx-brand-faint)}
.faculty-directory .faculty-id,.faculty-directory .faculty-email{color:var(--vx-text-muted)}
.faculty-empty-content{display:flex;align-items:center;gap:12px;flex-wrap:wrap;text-align:left}
.faculty-directory>.vx-pagination{border-radius:0 0 20px 20px}
@media(max-width:900px){.faculty-directory .faculty-filters{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:640px){.faculty-directory .faculty-filters{grid-template-columns:1fr}.faculty-directory .management-header{padding:16px}.faculty-directory .faculty-table{overflow:visible!important}.faculty-table .empty-state::before{display:none}.faculty-table .empty-state{display:block}.faculty-empty-content{align-items:flex-start;flex-direction:column}.faculty-table tr{background:var(--vx-surface);border-color:var(--vx-border)}.faculty-table td::before{color:var(--vx-text-muted)}}
.faculty-selection-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-left:auto;padding:6px;border:1px solid var(--vx-border);border-radius:12px;background:var(--vx-surface-raised)}.selection-count{padding:0 7px;font-size:.8rem;color:var(--vx-text-muted)}.selection-count strong{color:var(--vx-brand-strong)}.faculty-selection-cell input{width:17px;height:17px}.faculty-selection-cell{text-align:center}.faculty-selection-actions button:disabled{opacity:.5;cursor:not-allowed}@media(max-width:900px){.faculty-selection-actions{margin-left:0;width:100%}}@media(max-width:640px){.faculty-selection-cell{justify-content:flex-start!important}.faculty-selection-cell::before{display:none!important}.faculty-selection-actions .btn{flex:1}}
.table-summary .filter-feedback{margin-left:auto}
</style>
@endsection
@section('extra-scripts')<script>
const instructorSelectors=[...document.querySelectorAll('.instructor-selector')];
const selectAllInstructors=document.getElementById('selectAllInstructors');
function syncInstructorSelection(){
 const selected=instructorSelectors.filter(input=>input.checked);
 document.getElementById('selectedInstructorCount').textContent=selected.length;
 document.getElementById('bulkInstructorDeactivate').disabled=!selected.some(input=>input.dataset.status==='Active');
 document.getElementById('bulkInstructorReactivate').disabled=!selected.some(input=>input.dataset.status==='Inactive');
 selectAllInstructors.disabled=!instructorSelectors.length;
 selectAllInstructors.checked=selected.length>0&&selected.length===instructorSelectors.length;
 selectAllInstructors.indeterminate=selected.length>0&&selected.length<instructorSelectors.length;
}
instructorSelectors.forEach(input=>input.addEventListener('change',syncInstructorSelection));
selectAllInstructors.addEventListener('change',()=>{instructorSelectors.forEach(input=>input.checked=selectAllInstructors.checked);syncInstructorSelection()});
function bulkInstructorStatus(status){
 const selected=instructorSelectors.filter(input=>input.checked&&input.dataset.status!==status);
 if(!selected.length)return;
 document.getElementById('bulkInstructorStatus').value=status;
 document.getElementById('bulkInstructorInputs').replaceChildren(...selected.map(input=>{const field=document.createElement('input');field.type='hidden';field.name='instructor_ids[]';field.value=input.value;return field}));
 const submit=document.getElementById('bulkInstructorSubmit');
 submit.dataset.confirmTitle=(status==='Active'?'Reactivate ':'Deactivate ')+selected.length+' selected Instructor accounts?';
 submit.dataset.confirmTone=status==='Active'?'success':'danger';
 submit.click();
}
document.getElementById('bulkInstructorDeactivate').addEventListener('click',()=>bulkInstructorStatus('Inactive'));
document.getElementById('bulkInstructorReactivate').addEventListener('click',()=>bulkInstructorStatus('Active'));
syncInstructorSelection();
const instructorFilters=document.getElementById('admin-instructor-filters');
instructorFilters?.querySelectorAll('select').forEach(select=>select.addEventListener('change',()=>instructorFilters.requestSubmit()));
const instructorBaseUrl={{ Illuminate\Support\Js::from(url('/admin/faculty')) }};
function openManagedModal(id){document.getElementById(id)?.classList.add('show')}function closeManagedModal(id){document.getElementById(id)?.classList.remove('show')}
function editInstructor(user){Object.entries(user).forEach(([key,value])=>{const field=document.getElementById(`instructorEdit_${key}`);if(field)field.value=value??''});document.getElementById('instructorEditForm').action=`${instructorBaseUrl}/${user.user_id}`;openManagedModal('instructorEditModal')}
function resetManagedPassword(id,name){document.getElementById('passwordResetName').textContent=name;document.getElementById('passwordResetUserId').value=id;document.getElementById('passwordResetForm').action=`${instructorBaseUrl}/${id}/password`;openManagedModal('passwordResetModal')}
document.querySelectorAll('[data-open-modal]').forEach(button=>button.onclick=()=>openManagedModal(button.dataset.openModal));document.querySelectorAll('[data-close-modal]').forEach(button=>button.onclick=()=>closeManagedModal(button.dataset.closeModal));
document.addEventListener('click',event=>document.querySelectorAll('.action-menu[open]').forEach(menu=>{if(!menu.contains(event.target))menu.removeAttribute('open')}));
@if($errors->any()&&old('form_context')==='create')openManagedModal('instructorAddModal');@endif
@if($errors->any()&&old('form_context')==='edit')editInstructor({{ Illuminate\Support\Js::from(['user_id'=>old('managed_user_id'),'university_id'=>old('university_id'),'first_name'=>old('first_name'),'middle_name'=>old('middle_name'),'last_name'=>old('last_name'),'email'=>old('email'),'status'=>old('status')]) }});@endif
@if($errors->any()&&old('form_context')==='reset')resetManagedPassword({{ Illuminate\Support\Js::from(old('managed_user_id')) }},'this Instructor');@endif
</script>@endsection
