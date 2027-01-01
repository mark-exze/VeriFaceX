@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')
@section('page-title', 'Class Roster')
@section('header-icon', 'ri-team-line')
@section('header-section', 'Teaching')
@section('header-page', 'Class Roster')
@section('content')
@if(auth()->user()->isAdministrator())
<a class="btn btn-secondary" href="{{ route('admin.course-offerings', ['section' => $offering->section_id ?? 'unassigned', 'offering' => $offering->offering_id]) }}">Back to Offering</a>
@endif

@include('admin.partials.teaching-navigation')
<x-page-hero kicker="Class roster" title="{{ $offering->course->course_code }} — {{ $offering->course->course_title }}" summary="{{ $offering->section?->display_name ?? 'No section' }} · {{ $offering->semester }} {{ $offering->academic_year }}" icon="ri-team-line" id="classRosterPageTitle">
    <dl class="vx-page-hero-stat directory-hero-stats" aria-label="Roster overview">
        <div><dt>Active enrollments</dt><dd>{{ number_format($activeCount) }}</dd></div>
        <div><dt>Eligible to enroll</dt><dd>{{ number_format($availableStudents->count()) }}</dd></div>
    </dl>
</x-page-hero>
<section class="card class-roster-card" aria-labelledby="rosterStudentsTitle">
    <div class="roster-toolbar">
        <div class="roster-heading-actions">
            <h2 id="rosterStudentsTitle">Enrolled students</h2>
            <button type="button" class="btn btn-primary" data-open-enrollment aria-haspopup="dialog" aria-controls="rosterEnrollment">Enroll Students</button>
        </div>
        <form method="get" action="{{ auth()->user()->isAdministrator() ? route('admin.teaching.enrollment') : route('instructor.class-roster', $offering) }}" class="roster-search">
            @if(auth()->user()->isAdministrator())<input type="hidden" name="offering_id" value="{{ $offering->offering_id }}">@endif
            <input type="hidden" name="per_page" value="{{ $enrollments->perPage() }}">
            <label for="rosterStudentSearch">Find a student</label>
            <div class="roster-search-controls">
                <span class="roster-search-input">
                    <i class="ri-search-line" aria-hidden="true"></i>
                    <input id="rosterStudentSearch" name="search" class="form-input" type="search" value="{{ request('search') }}" placeholder="Name or university ID">
                </span>
                <button class="btn btn-secondary" type="submit">Search</button>
            </div>
            @if(request()->filled('search'))<a href="{{ auth()->user()->isAdministrator() ? route('admin.teaching.enrollment', ['offering_id' => $offering->offering_id, 'per_page' => $enrollments->perPage()]) : route('instructor.class-roster', [$offering, 'per_page' => $enrollments->perPage()]) }}">Clear search</a>@endif
        </form>
    </div>
    @if($enrollments->isNotEmpty())
        <form id="rosterBulkRemove" class="roster-bulk-actions" method="POST" action="{{ route(auth()->user()->teachingRoutePrefix().'enrollment.enroll') }}">
            @csrf
            <input type="hidden" name="offering_id" value="{{ $offering->offering_id }}">
            <span id="rosterSelectedCount" role="status">0 selected</span>
            <button type="button" class="btn btn-secondary" id="clearRosterSelection" disabled>Clear selection</button>
            <button type="submit" class="btn btn-danger" id="removeSelected" disabled>Remove selected</button>
        </form>
    @endif
    <div class="table-container" role="region" tabindex="0" aria-label="Course offering roster table"><table aria-label="Course offering student roster"><thead><tr><th scope="col" class="roster-selection">@if($enrollments->isNotEmpty())<input type="checkbox" id="selectVisibleRoster" aria-label="Select all visible students">@endif</th><th scope="col">Student Name</th><th scope="col">University ID</th><th scope="col">Academic Section</th><th scope="col">Enrollment Status</th><th scope="col" class="vx-table-actions">Actions</th></tr></thead><tbody>
@forelse($enrollments as $enrollment)
<tr data-roster-student><td class="roster-selection"><input type="checkbox" name="remove_ids[]" form="rosterBulkRemove" value="{{ $enrollment->enrollment_id }}" aria-label="Select {{ $enrollment->student->name_with_middle_initial }}"></td><td><strong class="table-primary">{{ $enrollment->student->name_with_middle_initial }}</strong></td><td><code class="id-badge">{{ $enrollment->student->university_id }}</code></td><td><span class="table-primary">{{ $enrollment->student->academicSection?->display_name ?? 'Not assigned' }}</span></td><td><span class="status-badge {{ $enrollment->status->value === 'active' ? 'status-enrolled' : 'status-not-enrolled' }}">{{ ucfirst($enrollment->status->value) }}</span></td><td class="vx-table-actions"><form method="POST" action="{{ route(auth()->user()->teachingRoutePrefix().'enrollment.remove', $enrollment) }}">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-danger">Remove</button></form></td></tr>
@empty<tr><td colspan="6"><div class="empty-state">{{ request()->filled('search') ? 'No students match your search.' : 'No students enrolled' }}</div></td></tr>@endforelse
</tbody></table></div>
{{ $enrollments->links() }}
</section>
<dialog id="rosterEnrollment" class="table-detail-dialog" aria-labelledby="rosterEnrollmentTitle" data-open="{{ request()->boolean('enroll') || $errors->hasAny(['student_ids', 'student_ids.*', 'offering_id']) ? 'true' : 'false' }}">
    <header class="table-detail-dialog-header">
        <div class="enrollment-dialog-title">
            <span class="enrollment-dialog-icon"><i class="ri-user-add-line" aria-hidden="true"></i></span>
            <h2 id="rosterEnrollmentTitle">Enroll Students</h2>
        </div>
        <button type="button" class="btn btn-secondary" data-close-enrollment>Close</button>
    </header>
    <form method="POST" class="table-detail-dialog-content roster-enrollment-form" action="{{ route(auth()->user()->teachingRoutePrefix().'enrollment.enroll') }}" @if(auth()->user()->isAdministrator()) data-refresh-roster @endif>
        @csrf
        <input type="hidden" name="offering_id" value="{{ $offering->offering_id }}">
        <div class="enrollment-destination">
            <div>
                <span class="table-secondary">Enrolling into</span>
                <strong>{{ $offering->course->course_code }} &middot; {{ $offering->course->course_title }}</strong>
                <small>{{ $offering->semester }} &middot; {{ $offering->academic_year }}</small>
            </div>
            <span class="status-badge status-active">{{ $offering->section?->display_name ?? 'No section assigned' }}</span>
        </div>
        @if($errors->any())<p role="alert" class="alert alert-error">{{ $errors->first() }}</p>@endif
        @if($availableStudents->isEmpty())
            <p>No eligible students are available to enroll.</p>
        @else
            <div class="roster-enrollment-filters">
                <label>Find available students
                    <input id="enrollmentSearch" class="form-input" type="search" placeholder="Name or university ID">
                </label>
                <label>Academic section
                    <select id="enrollmentSection" class="form-input">
                        <option value="">All sections</option>
                        @foreach($availableStudents->map(fn ($student) => $student->academicSection?->display_name ?? 'Not assigned')->unique()->sort() as $sectionName)
                            <option value="{{ $sectionName }}">{{ $sectionName }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="roster-enrollment-actions roster-enrollment-list-tools">
                <label><input type="checkbox" id="selectVisibleEnrollment"> Select visible</label>
                <span id="enrollmentMatchCount" role="status"></span>
            </div>
            <div class="roster-enrollment-options">
                @foreach($availableStudents as $student)
                    <label data-enrollment-option data-section="{{ $student->academicSection?->display_name ?? 'Not assigned' }}">
                        <input type="checkbox" name="student_ids[]" value="{{ $student->user_id }}" @checked(in_array((string) $student->user_id, array_map('strval', (array) old('student_ids', [])), true))>
                        <span class="enrollment-student-identity">
                            <strong>{{ $student->name_with_middle_initial }}</strong>
                            <small class="table-secondary">{{ $student->university_id }}</small>
                        </span>
                        <span class="enrollment-section-label">{{ $student->academicSection?->display_name ?? 'Not assigned' }}</span>
                    </label>
                @endforeach
                <p id="enrollmentNoMatches" hidden>No students match your search.</p>
            </div>
            <div class="roster-enrollment-actions enrollment-footer">
                <span id="enrollmentSelectionCount" role="status"></span>
                <div class="roster-enrollment-buttons">
                    <button type="button" id="clearEnrollmentSelection" class="btn btn-secondary">Clear selection</button>
                    <button type="submit" class="btn btn-primary">Add Selected</button>
                </div>
            </div>
        @endif
    </form>
</dialog>
@endsection

@section('extra-styles')
<style>
.roster-toolbar { display:flex; align-items:end; justify-content:space-between; gap:16px; margin-bottom:16px; }
.roster-bulk-actions { display:flex; flex-wrap:wrap; align-items:center; justify-content:flex-end; gap:8px; margin-bottom:12px; padding:10px 12px; border-radius:8px; background:var(--vx-surface-muted); }
.roster-bulk-actions span { margin-inline-end:auto; color:var(--vx-text-muted); }
.class-roster-card .roster-selection { width:44px; text-align:center; }
.roster-search .roster-search-input { position:relative; display:block; }
.roster-search .roster-search-input i { position:absolute; inset-inline-start:12px; top:50%; transform:translateY(-50%); pointer-events:none; }
#rosterStudentSearch { width:100%; margin:0; padding-inline-start:36px!important; }
.roster-search-controls { display:flex; gap:8px; }
.roster-search-controls .roster-search-input { flex:1; min-width:0; }
.roster-toolbar h2 { margin:0; font-size:1.12rem; }
.roster-toolbar p { margin:4px 0 0; }
.roster-search { display:grid; gap:6px; width:min(100%,320px); font-size:.82rem; font-weight:600; }
.class-roster-card tr[hidden] { display:none!important; }
@media (max-width:600px) {
    .roster-toolbar { align-items:stretch; flex-direction:column; }
    .roster-search { width:100%; }
}
.roster-enrollment-form { display:grid; gap:12px; }
.roster-enrollment-filters { display:grid; grid-template-columns:minmax(0, 2fr) minmax(0, 1fr); gap:12px; padding:12px; border:1px solid var(--vx-border); border-radius:10px; background:var(--vx-surface-muted); }
.roster-enrollment-filters label { display:grid; gap:5px; font-size:.82rem; font-weight:600; }
.roster-enrollment-list-tools, #enrollmentSelectionCount { font-size:.8rem; color:var(--vx-text-muted); }
.roster-enrollment-list-tools label { display:flex; align-items:center; gap:8px; }
.roster-enrollment-buttons { display:flex; flex-wrap:wrap; gap:8px; }
.roster-enrollment-options label:has(input:checked) { background:var(--vx-brand-soft); }
#enrollmentNoMatches { margin:0; padding:16px; color:var(--vx-text-muted); }
@media(max-width:520px) { .roster-enrollment-filters { grid-template-columns:minmax(0,1fr); } }
.roster-enrollment-options { max-height:40vh; overflow:auto; border:1px solid var(--vx-border); border-radius:10px; }
.roster-enrollment-options label { display:flex; align-items:center; gap:12px; padding:10px 12px; border-bottom:1px solid var(--vx-border); }
.roster-enrollment-options label[hidden] { display:none; }
.roster-enrollment-actions { display:flex; justify-content:space-between; align-items:center; gap:12px; }

.enrollment-dialog-title { display:flex; align-items:center; gap:12px; min-width:0; }
.enrollment-dialog-icon { display:grid; place-items:center; flex:0 0 36px; height:36px; border-radius:9px; color:var(--vx-brand); background:var(--vx-brand-soft); font-size:1.15rem; }
.enrollment-destination { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px 16px; padding:13px 16px; border:1px solid var(--vx-brand-border); border-inline-start:3px solid var(--vx-brand); border-radius:10px; background:var(--vx-brand-soft); }
.enrollment-destination > div { display:grid; gap:4px; min-width:0; }
.enrollment-destination strong { overflow-wrap:anywhere; }
.enrollment-destination small { color:var(--vx-text-muted); }
.roster-enrollment-options label { cursor:pointer; }
.roster-enrollment-options label:last-of-type { border-bottom:0; }
.roster-enrollment-options input { flex:none; accent-color:var(--vx-brand); }
.enrollment-student-identity { display:grid; gap:3px; flex:1; min-width:0; overflow-wrap:anywhere; }
.enrollment-student-identity strong { font-size:.92rem; }
.enrollment-section-label { flex:none; padding:4px 8px; border-radius:6px; background:var(--vx-surface-muted); color:var(--vx-text-muted); font-size:.75rem; }
.enrollment-footer { flex-wrap:wrap; padding-top:10px; border-top:1px solid var(--vx-border); }
@media(max-width:480px) {
    .roster-enrollment-options label { display:grid; grid-template-columns:auto minmax(0,1fr); gap:4px 10px; }
    .enrollment-section-label { grid-column:2; justify-self:start; }
}
 .roster-heading-actions{display:flex;flex-wrap:wrap;align-items:center;gap:12px 20px}.roster-heading-actions h2{margin:0}.roster-heading-actions [data-open-enrollment]{min-height:42px;padding:10px 18px;border-radius:9px}.roster-heading-actions button:focus-visible{outline:2px solid var(--vx-brand);outline-offset:3px}.roster-heading-actions button:disabled{opacity:.55;cursor:not-allowed}@media(max-width:520px){.roster-heading-actions{align-items:flex-start;flex-direction:column}}
</style>
@endsection

@section('extra-scripts')
<script>
(() => {
    const dialog = document.getElementById('rosterEnrollment');
    if (dialog) {
        document.querySelectorAll('[data-open-enrollment]').forEach(button => {
            button.addEventListener('click', () => dialog.showModal());
        });
        dialog.querySelector('[data-close-enrollment]').addEventListener('click', () => dialog.close());
        const search = dialog.querySelector('#enrollmentSearch');
        if (search) {
            const options = [...dialog.querySelectorAll('[data-enrollment-option]')];
            const submit = dialog.querySelector('button[type="submit"]');
            const section = dialog.querySelector('#enrollmentSection');
            const selectVisible = dialog.querySelector('#selectVisibleEnrollment');
            const clear = dialog.querySelector('#clearEnrollmentSelection');
            const sync = () => {
                const query = search.value.trim().toLocaleLowerCase();
                let selected = 0;
                let visible = 0;
                let visibleSelected = 0;
                for (const option of options) {
                    const checked = option.querySelector('input').checked;
                    option.hidden = (section.value !== '' && option.dataset.section !== section.value)
                        || !option.textContent.toLocaleLowerCase().includes(query);
                    if (checked) selected++;
                    if (!option.hidden) {
                        visible++;
                        if (checked) visibleSelected++;
                    }
                }
                selectVisible.disabled = visible === 0;
                selectVisible.checked = visible > 0 && visibleSelected === visible;
                selectVisible.indeterminate = visibleSelected > 0 && visibleSelected < visible;
                dialog.querySelector('#enrollmentNoMatches').hidden = visible > 0;
                dialog.querySelector('#enrollmentMatchCount').textContent = visible + ' of ' + options.length + ' available';
                dialog.querySelector('#enrollmentSelectionCount').textContent = selected + ' selected';
                clear.disabled = submit.disabled = selected === 0;
            };
            selectVisible.addEventListener('change', () => {
                options.filter(option => !option.hidden).forEach(option => {
                    option.querySelector('input').checked = selectVisible.checked;
                });
            });
            clear.addEventListener('click', () => {
                options.forEach(option => { option.querySelector('input').checked = false; });
                sync();
            });
            search.addEventListener('input', sync);
            dialog.addEventListener('change', sync);
            sync();
        }
        if (dialog.dataset.open === 'true') dialog.showModal();
    }
    const rows = [...document.querySelectorAll('[data-roster-student]')];
    if (!rows.length) return;

    const bulk = document.getElementById('rosterBulkRemove');
    const selectVisible = document.getElementById('selectVisibleRoster');
    const clear = document.getElementById('clearRosterSelection');
    const boxes = rows.map(row => row.querySelector('input[type="checkbox"]'));
    const visibleBoxes = () => boxes.filter(box => !box.closest('tr').hidden);
    const syncSelection = () => {
        const selected = boxes.filter(box => box.checked).length;
        const visible = visibleBoxes();
        const checked = visible.filter(box => box.checked).length;
        selectVisible.disabled = visible.length === 0;
        selectVisible.checked = checked > 0 && checked === visible.length;
        selectVisible.indeterminate = checked > 0 && checked < visible.length;
        document.getElementById('rosterSelectedCount').textContent = selected + ' selected';
        clear.disabled = bulk.querySelector('button[type="submit"]').disabled = selected === 0;
    };
    boxes.forEach(box => box.addEventListener('change', syncSelection));
    selectVisible.addEventListener('change', () => {
        visibleBoxes().forEach(box => { box.checked = selectVisible.checked; });
        syncSelection();
    });
    clear.addEventListener('click', () => {
        boxes.forEach(box => { box.checked = false; });
        syncSelection();
    });

    syncSelection();
})();
</script>
@endsection
