@extends('layouts.admin')

@section('page-title', 'Manage Courses - VeriFaceX')
@section('header-section', 'Academics')
@section('header-page', 'Courses')
@section('header-icon', 'ri-book-open-line')

@section('content')
<x-page-hero kicker="Curriculum catalog" title="Manage Courses" summary="Maintain course identities, teaching loads, and curriculum placement." icon="ri-book-open-line" id="coursesPageTitle">
    <dl class="vx-page-hero-stat" aria-label="Course catalog summary">
        <div><dt>Catalog</dt><dd>{{ $courses->total() }} Courses</dd></div>
        <div><dt>Coverage</dt><dd>Years 1–4</dd></div>
        <div><dt>Structure</dt><dd>Normalized catalog</dd></div>
    </dl>
</x-page-hero>

@include('admin.partials.section-tabs')
<div class="academic-directory course-directory">


    <div class="academic-toolbar">
        <div class="course-toolbar-title"><strong>Course catalog</strong><span>{{ $courses->total() }} {{ Str::plural('course', $courses->total()) }}{{ request('search') ? ' matching your search' : ' in the catalog' }}</span></div><button class="btn btn-primary" onclick="document.getElementById('addModal').style.display='flex'"><i class="ri-add-line"></i> Add Course</button>
        <form method="GET" action="{{ route('admin.courses') }}" class="academic-search" data-course-search>
            <span class="search-control"><i class="ri-search-line" aria-hidden="true"></i><input type="search" name="search" class="form-input" aria-label="Search courses" placeholder="Search code or title" value="{{ request('search') }}"></span>
            @if(request('search'))<a class="btn btn-secondary" href="{{ route('admin.courses') }}">Clear</a>@endif
        </form>
    </div>

<div class="table-container academic-table-scroll" role="region" aria-label="Course catalog" tabindex="0"><table aria-label="Course catalog" class="academic-table courses-table"><colgroup><col style="width:16%"><col style="width:35%"><col style="width:24%"><col style="width:10%"><col style="width:15%"></colgroup><thead><tr><th scope="col">Code</th><th scope="col">Title</th><th scope="col">Year / semester</th><th scope="col">Units</th><th scope="col"><span class="sr-only">Details</span></th></tr></thead><tbody>
        @forelse($courses as $course)
        <tr class="course-summary-row"><td><span class="academic-code">{{ $course->course_code }}</span></td><td><strong class="table-primary">{{ $course->course_title }}</strong></td><td><strong>{{ $course->year_level ? 'Year '.$course->year_level : '—' }}</strong><span class="table-secondary">{{ $course->term ?? 'Not specified' }}</span></td><td>{{ $course->units ?? '—' }}</td><td><button type="button" class="btn btn-sm btn-secondary" data-course-details aria-haspopup="dialog" data-detail-title="Course details for {{ $course->course_code }}" data-detail-source="courseDetails{{ $course->course_id }}" aria-label="Show details for {{ $course->course_code }}">Details <i class="ri-external-link-line" aria-hidden="true"></i></button></td></tr>
        <tr id="courseDetails{{ $course->course_id }}" class="course-detail-row" hidden><td colspan="5"><div class="course-detail-panel"><div><strong>Teaching hours</strong><div class="course-hours"><span>Lecture <b>{{ $course->lecture_hours ?? '—' }} hr</b></span><span>Laboratory <b>{{ $course->laboratory_hours ?? '—' }} hr</b></span></div></div><div><strong>Availability</strong><div style="margin-top:8px"><span class="status-badge status-{{ strtolower($course->status) }} course-status"><span class="status-dot"></span>{{ $course->status }}</span></div><span class="table-secondary">{{ $course->offerings_count }} {{ Str::plural('offering', $course->offerings_count) }}</span></div><div class="academic-row-actions">
            <button class="btn btn-sm btn-secondary" type="button" data-close-table-detail onclick='editCourse(@json($course))'><i class="ri-edit-line"></i> Edit</button>
            @if($course->status === \App\Models\Course::STATUS_INACTIVE)
                <form method="POST" action="{{ route('admin.courses.reactivate', $course->course_id) }}">@csrf @method('PUT')<button class="btn btn-sm btn-primary" type="submit" data-app-confirm data-confirm-tone="success" data-confirm-kicker="Restore course availability" data-confirm-title="Reactivate Course?" data-confirm-message="{{ $course->course_code }} — {{ $course->course_title }} will be available for new course offerings again." data-confirm-cancel="Keep inactive" data-confirm-label="Reactivate course" data-confirm-icon="ri-refresh-line"><i class="ri-refresh-line"></i> Reactivate</button></form>
            @elseif($course->offerings_count === 0)
                <form method="POST" action="{{ route('admin.courses.deactivate', $course->course_id) }}">@csrf @method('PUT')<button class="btn btn-sm btn-danger" type="submit" data-app-confirm data-confirm-tone="danger" data-confirm-kicker="Course availability" data-confirm-title="Deactivate Course?" data-confirm-message="{{ $course->course_code }} — {{ $course->course_title }} will no longer be available for new course offerings. Existing offerings and attendance history will remain intact." data-confirm-cancel="Keep active" data-confirm-label="Deactivate course" data-confirm-icon="ri-forbid-line"><i class="ri-forbid-line"></i> Deactivate</button></form>
            @else
                <button class="btn btn-sm academic-delete-locked" type="button" disabled title="This course has {{ $course->offerings_count }} linked {{ Str::plural('offering', $course->offerings_count) }} and cannot be deactivated"><i class="ri-lock-line"></i> In use</button>
            @endif
<x-archive-delete type="courses" :id="$course->course_id" />        </div></div></td></tr>
        @empty <tr><td colspan="5"><div class="empty-state empty-state--stacked"><i class="ri-book-open-line"></i><strong>{{ request('search') ? 'No courses match your search.' : 'No courses have been created yet.' }}</strong><span>{{ request('search') ? 'Try another course code or title.' : 'Add the first course to begin building the catalog.' }}</span></div></td></tr> @endforelse
    </tbody></table></div>@if($courses->total())<div class="course-table-footer"><span>Showing {{ $courses->firstItem() }}–{{ $courses->lastItem() }} of {{ $courses->total() }} courses</span>{{ $courses->withQueryString()->links() }}</div>@endif
</div>

@foreach(['add' => ['Add Course', route('admin.courses.store')], 'edit' => ['Edit Course', '']] as $key => [$title, $action])
<div id="{{ $key }}Modal" class="modal"><div class="modal-content academic-modal"><div class="modal-header"><div><span class="modal-kicker">Academic master data</span><h3 class="modal-title">{{ $title }}</h3><p>{{ $key === 'add' ? 'Create a reusable course definition.' : 'Update the course while preserving linked records.' }}</p></div><button type="button" class="modal-close" onclick="this.closest('.modal').style.display='none'" aria-label="Close">&times;</button></div>
<form method="POST" action="{{ $action }}" @if($key === 'edit') id="editForm" @endif><input type="hidden" name="_academic_form" value="{{ $key }}"><input type="hidden" name="_academic_record" value="{{ old('_academic_record') }}">@csrf @if($key === 'edit') @method('PUT') @endif
<div class="modal-body academic-form-grid">
<div class="academic-form-section"><span>Course identity</span></div>
<div class="form-group"><label class="form-label" for="{{ $key === 'edit' ? 'editCode' : 'add-course_code' }}">Course Code</label><input class="form-input" name="course_code" @if($key === 'edit') id="editCode" @else id="add-course_code" @endif required>@if(old('_academic_form') === $key)<x-field-error field="course_code" />@endif</div>
<div class="form-group"><label class="form-label" for="{{ $key === 'edit' ? 'editTitle' : 'add-course_title' }}">Descriptive Title</label><input class="form-input" name="course_title" @if($key === 'edit') id="editTitle" @else id="add-course_title" @endif required>@if(old('_academic_form') === $key)<x-field-error field="course_title" />@endif</div>
<div class="academic-form-section"><span>Teaching load</span></div><div class="form-group"><label class="form-label" for="{{ $key === 'edit' ? 'editUnits' : 'add-units' }}">Units</label><input type="number" min="1" max="30" class="form-input" name="units" @if($key === 'edit') id="editUnits" @else id="add-units" @endif required>@if(old('_academic_form') === $key)<x-field-error field="units" />@endif</div><div class="form-group"><label class="form-label" for="{{ $key === 'edit' ? 'editLectureHours' : 'add-lecture_hours' }}">Lecture Hours</label><input type="number" min="0" max="30" class="form-input" name="lecture_hours" @if($key === 'edit') id="editLectureHours" @else id="add-lecture_hours" @endif required>@if(old('_academic_form') === $key)<x-field-error field="lecture_hours" />@endif</div><div class="form-group"><label class="form-label" for="{{ $key === 'edit' ? 'editLaboratoryHours' : 'add-laboratory_hours' }}">Laboratory Hours</label><input type="number" min="0" max="30" class="form-input" name="laboratory_hours" @if($key === 'edit') id="editLaboratoryHours" @else id="add-laboratory_hours" @endif required>@if(old('_academic_form') === $key)<x-field-error field="laboratory_hours" />@endif</div><div class="academic-form-section"><span>Curriculum placement</span></div><div class="form-group"><label class="form-label" for="{{ $key === 'edit' ? 'editYearLevel' : 'add-year_level' }}">Year Offered</label><select class="form-input" name="year_level" @if($key === 'edit') id="editYearLevel" @else id="add-year_level" @endif required>@foreach(range(1,4) as $year)<option value="{{ $year }}">Year {{ $year }}</option>@endforeach</select>@if(old('_academic_form') === $key)<x-field-error field="year_level" />@endif</div><div class="form-group"><label class="form-label" for="{{ $key === 'edit' ? 'editTerm' : 'add-term' }}">Term</label><select class="form-input" name="term" @if($key === 'edit') id="editTerm" @else id="add-term" @endif required>@foreach(['First Semester','Second Semester','Summer'] as $term)<option>{{ $term }}</option>@endforeach</select>@if(old('_academic_form') === $key)<x-field-error field="term" />@endif</div>
</div><div class="modal-footer"><button type="button" class="btn btn-secondary" onclick="this.closest('.modal').style.display='none'">Cancel</button><button class="btn btn-primary" type="submit">{{ $key === 'add' ? 'Create Course' : 'Save Changes' }}</button></div></form></div></div>
@endforeach

<script>function editCourse(course){document.querySelector('#editForm [name="_academic_record"]').value=course.course_id;document.getElementById('editCode').value=course.course_code;document.getElementById('editTitle').value=course.course_title;document.getElementById('editUnits').value=course.units??'';document.getElementById('editLectureHours').value=course.lecture_hours??'';document.getElementById('editLaboratoryHours').value=course.laboratory_hours??'';document.getElementById('editYearLevel').value=course.year_level??1;document.getElementById('editTerm').value=course.term??'First Semester';document.getElementById('editForm').action=@json(url('/admin/courses'))+'/'+course.course_id;document.getElementById('editModal').style.display='flex'}</script>
<style>
.course-directory .academic-toolbar{display:flex;gap:16px;flex-wrap:wrap;padding:20px 24px}
.course-toolbar-title{display:grid;gap:4px;margin-right:auto}.course-toolbar-title strong{font-size:1rem;color:var(--vx-text)}.course-toolbar-title span{font-size:.78rem;color:var(--vx-text-muted)}
.course-directory .academic-search{width:min(420px,100%);margin:0}
.course-directory .courses-table{width:100%;min-width:900px;table-layout:fixed}
.course-detail-row[hidden]{display:none!important}.course-detail-panel{display:grid;grid-template-columns:1fr 1fr auto;gap:24px;align-items:start}.course-detail-panel>div>strong{font-size:.78rem}.course-directory .course-detail-row{background:var(--vx-surface-muted)!important}.course-directory .courses-table .course-summary-row td{vertical-align:middle}.course-directory .courses-table .course-summary-row .academic-code{margin:0}@media(max-width:700px){.course-detail-panel{grid-template-columns:1fr 1fr}.course-detail-panel .academic-row-actions{grid-column:1/-1}}
.portal-ui .course-directory .courses-table th{padding:14px 20px!important;background:var(--vx-surface-muted);font-size:.73rem;color:var(--vx-text-secondary);font-weight:700}
.portal-ui .course-directory .courses-table td{padding:18px 20px!important;vertical-align:top;border-bottom:1px solid var(--vx-border);line-height:1.5}
.course-directory .courses-table tbody tr:nth-child(even){background:var(--vx-surface-raised)}.course-directory .courses-table tbody tr:hover,.course-directory .courses-table tbody tr:focus-within{background:var(--vx-brand-faint)}
.course-directory .courses-table .academic-code{display:inline-flex;font-size:.8rem;letter-spacing:.025em;margin-bottom:7px;padding:4px 8px;border-radius:6px;font-weight:700}
.course-directory .courses-table .table-primary{font-size:.84rem;line-height:1.5;overflow-wrap:anywhere}.course-directory .courses-table .table-secondary{margin-top:5px;font-size:.75rem;line-height:1.5}
.course-hours{display:grid;gap:3px;margin-top:6px;font-size:.75rem;color:var(--vx-text-muted)}.course-hours span{display:flex;justify-content:space-between;gap:12px;max-width:160px}.course-hours b{font-weight:500;color:var(--vx-text-secondary);font-variant-numeric:tabular-nums}
.course-directory .course-status{font-size:.73rem;margin:0;padding:5px 9px}.course-directory .academic-row-actions{display:flex;gap:8px;flex-wrap:wrap;align-items:center}.course-directory .academic-row-actions .btn{min-height:34px;white-space:nowrap}
.course-directory .academic-row-actions .btn-danger{background:var(--vx-surface);color:var(--vx-danger-strong);border:1px solid var(--vx-border-strong);box-shadow:none}.course-directory .academic-row-actions .btn-danger:hover{background:var(--vx-danger-soft)}
.course-table-footer{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:14px 24px;color:var(--vx-text-muted);font-size:.75rem;flex-wrap:wrap}
@media(max-width:700px){.course-directory .academic-toolbar{padding:16px;gap:12px}.course-toolbar-title{flex:1}.course-directory .academic-search{width:100%}.course-directory .academic-table-scroll{overflow-x:auto}.course-table-footer{padding:14px 16px}}
</style>
@include('admin.partials.academic-form-recovery', ['baseUrl' => url('/admin/courses'), 'fields' => ["course_code", "course_title", "units", "lecture_hours", "laboratory_hours", "year_level", "term"]])
@endsection
