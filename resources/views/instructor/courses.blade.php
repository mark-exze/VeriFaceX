@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')
@section('page-title', auth()->user()->isAdministrator() ? 'Create Course Offering' : 'Year & Sections')
@section('header-icon', 'ri-book-2-line')
@section('header-section', auth()->user()->isAdministrator() ? 'Academics' : 'Teaching')
@section('header-page', auth()->user()->isAdministrator() ? 'Course Offerings' : 'Year & Sections')
@section('content')
@php
    $createPanelOpen = auth()->user()->isAdministrator() || $errors->any();
    $academicYearStart = (int) now()->format('Y');
    $academicYearStarts = range($academicYearStart - 1, $academicYearStart + 3);
    $selectedCourseId = (string) old('course_id', $courses->first()?->course_id);
@endphp
<x-page-hero kicker="Teaching" :title="auth()->user()->isAdministrator() ? 'Create Course Offering' : 'Year & Sections'" summary="Create course offerings, assign instructors, and manage weekly meeting schedules." icon="ri-book-2-line" id="coursesPageTitle">
    <button type="button" class="btn btn-primary create-offering-toggle" id="createOfferingToggle" aria-controls="createOfferingPanel" aria-haspopup="dialog"><i class="ri-add-line" aria-hidden="true"></i><span>Create Course Offering</span></button>
</x-page-hero>
@if(auth()->user()->isAdministrator())
@include('admin.partials.section-tabs')
@endif

<dialog class="table-detail-dialog offering-dialog" aria-labelledby="createOfferingTitle" id="createOfferingPanel" data-initially-open="{{ $createPanelOpen ? 'true' : 'false' }}"><header class="table-detail-dialog-header"><h2 class="offering-dialog-title" id="createOfferingTitle"><i class="ri-add-line" aria-hidden="true"></i>Create Course Offering</h2><button type="button" class="btn btn-secondary" data-close-create-panel>Close</button></header>
<div class="table-detail-dialog-content">
@if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route(auth()->user()->teachingRoutePrefix().'courses.store') }}" class="offering-form">@csrf
@if(auth()->user()->isAdministrator())
<div class="form-group"><label for="offeringInstructor">Assigned Instructor</label><select class="form-input" id="offeringInstructor" name="instructor_id" required><option value="">Choose instructor</option>@foreach($instructors as $instructor)<option value="{{ $instructor->user_id }}" @selected((string) old('instructor_id') === (string) $instructor->user_id)>{{ $instructor->name_with_middle_initial }}</option>@endforeach</select><x-field-error field="instructor_id" /></div>
@endif
<div class="form-group"><label for="offeringCourse">Course</label><select class="form-input" id="offeringCourse" name="course_id" required>@foreach($courses as $course)<option value="{{ $course->course_id }}" data-year-level="{{ $course->year_level }}" data-term="{{ $course->term }}" @selected($selectedCourseId === (string) $course->course_id)>{{ $course->course_code }} - {{ $course->course_title }}</option>@endforeach</select><x-field-error field="course_id" /></div>
<div class="form-group"><label for="offeringProgram">Program</label><select class="form-input" id="offeringProgram" name="program" required><option value="BSIT" @selected(old('program', 'BSIT') === 'BSIT')>BSIT</option></select><x-field-error field="program" /></div>
<div class="form-group"><label for="offeringYearLevel">Year Level</label><select class="form-input" id="offeringYearLevel" name="year_level" required>@foreach(range(1, 4) as $yearLevel)<option value="{{ $yearLevel }}" @selected((int) old('year_level', 1) === $yearLevel)>Year {{ $yearLevel }}</option>@endforeach</select><x-field-error field="year_level" /></div>
<div class="form-group"><label for="offeringSection">Section</label><select class="form-input" id="offeringSection" name="section" required>@foreach(range('A', 'E') as $section)<option value="{{ $section }}" @selected(old('section', 'A') === $section)>Section {{ $section }}</option>@endforeach</select><x-field-error field="section" /></div>
<div class="form-group"><label for="offeringSemester">Semester</label><select class="form-input" id="offeringSemester" name="semester" required>@foreach(['First Semester', 'Second Semester', 'Summer'] as $semester)<option value="{{ $semester }}" @selected(old('semester', 'First Semester') === $semester)>{{ $semester }}</option>@endforeach</select><x-field-error field="semester" /></div>
<div class="form-group"><label for="offeringAcademicYear">Academic Year</label><select class="form-input" id="offeringAcademicYear" name="academic_year" required>@foreach($academicYearStarts as $yearStart)@php($academicYear = $yearStart.'-'.($yearStart + 1))<option value="{{ $academicYear }}" @selected(old('academic_year', $academicYearStart.'-'.($academicYearStart + 1)) === $academicYear)>{{ $academicYear }}</option>@endforeach</select><x-field-error field="academic_year" /></div>
<div class="meeting-section"><div class="meeting-heading"><div><strong>Meeting Schedules</strong><p>Add every weekly meeting for this section.</p></div><button type="button" class="btn btn-sm btn-secondary" id="addMeeting"><i class="ri-add-line"></i> Add Meeting</button></div><div id="meetingRows">@foreach(old('schedules', [[]]) as $scheduleIndex => $submittedSchedule)@include('instructor.partials.schedule-fields', ['scheduleIndex' => $scheduleIndex, 'schedule' => null])@endforeach</div><template id="meetingTemplate">@include('instructor.partials.schedule-fields', ['scheduleIndex' => '__INDEX__', 'schedule' => null])</template></div><input type="hidden" name="status" value="active"><div class="offering-dialog-footer"><button class="btn btn-primary">Create Course Offering</button></div></form></div></dialog>
@unless(auth()->user()->isAdministrator())
<div class="section-overview-grid">
@forelse($sectionSummaries as $summary)
<a class="card section-overview-card" href="{{ route('instructor.courses.section', $summary['key']) }}">
<div class="section-card-heading"><span class="section-card-icon" aria-hidden="true"><i class="ri-group-line"></i></span><h2>{{ $summary['section']?->display_name ?? 'Unassigned section' }}</h2></div>
<div class="section-overview-counts"><span><strong>{{ $summary['students'] }}</strong> enrolled students</span><span><strong>{{ $summary['courses'] }}</strong> courses</span></div>
<span class="section-overview-action">View Courses <i class="ri-arrow-right-line" aria-hidden="true"></i></span></a>
@empty
<div class="card offering-empty-card"><h2>No assigned sections yet</h2><p>Create a course offering to get started.</p><button type="button" class="btn btn-primary" onclick="setCreateOfferingPanel(true)">Create first offering</button></div>
@endforelse
</div>
@include('instructor.partials.section-course-styles')
@endunless

@endsection
@section('extra-styles')
@include('instructor.partials.offering-form-styles')
<style>.create-offering-toggle{display:inline-flex;align-items:center;gap:7px;white-space:nowrap}.course-offering-create-panel:not([open]){display:none!important}.course-offering-create-panel{width:min(960px,calc(100% - 24px));max-height:calc(100dvh - 24px);margin:auto!important;padding:0!important;overflow:auto;overscroll-behavior:contain;background:var(--vx-surface);color:var(--vx-text)}.course-offering-create-panel::backdrop{background:rgba(10,22,17,.65)}.schedule-line{margin-bottom:6px}.schedule-line small{display:block;color:#65736c}@media(max-width:700px){.create-offering-toggle{justify-content:center;width:100%}}</style>@endsection
@section('extra-scripts')
<script>
const createOfferingToggle = document.getElementById('createOfferingToggle');
const createOfferingPanel = document.getElementById('createOfferingPanel');
const offeringCourse = document.getElementById('offeringCourse');
const offeringYearLevel = document.getElementById('offeringYearLevel');
const offeringSemester = document.getElementById('offeringSemester');

function syncCoursePlacement() {
    const selectedCourse = offeringCourse?.selectedOptions[0];
    const yearLevel = selectedCourse?.dataset.yearLevel;
    const term = selectedCourse?.dataset.term;

    if (yearLevel && offeringYearLevel.querySelector(`option[value="${yearLevel}"]`)) {
        offeringYearLevel.value = yearLevel;
    }
    if (term && offeringSemester.querySelector(`option[value="${term}"]`)) {
        offeringSemester.value = term;
    }
}

offeringCourse?.addEventListener('change', syncCoursePlacement);
@unless($errors->any()) syncCoursePlacement(); @endunless

if (createOfferingToggle && createOfferingPanel) {
    createOfferingToggle.addEventListener('click', () => createOfferingPanel.showModal());
    createOfferingPanel.querySelector('[data-close-create-panel]').addEventListener('click', () => createOfferingPanel.close());
    createOfferingPanel.addEventListener('close', () => {
        @if(auth()->user()->isAdministrator())
            window.location.assign({{ Illuminate\Support\Js::from(route('admin.course-offerings')) }});
        @else
            createOfferingToggle.focus();
        @endif
    });
    if (createOfferingPanel.dataset.initiallyOpen === 'true') createOfferingPanel.showModal();
}

</script>
@include('instructor.partials.offering-meetings-script')
@endsection
