@extends('layouts.admin')
@section('page-title', 'Year & Sections - VeriFaceX')
@section('header-section', 'Academics')
@section('header-page', 'Year & Sections')
@section('header-icon', 'ri-stack-line')
@section('content')
<x-page-hero kicker="Academic oversight" :title="'Year & Sections'" summary="Choose a section, explore its offered courses, and view enrolled students." icon="ri-stack-line" id="courseOfferingsPageTitle">@if(!request()->filled('section'))<a class="btn btn-primary" href="{{ route('admin.teaching.courses') }}">Create Course Offering</a>@endif</x-page-hero>
@include('admin.partials.section-tabs')
<div class="academic-directory offering-directory">
<div class="offering-content">
@if($sectionKey === null)
<h2>Choose a section</h2><p class="offering-intro">Open a section to see its course offerings across academic terms.</p>
<div class="hub-grid">
@foreach($sections as $section)
<a class="hub-card" href="{{ route('admin.course-offerings', ['section' => $section->section_id]) }}"><i class="ri-group-line" aria-hidden="true"></i><div><strong>{{ $section->display_name }}</strong><span>{{ $sectionCounts[$section->section_id] ?? 0 }} course offerings</span></div><i class="ri-arrow-right-s-line" aria-hidden="true"></i></a>
@endforeach
@if($sectionCounts[''] ?? 0)
<a class="hub-card" href="{{ route('admin.course-offerings', ['section' => 'unassigned']) }}"><i class="ri-group-line" aria-hidden="true"></i><div><strong>Unassigned section</strong><span>{{ $sectionCounts[''] }} course offerings</span></div><i class="ri-arrow-right-s-line" aria-hidden="true"></i></a>
@endif
</div>
@if($sections->isEmpty() && !($sectionCounts[''] ?? 0))<div class="empty-state"><strong>No sections or offerings yet.</strong><p>Create an offering to add a section and its courses here.</p></div>@endif
@elseif(!$selectedOffering)
<h2>{{ $selectedSection?->display_name ?? 'Unassigned section' }}</h2><p class="offering-intro">Choose a course to view its currently enrolled students. Each course shows its term, instructor, schedule, and room.</p>
<div class="table-container" role="region" tabindex="0" aria-label="Section course offerings"><table class="academic-table" aria-label="Section courses"><thead><tr><th scope="col">Course</th><th scope="col">Instructor</th><th scope="col">Academic term</th><th scope="col">Schedule / Room</th><th scope="col">Students</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead><tbody>
@forelse($offerings as $offering)<tr><td><strong class="table-primary">{{ $offering->course->course_code }}</strong><span class="table-secondary">{{ $offering->course->course_title }}</span></td><td>{{ $offering->instructor->name_with_middle_initial }}</td><td>{{ $offering->semester }}<span class="table-secondary">{{ $offering->academic_year }}</span></td><td>
    @include('instructor.partials.course-schedule-details', ['scheduleButton' => 'Schedule & Room'])
</td><td>{{ $offering->enrollments_count }}</td><td><span class="status-badge">{{ $offering->status->label() }}</span></td><td><a class="btn btn-sm btn-secondary" href="{{ route('admin.course-offerings', ['section' => $sectionKey, 'offering' => $offering->offering_id]) }}">View Details</a> <x-archive-delete type="course_offerings" :id="$offering->offering_id" /></td></tr>@empty<tr><td colspan="7">No courses offered for this section yet.</td></tr>@endforelse
</tbody></table></div>
{{ $offerings->withQueryString()->links() }}
@else
<section class="offering-info" aria-labelledby="selectedCourseTitle">
<div><span class="section-kicker">{{ $selectedSection?->display_name ?? 'Unassigned section' }}</span><h2 id="selectedCourseTitle"><code>{{ $selectedOffering->course->course_code }}</code><span>{{ $selectedOffering->course->course_title }}</span></h2><div class="offering-metadata"><span><i class="ri-calendar-line" aria-hidden="true"></i>{{ $selectedOffering->academic_year }} · {{ $selectedOffering->semester }}</span><span><i class="ri-user-star-line" aria-hidden="true"></i>{{ $selectedOffering->instructor->name_with_middle_initial }}</span><span class="status-badge {{ $selectedOffering->status->value === 'active' ? 'status-active' : 'status-inactive' }}">{{ $selectedOffering->status->label() }}</span></div></div>
<div class="offering-detail-actions"><a class="btn btn-primary" href="{{ route('admin.teaching.enrollment', ['offering_id' => $selectedOffering->offering_id]) }}"><i class="ri-team-line" aria-hidden="true"></i>Manage enrolled students</a><a class="btn btn-secondary" href="{{ route('admin.teaching.courses.edit', $selectedOffering) }}"><i class="ri-edit-line" aria-hidden="true"></i>Edit offering & schedules</a></div>
</section>
<details class="offering-meetings"><summary><span><i class="ri-calendar-event-line" aria-hidden="true"></i>Meeting Schedules <small>({{ $selectedOffering->schedules->count() }})</small></span><i class="ri-arrow-down-s-line" aria-hidden="true"></i></summary>
<div class="table-container" role="region" tabindex="0" aria-label="Offering meeting schedules"><table class="academic-table" aria-label="Meeting schedules"><thead><tr><th scope="col">Day</th><th scope="col">Start / End time</th><th scope="col">Classification</th><th scope="col">Room</th></tr></thead><tbody>
@forelse($selectedOffering->schedules as $schedule)<tr><td>{{ $schedule->day_of_week }}</td><td>{{ \Illuminate\Support\Carbon::parse($schedule->start_time)->format('g:i A') }}–{{ \Illuminate\Support\Carbon::parse($schedule->end_time)->format('g:i A') }}</td><td>{{ $schedule->schedule_type }}</td><td>{{ $schedule->room?->room_name ?? 'No room assigned' }}</td></tr>@empty<tr><td colspan="4"><div class="empty-state">No schedule assigned.</div></td></tr>@endforelse
</tbody></table></div></details>
<section class="offering-students" aria-labelledby="offeringStudentsTitle"><div class="card-header"><h3 id="offeringStudentsTitle">Enrolled Students <span class="status-badge">{{ $enrollments->total() }}</span></h3></div>
<div class="table-container" role="region" aria-label="Enrolled students" tabindex="0"><table class="academic-table" aria-label="Enrolled students"><thead><tr><th scope="col">University ID</th><th scope="col">Student Name</th><th scope="col">Academic Section</th><th scope="col">Enrollment Status</th></tr></thead><tbody>
@forelse($enrollments as $enrollment)<tr><td><code class="id-badge">{{ $enrollment->student->university_id }}</code></td><td><strong class="table-primary">{{ $enrollment->student->roster_name }}</strong></td><td>{{ $enrollment->student->academicSection?->display_name ?? 'Not assigned' }}</td><td><span class="status-badge {{ $enrollment->status->value === 'active' ? 'status-active' : 'status-inactive' }}">{{ ucfirst($enrollment->status->value) }}</span></td></tr>@empty<tr><td colspan="4"><div class="empty-state empty-state--stacked"><i class="ri-team-line" aria-hidden="true"></i><strong>No students are currently enrolled in this offering.</strong><span>Add eligible students to build the course roster.</span><a class="btn btn-primary" href="{{ route('admin.teaching.enrollment', ['offering_id' => $selectedOffering->offering_id]) }}">Manage enrolled students</a></div></td></tr>@endforelse
</tbody></table></div>{{ $enrollments->withQueryString()->links() }}</section>
@endif
</div></div>
<style>.offering-meeting-summary{white-space:nowrap;padding:4px 0;line-height:1.5}</style>
@endsection
@section('extra-styles')
@include('admin.partials.management-hub-styles')
@include('instructor.partials.course-schedule-details-styles')
<style>
.offering-content{padding:20px}.offering-content h2{font-size:1.15rem;margin:0 0 6px;color:var(--vx-text)}.offering-intro{color:var(--vx-text-muted);margin:0 0 20px;font-size:.85rem}.offering-path{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.offering-path a{color:var(--vx-brand-strong)}.offering-card{align-items:start}.offering-meetings{margin-bottom:20px;padding:14px;border:1px solid var(--vx-border);border-radius:10px}.offering-meetings summary{cursor:pointer;font-weight:600}.offering-meetings p{margin-top:10px;color:var(--vx-text-muted)}.offering-content h3{margin-bottom:12px}.offering-content .table-container{overflow-x:auto}.offering-content table{min-width:480px}@media(max-width:600px){.offering-content{padding:16px}.offering-directory .academic-toolbar{gap:12px;align-items:flex-start;flex-direction:column}}
.offering-info{display:grid;gap:18px;padding:18px 0 22px}.offering-info h2{display:flex;flex-wrap:wrap;align-items:baseline;gap:10px;line-height:1.5;margin:6px 0 10px}.offering-info h2 code{font-size:.85rem;padding:3px 7px;border-radius:6px;background:var(--vx-brand-soft);color:var(--vx-brand-strong)}.offering-info h2 span{font-size:1.1rem}.offering-metadata{display:flex;gap:12px;align-items:center;flex-wrap:wrap;color:var(--vx-text-muted);font-size:.8rem}.offering-metadata>span{display:inline-flex;gap:6px;align-items:center}.offering-detail-actions{display:flex;flex-wrap:wrap;gap:10px}.offering-detail-actions .btn{min-height:40px;display:inline-flex;gap:7px;align-items:center}.offering-meetings{padding:0;overflow:hidden;background:var(--vx-surface)}.offering-meetings summary{display:flex;align-items:center;justify-content:space-between;padding:16px;list-style:none}.offering-meetings summary::-webkit-details-marker{display:none}.offering-meetings summary>span{display:flex;gap:8px;align-items:center}.offering-meetings[open] summary>i{transform:rotate(180deg)}.offering-meetings small{color:var(--vx-text-muted)}.offering-students{border:1px solid var(--vx-border);border-radius:12px;overflow:hidden;background:var(--vx-surface)}.offering-students .card-header{padding:16px}.offering-students h3{margin:0;display:flex;align-items:center;gap:10px;font-size:1rem}.offering-students td,.offering-meetings td{padding:13px 16px}.offering-students tbody tr:hover{background:var(--vx-surface-muted)}@media(max-width:600px){.offering-detail-actions{flex-direction:column}.offering-detail-actions .btn{justify-content:center;width:100%}}
</style>
@endsection
