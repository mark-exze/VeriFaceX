@extends('layouts.instructor')
@section('page-title', 'Section Courses')
@section('header-section', 'Teaching')
@section('header-page', 'Year & Sections')
@section('content')
@php($terms = $offerings->map(fn ($o) => $o->academic_year.' · '.$o->semester)->unique())
<x-page-hero :kicker="'Year & Sections'" title="{{ $section?->display_name ?? 'Unassigned section' }}" summary="{{ $terms->count() === 1 ? $terms->first() : 'Offerings across '.$terms->count().' academic terms' }}" icon="ri-book-2-line"><a class="btn btn-secondary" href="{{ route('instructor.courses') }}">Back to Year &amp; Sections</a></x-page-hero>
<div class="card"><div class="table-container" role="region" tabindex="0" aria-label="Section course offerings"><table class="section-course-table"><thead><tr><th>Course</th><th>Schedule &amp; Room</th><th>Students</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@foreach($offerings->sortBy('course.course_code') as $offering)
<tr><td data-label="Course"><code class="course-code">{{ $offering->course->course_code }}</code><strong class="course-title">{{ $offering->course->course_title }}</strong></td>
<td data-label="Schedule & Room">
    @include('instructor.partials.course-schedule-details')
</td>
<td data-label="Students"><strong>{{ $offering->enrollments_count }}</strong></td><td data-label="Status"><span class="course-status {{ $offering->status->value === 'active' ? 'is-active' : '' }}">{{ $offering->status->label() }}</span></td>
<td data-label="Actions"><button type="button" class="btn btn-sm btn-secondary course-manage" popovertarget="manage{{ $offering->offering_id }}" aria-label="Manage {{ $offering->course->course_code }}">Manage <i class="ri-arrow-down-s-line" aria-hidden="true"></i></button><div id="manage{{ $offering->offering_id }}" class="course-manage-menu" popover="auto" aria-label="Course actions"><a href="{{ route('instructor.class-roster', $offering) }}">View Roster</a><a href="{{ route('instructor.class-roster', [$offering, 'enroll' => 1]) }}">Enroll Students</a><a href="{{ route('instructor.courses.edit', $offering) }}">Edit Schedule</a>
    @if($offering->status->value === 'active')
        <form method="POST" action="{{ route('instructor.courses.deactivate', $offering) }}">
            @csrf
            @method('PUT')
            <button type="submit" class="btn btn-sm btn-danger" data-app-confirm data-confirm-title="Deactivate course offering?" data-confirm-message="This offering will become inactive. Enrollment and attendance records will be kept." data-confirm-label="Deactivate">Deactivate</button>
        </form>
    @elseif($offering->status->value === 'inactive')
        <form method="POST" action="{{ route('instructor.courses.reactivate', $offering) }}">
            @csrf
            @method('PUT')
            <button type="submit" class="btn btn-sm btn-primary" data-app-confirm data-confirm-tone="success" data-confirm-title="Reactivate course offering?" data-confirm-message="This offering will be available again for scheduling and enrollment." data-confirm-label="Reactivate">Reactivate</button>
        </form>
    @endif
    <form method="POST" action="{{ route('instructor.courses.destroy', $offering) }}">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn btn-sm btn-danger" data-app-confirm data-confirm-title="Delete course offering?" data-confirm-message="This offering and its linked records will move to Archive." data-confirm-label="Delete">Delete</button>
    </form>
</div></td></tr>
@endforeach
</tbody></table></div></div>
@isset($editorOffering)
    @include('instructor.partials.offering-editor', ['offering' => $editorOffering])
@endisset
@include('instructor.partials.section-course-styles')
<style>
.course-manage-menu form { margin: 4px 0 0; }
.course-manage-menu form button { width: 100%; justify-content: flex-start; }
.course-schedule-grid form { flex:none; margin:0; }
.course-schedule-grid form .btn { min-height:36px; }
.offering-editor:not([open]){display:none!important}.offering-editor{width:min(960px,calc(100% - 24px));max-height:calc(100dvh - 24px);margin:auto!important;padding:0!important;overflow:auto;overscroll-behavior:contain;background:var(--vx-surface);color:var(--vx-text)}.offering-editor::backdrop{background:rgba(10,22,17,.65)}
</style>
@include('instructor.partials.course-schedule-details-styles')
<script>
document.querySelectorAll('.course-manage').forEach(button => {
 const menu = document.getElementById(button.getAttribute('popovertarget'));
 function position() { const r = button.getBoundingClientRect(); menu.style.left = Math.max(8,Math.min(r.right-192,innerWidth-200))+'px'; menu.style.top = Math.max(8,Math.min(r.bottom+6,innerHeight-150))+'px'; }
 menu.addEventListener('toggle', e => { if(e.newState==='open') { position(); menu.querySelector('a').focus(); } });
 menu.addEventListener('keydown', e => { const links=[...menu.querySelectorAll('a')], i=links.indexOf(document.activeElement); if(['ArrowDown','ArrowUp','Home','End'].includes(e.key)){e.preventDefault();links[e.key==='Home'?0:e.key==='End'?2:(i+(e.key==='ArrowDown'?1:-1)+3)%3].focus();} });
 addEventListener('resize',position); addEventListener('scroll',position,true);
});
</script>
@endsection

@isset($editorOffering)
@section('extra-styles')
@include('instructor.partials.offering-form-styles')
@endsection
@section('extra-scripts')
@include('instructor.partials.offering-meetings-script')
<script>
(() => {
    const editor = document.getElementById('offeringEditor');
    const close = () => window.location.assign(@json(route('instructor.courses.section', $editorOffering->section_id ?? 'unassigned')));
    editor.querySelector('#closeOfferingEditor').addEventListener('click', close);
    editor.addEventListener('cancel', event => { event.preventDefault(); close(); });
    editor.showModal();
})();
</script>
@endsection
@endisset
