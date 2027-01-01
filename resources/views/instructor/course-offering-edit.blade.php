@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')
@section('page-title', 'Edit Course Offering')
@section('header-icon', 'ri-edit-2-line')
@section('header-section', auth()->user()->isAdministrator() ? 'Academics' : 'Teaching')
@section('header-page', 'Edit Course Offering')
@section('content')
<x-page-hero kicker="Teaching" title="Edit Course Offering" summary="Update the academic assignment, term, and weekly meeting schedule." icon="ri-edit-2-line" id="courseOfferingEditPageTitle">
    <a class="btn btn-secondary" href="{{ auth()->user()->isAdministrator() ? route('admin.course-offerings', ['section' => $offering->section_id ?? 'unassigned', 'offering' => $offering->offering_id]) : route('instructor.courses') }}"><i class="ri-arrow-left-line"></i> {{ auth()->user()->isAdministrator() ? 'Back to Offering' : 'Back to Sections' }}</a>
    <button type="button" class="btn btn-primary" id="openOfferingEditor" aria-haspopup="dialog" aria-controls="offeringEditor">Edit offering</button>
</x-page-hero>
@include('admin.partials.teaching-navigation')
@include('instructor.partials.offering-editor')
@unless(auth()->user()->isAdministrator())
<section class="card schedule-availability"><div class="card-header"><div><h3>Schedule availability</h3><p>Deactivate a meeting without deleting its roster or attendance history.</p></div></div><div class="schedule-control-list">@foreach($offering->schedules as $schedule)<div class="schedule-control-row"><div><strong>{{ $schedule->day_of_week }}, {{ date('g:i A', strtotime($schedule->start_time)) }}–{{ date('g:i A', strtotime($schedule->end_time)) }}</strong><span>{{ $schedule->room->room_name }} · {{ $schedule->status }}</span></div>@if($schedule->isActive())<form method="POST" action="{{ route(auth()->user()->teachingRoutePrefix().'schedules.deactivate', $schedule) }}">@csrf @method('PUT')<button class="btn btn-sm btn-danger" type="submit"><i class="ri-forbid-line"></i> Deactivate</button></form>@else<form method="POST" action="{{ route(auth()->user()->teachingRoutePrefix().'schedules.reactivate', $schedule) }}">@csrf @method('PUT')<button class="btn btn-sm btn-primary" type="submit"><i class="ri-refresh-line"></i> Reactivate</button></form>@endif</div>@endforeach</div></section>
@endunless
<style>.offering-editor:not([open]){display:none!important}.offering-editor{width:min(960px,calc(100% - 24px));max-height:calc(100dvh - 24px);margin:auto!important;padding:0!important;overflow:auto;overscroll-behavior:contain;background:var(--vx-surface);color:var(--vx-text)}.offering-editor::backdrop{background:rgba(10,22,17,.65)}.schedule-availability{margin-top:16px}.schedule-availability .card-header p{margin:3px 0 0;color:#65736c;font-size:.78rem}.schedule-control-list{display:grid}.schedule-control-row{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 4px;border-top:1px solid #e3ebe7}.schedule-control-row:first-child{border-top:0}.schedule-control-row>div{display:grid;gap:3px}.schedule-control-row span{color:#65736c;font-size:.78rem}@media(max-width:600px){.schedule-control-row{align-items:flex-start;flex-direction:column}.schedule-control-row form,.schedule-control-row .btn{width:100%}}</style>
@endsection
@section('extra-styles')
@include('instructor.partials.offering-form-styles')
@endsection
@section('extra-scripts')
@include('instructor.partials.offering-meetings-script')
<script>
(() => {
    const dialog = document.getElementById('offeringEditor');
    const opener = document.getElementById('openOfferingEditor');
    if (!dialog || !opener) return;
    opener.addEventListener('click', () => dialog.showModal());
    document.getElementById('closeOfferingEditor').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        @if(auth()->user()->isAdministrator())
            window.location.assign({{ Illuminate\Support\Js::from(route('admin.course-offerings', ['section' => $offering->section_id ?? 'unassigned', 'offering' => $offering->offering_id])) }});
        @else
            opener.focus();
        @endif
    });
    @if(!session('success') && !session('error') || $errors->any())
        dialog.showModal();
    @endif
})();
</script>
@endsection
