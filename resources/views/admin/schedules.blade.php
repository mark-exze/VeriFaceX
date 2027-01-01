@extends('layouts.admin')
@section('page-title', 'Schedule Oversight - VeriFaceX')
@section('header-section', 'Academics')
@section('header-page', 'Schedules')
@section('header-icon', 'ri-calendar-line')
@section('content')
<x-page-hero kicker="Timetable overview" title="Schedule Oversight" summary="Review and control meeting availability while preserving schedule history." icon="ri-calendar-line" id="schedulesPageTitle">
    <dl class="vx-page-hero-stat" aria-label="Meeting schedule summary">
        <div><dt>Meetings</dt><dd>{{ $schedules->total() }}</dd></div>
        <div><dt>Availability</dt><dd>Schedule controls</dd></div>
    </dl>
</x-page-hero>
@include('admin.partials.section-tabs')
<div class="academic-directory schedule-directory">


<div class="academic-toolbar"><div class="schedule-toolbar-copy"><strong>Meeting directory</strong><span>Search and filter Instructor-maintained schedules</span></div></div>
<x-filter-panel :active="request()->anyFilled(['course_id', 'instructor_id', 'room_id', 'day', 'schedule_type', 'status'])">
<x-slot:search>
<label class="schedule-search"><span>Search schedules</span><span class="search-control"><i class="ri-search-line" aria-hidden="true"></i><input class="form-input" type="search" name="search" form="admin-schedule-filters" value="{{ request('search') }}" placeholder="Course, Instructor, room, or day"></span></label>
</x-slot:search>
<form data-dependent-filters="schedules" data-filter-url="{{ route('filters.options') }}" id="admin-schedule-filters" class="schedule-filters" method="GET" action="{{ route('admin.schedules') }}" data-schedule-filters>
<label><span>Offered course</span><select class="form-input" name="course_id"><option value="">All offered courses</option>@foreach($courses as $course)<option value="{{ $course->course_id }}" @selected((string) request('course_id') === (string) $course->course_id)>{{ $course->course_code }} — {{ $course->course_title }}</option>@endforeach</select></label>
<label><span>Instructor</span><select class="form-input" name="instructor_id"><option value="">All Instructors</option>@foreach($instructors as $instructor)<option value="{{ $instructor->user_id }}" @selected((string) request('instructor_id') === (string) $instructor->user_id)>{{ $instructor->name_with_middle_initial }}</option>@endforeach</select></label>
<label><span>Room</span><select class="form-input" name="room_id"><option value="">All rooms</option>@foreach($rooms as $room)<option value="{{ $room->room_id }}" @selected((string) request('room_id') === (string) $room->room_id)>{{ $room->room_name }} · {{ $room->building_name }}</option>@endforeach</select></label>
<label><span>Day</span><select class="form-input" name="day"><option value="">All days</option>@foreach($days as $day)<option value="{{ $day }}" @selected(request('day') === $day)>{{ $day }}</option>@endforeach</select></label>
<label><span>Meeting type</span><select class="form-input" name="schedule_type"><option value="">Lecture and laboratory</option><option value="Lecture" @selected(request('schedule_type') === 'Lecture')>Lecture</option><option value="Laboratory" @selected(request('schedule_type') === 'Laboratory')>Laboratory</option></select></label>
<label><span>Status</span><select class="form-input" name="status"><option value="">All statuses</option><option value="Active" @selected(request('status') === 'Active')>Active</option><option value="Inactive" @selected(request('status') === 'Inactive')>Inactive</option></select></label>
<div class="schedule-filter-actions"><button class="btn btn-primary" type="submit"><i class="ri-filter-3-line"></i> Apply</button>@if(request()->anyFilled(['search','course_id','instructor_id','room_id','day','schedule_type','status']))<a class="btn btn-secondary" href="{{ route('admin.schedules') }}">Clear</a>@endif</div>
</form>
</x-filter-panel>

<div class="table-container" role="region" aria-label="Course schedules" tabindex="0"><table aria-label="Course schedules" class="academic-table schedules-table"><thead><tr><th scope="col">Course Code</th><th scope="col">Course Name</th><th scope="col">Section</th><th scope="col">Instructor</th><th scope="col">Schedule / Room</th><th scope="col">Actions</th></tr></thead><tbody>
@forelse($schedules as $schedule)
<tr data-schedule-summary-row>
    <td data-label="Course Code"><span class="academic-code">{{ $schedule->offering->course->course_code }}</span></td>
    <td data-label="Course Name"><strong class="table-primary">{{ $schedule->offering->course->course_title }}</strong></td>
    <td data-label="Section">@if($schedule->offering->section)<span class="schedule-section">{{ $schedule->offering->section->display_name }}</span>@else<span class="schedule-empty">Not assigned</span>@endif</td>
    <td data-label="Instructor"><span class="table-primary">{{ $schedule->offering->instructor->name_with_middle_initial }}</span></td>
    <td data-label="Schedule / Room"><strong class="table-primary">{{ $schedule->day_of_week }} · {{ \Illuminate\Support\Carbon::parse($schedule->start_time)->format('g:i A') }}–{{ \Illuminate\Support\Carbon::parse($schedule->end_time)->format('g:i A') }}</strong><span class="table-secondary">{{ $schedule->schedule_type }} · {{ $schedule->room->room_name }}</span></td>
    <td data-label="Actions"><button class="btn btn-sm btn-secondary schedule-row-toggle" type="button" data-schedule-row-toggle aria-haspopup="dialog" data-detail-title="Schedule details" data-detail-source="schedule-details-{{ $schedule->schedule_id }}"><i class="ri-external-link-line" aria-hidden="true"></i> Details</button></td>
</tr>
<tr hidden data-schedule-details-row id="schedule-details-{{ $schedule->schedule_id }}">
    <td colspan="6">
        <div class="schedule-expanded-details">
            <dl class="schedule-detail-fields">
                <div><dt>Semester</dt><dd>{{ $schedule->offering->semester }}</dd></div>
                <div><dt>Academic Year</dt><dd>{{ $schedule->offering->academic_year }}</dd></div>
                <div><dt>Status</dt><dd><span class="academic-status {{ $schedule->status === 'Inactive' ? 'is-inactive' : '' }}">{{ $schedule->status }}</span></dd></div>
            </dl>
            <div class="schedule-management-actions">
                @if($schedule->isActive())
                <form method="POST" action="{{ route('admin.schedules.deactivate', $schedule) }}">@csrf @method('PUT')<button class="btn btn-sm btn-danger" type="submit" data-app-confirm data-confirm-tone="danger" data-confirm-kicker="Schedule availability" data-confirm-title="Deactivate Schedule?" data-confirm-message="This meeting will stop generating sessions and appearing in live schedules. Existing attendance history will remain intact." data-confirm-cancel="Keep active" data-confirm-label="Deactivate schedule" data-confirm-icon="ri-calendar-close-line"><i class="ri-forbid-line"></i> Deactivate</button></form>
                @else
                <form method="POST" action="{{ route('admin.schedules.reactivate', $schedule) }}">@csrf @method('PUT')<button class="btn btn-sm btn-primary" type="submit" data-app-confirm data-confirm-tone="success" data-confirm-kicker="Schedule availability" data-confirm-title="Reactivate Schedule?" data-confirm-message="The meeting will become available again if its room and time slot are free." data-confirm-cancel="Keep inactive" data-confirm-label="Reactivate schedule" data-confirm-icon="ri-calendar-check-line"><i class="ri-refresh-line"></i> Reactivate</button></form>
                @endif
                <x-archive-delete type="schedules" :id="$schedule->schedule_id" />
            </div>
        </div>
    </td>
</tr>
@empty
<tr class="schedule-empty-row"><td colspan="6"><div class="empty-state empty-state--stacked">@if(request()->anyFilled(['search','course_id','instructor_id','room_id','day','schedule_type','status']))<i class="ri-search-line"></i><strong>No schedules match the current filters.</strong><a class="btn btn-secondary btn-sm" href="{{ route('admin.schedules') }}">Clear filters</a>@else<i class="ri-calendar-close-line"></i><strong>No Instructor schedules exist yet.</strong><span>Meetings created by Instructors will appear here.</span>@endif</div></td></tr>
@endforelse
</tbody></table></div>{{ $schedules->withQueryString()->links() }}</div>

@endsection

@section('extra-styles')
<style>
.schedule-directory .academic-toolbar { padding: 16px 20px; flex-wrap: wrap; }
.schedule-toolbar-copy { display: grid; gap: 4px; }
.schedule-toolbar-copy strong { color: var(--vx-text); font-size: .9rem; }
.schedule-toolbar-copy span { color: var(--vx-text-muted); font-size: .76rem; }
.schedule-directory > .vx-filter-shell { padding: 16px 20px; margin: 0; border-bottom: 1px solid var(--vx-border); }
.schedule-search { display: grid; gap: 6px; }
.schedule-search > span:first-child { font-size: .75rem; font-weight: 600; color: var(--vx-text-muted); }
.schedule-filters { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; align-items: end; padding: 16px; background: var(--vx-surface-muted); border: 1px solid var(--vx-border); border-radius: 10px; }
.schedule-filters label { display: grid; gap: 6px; min-width: 0; }
.schedule-filters label > span { font-size: .73rem; font-weight: 600; color: var(--vx-text-muted); }
.schedule-filters .form-input { width: 100%; min-width: 0; }
.schedule-filter-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.schedule-directory .schedules-table { width: 100%; min-width: 780px; table-layout: fixed; }
.schedule-directory .schedules-table th:nth-child(1) { width: 14%; }
.schedule-directory .schedules-table th:nth-child(2) { width: 22%; }
.schedule-directory .schedules-table th:nth-child(3) { width: 12%; }
.schedule-directory .schedules-table th:nth-child(4) { width: 16%; }
.schedule-directory .schedules-table th:nth-child(5) { width: 22%; }
.schedule-directory .schedules-table th:nth-child(6) { width: 14%; }
.schedule-directory .schedules-table td { overflow-wrap: anywhere; vertical-align: top; }
.schedule-directory .schedules-table td:last-child form { margin: 0; }
.schedule-directory .schedules-table td:last-child .btn { white-space: nowrap; }
.schedule-section { display: inline-block; color: var(--vx-text); font-size: .78rem; }
.schedule-empty { color: var(--vx-text-muted); }
.schedule-directory .schedules-table:has(.schedule-empty-row td[colspan]) { min-width: 0; }
.schedule-directory .empty-state--stacked { min-height: 170px; justify-content: center; }
.schedule-expanded-details { display: grid; gap: 10px; padding: 14px 16px; border-top: 1px solid var(--vx-border); background: var(--vx-surface-muted); }
.schedule-detail-fields { display: grid; gap: 8px; font-size: .85rem; }
.schedule-detail-fields dt { color: var(--vx-text-muted); font-size: .72rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; margin: 0; }
.schedule-detail-fields dd { color: var(--vx-text); margin: 0; }
.schedule-management-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 6px; border-top: 1px solid var(--vx-border); padding-top: 10px; }
.schedule-row-toggle { display: inline-flex; align-items: center; gap: 6px; }
@media (max-width: 1100px) { .schedule-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 768px) {
    .schedule-directory .academic-toolbar, .schedule-directory > .vx-filter-shell { padding: 14px; }
    .schedule-filters { grid-template-columns: 1fr; padding: 12px; }
    .schedule-directory .schedules-table:has(.schedule-empty-row td[colspan]) thead { display: none; }
}
</style>
@endsection

@section('extra-scripts')
<script>
const scheduleFilters=document.querySelector('[data-schedule-filters]');
scheduleFilters?.querySelectorAll('select').forEach(select=>select.addEventListener('change',()=>scheduleFilters.requestSubmit()));
</script>
@endsection
