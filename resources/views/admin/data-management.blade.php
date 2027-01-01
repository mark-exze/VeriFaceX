@extends('layouts.admin')

@section('page-title', 'Records & Archive - VeriFaceX')

@section('header-section', 'Management')

@section('header-page', 'Records & Archive')

@section('header-icon', 'ri-archive-line')

@section('content')

<x-page-hero kicker="Record management" title="Records & Archive" summary="Manage current records and recover archived items." icon="ri-archive-line" />

@if(session('success'))<div class="alert alert-success" role="status">{{ session('success') }}</div>@endif

@if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif

<div class="record-workspace">

<nav class="record-tabs" aria-label="Record view">

@foreach(['all' => 'Current records', 'archived' => 'Archive'] as $view => $caption)

<a href="{{ route('admin.data.index', ['type' => $type, 'availability' => $view, 'search' => request('search')]) }}" @if(($archived ? 'archived' : 'all') === $view) aria-current="page" @endif><i class="{{ $view === 'all' ? 'ri-file-list-3-line' : 'ri-archive-line' }}" aria-hidden="true"></i> {{ $caption }}</a>

@endforeach

</nav>

<section class="card record-panel">

<form method="GET" action="{{ route('admin.data.index') }}" class="record-filters">

<input type="hidden" name="availability" value="{{ $archived ? 'archived' : 'all' }}">

<label>Record type<select name="type" class="form-input">@foreach($types as $value => $definition)<option value="{{ $value }}" @selected($type === $value)>{{ $definition[0] }}</option>@endforeach</select></label>

<label>Search records<input class="form-input" type="search" name="search" value="{{ request('search') }}" placeholder="{{ $type === 'users' ? 'Name or university ID' : 'Search identifier' }}" maxlength="100"></label>

<button class="btn btn-primary" type="submit"><i class="ri-search-line" aria-hidden="true"></i> Search</button>

<a class="btn btn-secondary" href="{{ route('admin.data.index', ['type' => $type, 'availability' => $archived ? 'archived' : 'all']) }}">Reset</a>

</form>

<div class="record-guidance"><i class="ri-information-line" aria-hidden="true"></i><p>{{ $archived ? 'Restore archived records, or permanently delete them using your administrator password.' : 'Delete moves records to Archive after you confirm. Activate and Deactivate only change availability.' }}</p></div>

<form id="recordSelectionForm" method="POST" action="{{ route($archived ? 'admin.data.destroy' : 'admin.data.archive', $type) }}">@csrf @if($archived) @method('DELETE') @endif

<div class="record-toolbar"><div><h2>{{ $title }} <span class="record-total">{{ $records->total() }}</span></h2><span id="recordSelectedCount" aria-live="polite">0 selected</span></div><div class="record-actions">

@if($archived)<button class="btn btn-secondary" type="submit" formaction="{{ route('admin.data.restore', $type) }}" name="_method" value="POST">Restore archive group</button>@endif

<button class="btn btn-danger" type="submit">{{ $archived ? 'Permanently delete selected' : 'Delete selected' }}</button>

</div></div>

<div class="table-container record-table" role="region" tabindex="0" aria-label="{{ $archived ? 'Archived records' : 'Current records' }}"><table><thead><tr><th class="record-check"><input id="recordSelectAll" type="checkbox" aria-label="Select all records on this page"></th><th scope="col">Record</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead><tbody>

@forelse($records as $record)

<tr><td><input type="checkbox" name="record_ids[]" value="{{ $record->{$key} }}" aria-label="Select {{ $title }} record {{ $record->{$key} }}"></td><td>

<strong>{{ $type === 'users' ? \App\Models\User::formatName($record->last_name, $record->first_name, $record->middle_name) : $record->{$label} }}</strong><span class="record-identifier">{{ $type === 'users' ? $record->{$label}.' · ' : '' }}Record #{{ $record->{$key} }}</span>

</td><td><span class="record-status">{{ $archived ? 'Archived' : ($hasStatus ? ucfirst($record->status) : 'Stored') }}</span></td><td><button class="btn btn-sm {{ $archived ? 'btn-secondary' : 'btn-danger' }}" type="submit" form="recordAction{{ $record->{$key} }}"><i class="{{ $archived ? 'ri-arrow-go-back-line' : 'ri-delete-bin-line' }}" aria-hidden="true"></i> {{ $archived ? 'Restore' : 'Delete' }}</button></td></tr>

@empty<tr><td colspan="4"><div class="record-empty"><i class="ri-inbox-line" aria-hidden="true"></i><strong>{{ $archived ? 'No archived records' : 'No matching records' }}</strong><span>{{ $archived ? 'Items moved to Archive will appear here.' : 'Try another record type or search.' }}</span></div></td></tr>@endforelse

</tbody></table></div>

</form>

@foreach($records as $record)<form id="recordAction{{ $record->{$key} }}" method="POST" action="{{ route($archived ? 'admin.data.restore' : 'admin.data.archive', $type) }}">@csrf<input type="hidden" name="record_ids[]" value="{{ $record->{$key} }}"></form>@endforeach

<div class="record-pagination">{{ $records->withQueryString()->links() }}</div>

</section></div>

@endsection

@section('extra-styles')

<style>

.portal-ui .record-workspace{min-width:0}.portal-ui .record-tabs{display:flex;gap:4px;padding:0 4px}.portal-ui .record-tabs a{display:flex;align-items:center;justify-content:center;gap:8px;padding:14px 24px;border:1px solid var(--vx-border);border-radius:12px 12px 0 0;color:var(--vx-text-muted);background:var(--vx-surface-muted);text-decoration:none}.portal-ui .record-tabs a[aria-current]{background:var(--vx-surface);color:var(--vx-brand-strong);border-bottom-color:var(--vx-surface);position:relative;z-index:1;margin-bottom:-1px;font-weight:600}.portal-ui .record-panel{padding:0!important;overflow:hidden;border-top-left-radius:8px}.portal-ui .record-filters{display:grid;grid-template-columns:minmax(160px,1fr) minmax(180px,2fr) auto auto;gap:12px;align-items:end;padding:22px 24px;border-bottom:1px solid var(--vx-border)}.portal-ui .record-filters label{display:grid;gap:7px;font-size:.82rem;font-weight:600;color:var(--vx-text)}.portal-ui .record-guidance{display:flex;align-items:center;gap:10px;padding:12px 24px;background:var(--vx-surface-muted);font-size:.8rem;color:var(--vx-text-muted)}.portal-ui .record-guidance p{margin:0;font-size:inherit;line-height:1.5}.portal-ui .record-toolbar{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:20px 24px}.portal-ui .record-toolbar h2{font-size:1rem;margin:0 0 5px}.portal-ui #recordSelectedCount{font-size:.78rem;color:var(--vx-text-muted)}.portal-ui .record-total,.portal-ui .record-status{display:inline-flex;padding:4px 10px;border-radius:20px;background:var(--vx-surface-muted);font-size:.76rem;color:var(--vx-text);font-weight:600}.portal-ui .record-actions{display:flex;gap:8px;flex-wrap:wrap}.portal-ui .record-table{overflow:auto;margin:0 24px}.portal-ui .record-table table{width:100%;min-width:520px}.portal-ui .record-table table thead{position:static;width:auto;height:auto;overflow:visible;clip-path:none}.portal-ui .record-table table tr{display:table-row}.portal-ui .record-table table :is(td,th){display:table-cell}.portal-ui .record-table table td::before{content:none}.portal-ui .record-table th{text-align:left;white-space:nowrap}.portal-ui .record-table td{padding:14px 12px;vertical-align:middle}.portal-ui .record-table strong{display:block;font-size:.85rem}.portal-ui .record-check{width:40px}.portal-ui .record-identifier{display:block;margin-top:4px;color:var(--vx-text-muted);font-size:.76rem}.portal-ui .record-empty{display:grid;justify-items:center;gap:8px;padding:28px;color:var(--vx-text-muted)}.portal-ui .record-empty i{font-size:1.8rem;color:var(--vx-brand-strong)}.portal-ui .record-pagination{padding:16px 24px}.portal-ui .record-workspace :is(a,button,input,select):focus-visible{outline:2px solid var(--vx-brand-strong);outline-offset:3px}@media(max-width:760px){.portal-ui .record-table table{min-width:0}.portal-ui .record-table table :is(td,th){padding:10px 6px}.portal-ui .record-table .btn-sm{padding:7px 9px;white-space:nowrap}.portal-ui .record-filters{grid-template-columns:1fr 1fr;padding:16px}.portal-ui .record-toolbar{align-items:flex-start;flex-direction:column;padding:16px}.portal-ui .record-guidance{padding:12px 16px}.portal-ui .record-table{margin:0 16px}.portal-ui .record-tabs a{flex:1;padding:12px}.portal-ui .record-actions{width:100%}}@media(max-width:420px){.portal-ui .record-filters{grid-template-columns:1fr}.portal-ui .record-actions .btn{flex:1}}

</style>

@endsection

@section('extra-scripts')

<script>

(()=>{const form=document.getElementById('recordSelectionForm');const all=document.getElementById('recordSelectAll');const boxes=[...form.querySelectorAll('[name="record_ids[]"]')];const update=()=>{const count=boxes.filter(box=>box.checked).length;document.getElementById('recordSelectedCount').textContent=count+' selected';all.checked=boxes.length>0&&count===boxes.length;all.indeterminate=count>0&&count<boxes.length;};all.addEventListener('change',()=>{boxes.forEach(box=>box.checked=all.checked);update();});boxes.forEach(box=>box.addEventListener('change',update));update();})();

</script>

@endsection
