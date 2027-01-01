@extends('layouts.admin')
@section('page-title', 'Enrollment Oversight - VeriFaceX')
@section('header-section', 'Academic Oversight')
@section('header-page', 'Enrollments')
@section('header-icon', 'ri-user-add-line')
@section('content')
<x-page-hero kicker="Academic Oversight" title="Enrollment Oversight" summary="Review student enrollment records maintained by each course offering's assigned Instructor." icon="ri-user-add-line" id="enrollmentsPageTitle">
    <dl class="vx-page-hero-stat" aria-label="Enrollment summary">
        <div><dt>Records</dt><dd>{{ $enrollments->total() }} {{ \Illuminate\Support\Str::plural('enrollment', $enrollments->total()) }}</dd></div>
        <div><dt><i class="ri-eye-line" aria-hidden="true"></i> Access</dt><dd>Read-only oversight</dd></div>
    </dl>
</x-page-hero>

@include('admin.partials.section-tabs')
<section class="academic-directory enrollment-directory">


    <div class="academic-toolbar">
        <div class="enrollment-toolbar-copy"><strong>Enrollment directory</strong><span>Search and narrow Instructor-managed records</span></div>
        <a class="btn btn-secondary" href="{{ route('admin.course-offerings') }}"><i class="ri-stack-line"></i> Year & Sections</a>
    </div>

    <x-filter-panel :active="request()->anyFilled(['course_id', 'section_id', 'status'])">
    <x-slot:search>
        <label class="enrollment-search"><span>Search enrollments</span><span class="search-control"><i class="ri-search-line" aria-hidden="true"></i><input class="form-input" type="search" name="search" form="admin-enrollment-filters" value="{{ request('search') }}" placeholder="Student, ID, course, or Instructor"></span></label>
    </x-slot:search>
    <form data-dependent-filters="enrollments" data-filter-url="{{ route('filters.options') }}" id="admin-enrollment-filters" class="enrollment-filters" method="GET" action="{{ route('admin.enrollments') }}" data-enrollment-filters>
        <label><span>Offered course</span><select name="course_id" class="form-input"><option value="">All offered courses</option>@foreach($courses as $course)<option value="{{ $course->course_id }}" @selected((string) request('course_id') === (string) $course->course_id)>{{ $course->course_code }} — {{ $course->course_title }}</option>@endforeach</select></label>
        <label><span>Section</span><select name="section_id" class="form-input"><option value="">All sections</option>@foreach($sections as $section)<option value="{{ $section->section_id }}" @selected((string) request('section_id') === (string) $section->section_id)>{{ $section->display_name }}</option>@endforeach</select></label>
        <label><span>Status</span><select name="status" class="form-input"><option value="">All statuses</option>@foreach(\App\Enums\EnrollmentStatus::cases() as $status)<option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ ucfirst($status->value) }}</option>@endforeach</select></label>
        <div class="enrollment-filter-actions"><button class="btn btn-primary" type="submit"><i class="ri-filter-3-line"></i> Apply</button>@if(request()->anyFilled(['search','course_id','section_id','status']))<a class="btn btn-secondary" href="{{ route('admin.enrollments') }}">Clear</a>@endif</div>
    </form>
    </x-filter-panel>


<div class="table-container" role="region" aria-label="Course enrollments" tabindex="0">
        <table aria-label="Course enrollments" class="academic-table">
            <thead><tr><th scope="col">Student</th><th scope="col">Course</th><th scope="col">Section</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @forelse($enrollments as $enrollment)
                    <tr>
                        <td><strong class="table-primary">{{ $enrollment->student->full_name }}</strong><code class="id-badge">{{ $enrollment->student->university_id }}</code></td>
                        <td><span class="academic-code">{{ $enrollment->offering->course->course_code }}</span><strong class="table-primary">{{ $enrollment->offering->course->course_title }}</strong><span class="table-secondary"><i class="ri-user-line"></i> {{ $enrollment->offering->instructor->full_name }}</span></td>
                        <td><span class="table-primary">{{ $enrollment->offering->section?->display_name ?? '—' }}</span></td>
                        <td><span class="status-badge {{ $enrollment->status === \App\Enums\EnrollmentStatus::Dropped ? 'status-not-enrolled' : 'status-enrolled' }}">{{ ucfirst($enrollment->status->value) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="4"><div class="empty-state empty-state--stacked"><i class="ri-user-add-line"></i><strong>No enrollments found</strong><span>@if(request()->anyFilled(['search','course_id','section_id','status'])) No enrollments match the current search and filters. @else No Instructor-managed enrollments exist yet. @endif</span>@if(request()->anyFilled(['search','course_id','section_id','status']))<a class="btn btn-secondary btn-sm" href="{{ route('admin.enrollments') }}">Clear filters</a>@endif</div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $enrollments->withQueryString()->links() }}
</section>
@endsection

@section('extra-styles')
<style>
.enrollment-directory .academic-toolbar { padding: 16px 20px; flex-wrap: wrap; }
.enrollment-toolbar-copy { display: grid; gap: 4px; }
.enrollment-toolbar-copy strong { color: var(--vx-text); font-size: .9rem; }
.enrollment-toolbar-copy span { color: var(--vx-text-muted); font-size: .76rem; }
.enrollment-directory > .vx-filter-shell { padding: 16px 20px; margin: 0; border-bottom: 1px solid var(--vx-border); }
.enrollment-search { display: grid; gap: 6px; }
.enrollment-search > span:first-child { font-size: .75rem; font-weight: 600; color: var(--vx-text-muted); }
.enrollment-filters { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; align-items: end; padding: 16px; background: var(--vx-surface-muted); border: 1px solid var(--vx-border); border-radius: 10px; }
.enrollment-filters label { display: grid; gap: 6px; min-width: 0; }
.enrollment-filters label > span { font-size: .73rem; font-weight: 600; color: var(--vx-text-muted); }
.enrollment-filters .form-input { width: 100%; min-width: 0; }
.enrollment-filter-actions { display: flex; flex-wrap: wrap; gap: 8px; grid-column: 1 / -1; }
.enrollment-directory .academic-table { width: 100%; min-width: 680px; table-layout: fixed; }
.enrollment-directory .academic-table th:nth-child(1) { width: 30%; }
.enrollment-directory .academic-table th:nth-child(2) { width: 38%; }
.enrollment-directory .academic-table th:nth-child(3) { width: 17%; }
.enrollment-directory .academic-table th:nth-child(4) { width: 15%; }
.enrollment-directory .academic-table td { overflow-wrap: anywhere; vertical-align: top; }
.enrollment-directory .academic-code, .enrollment-directory .id-badge { display: inline-block; margin: 3px 0; }
.enrollment-directory .academic-table:has(td[colspan]) { min-width: 0; }
@media (max-width: 1100px) { .enrollment-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 768px) {
    .enrollment-directory .academic-toolbar, .enrollment-directory > .vx-filter-shell { padding: 14px; }
    .enrollment-filters { grid-template-columns: 1fr; padding: 12px; }
    .enrollment-directory .academic-table:has(td[colspan]) thead { display: none; }
}
</style>
@endsection

@section('extra-scripts')
<script>
const enrollmentFilters=document.querySelector('[data-enrollment-filters]');
enrollmentFilters?.querySelectorAll('select').forEach(select=>select.addEventListener('change',()=>enrollmentFilters.requestSubmit()));
</script>
@endsection
