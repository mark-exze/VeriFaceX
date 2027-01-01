@props(['type', 'id', 'buttonClass' => 'btn btn-sm btn-danger'])
@if(auth()->user()?->isAdministrator())
<form method="POST" action="{{ route('admin.data.archive', $type) }}" style="display:inline">@csrf<input type="hidden" name="record_ids[]" value="{{ $id }}"><button class="{{ $buttonClass }}" type="submit"><i class="ri-delete-bin-line" aria-hidden="true"></i> Delete</button></form>
@endif
