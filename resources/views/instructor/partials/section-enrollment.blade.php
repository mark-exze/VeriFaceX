<x-page-hero kicker="Enrollment" :title="$selectedOffering ? $selectedOffering->course->course_code.' — '.$selectedOffering->course->course_title : 'Select a course offering'" :summary="$selectedOffering ? ($selectedOffering->section?->display_name ?? 'Unassigned section').' · '.$selectedOffering->academic_year.' · '.$selectedOffering->semester : 'Select an offering to manage its section roster.'" icon="ri-user-add-line">
    @if($selectedOffering && auth()->user()->isAdministrator())<a class="btn btn-secondary" href="{{ route('admin.course-offerings', ['section' => $selectedOffering->section_id ?? 'unassigned', 'offering' => $selectedOffering->offering_id]) }}">Back to Offering</a>@endif
</x-page-hero>
@if(auth()->user()->isAdministrator())
@include('admin.partials.section-tabs')
@endif
@if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
@if(auth()->user()->isAdministrator())
<form method="GET" action="{{ route('admin.teaching.enrollment') }}" class="section-enrollment-tools"><label for="adminEnrollmentOffering">Course offering</label><select class="form-input" id="adminEnrollmentOffering" name="offering_id" onchange="this.form.submit()"><option value="">Choose offering</option>@foreach($offerings as $item)<option value="{{ $item->offering_id }}" @selected($selectedOffering?->offering_id === $item->offering_id)>{{ $item->course->course_code }} · {{ $item->section?->display_name ?? 'Unassigned' }} · {{ $item->academic_year }} · {{ $item->semester }}</option>@endforeach</select></form>
@endif
@if($selectedOffering)
<form method="POST" action="{{ route(auth()->user()->teachingRoutePrefix().'enrollment.enroll') }}" id="sectionEnrollmentForm">@csrf
<input type="hidden" name="offering_id" value="{{ $selectedOffering->offering_id }}">
<div class="section-enrollment-grid">
<section class="card"><div class="card-header"><h2>Enrolled Students <small>({{ $enrollments->count() }})</small></h2></div><div class="section-enrollment-tools"><label>Search enrolled students<input class="form-input" type="search" id="enrolledStudentSearch" placeholder="Name, university ID or section"></label><div class="table-actions"><button type="button" class="btn btn-sm btn-secondary" id="enrolledSelectAll">Select All</button><button type="button" class="btn btn-sm btn-secondary" id="enrolledClear">Clear All</button><button type="button" class="btn btn-sm btn-danger" id="removeSelected">Remove Selected</button><span id="removeSelectionCount" role="status">0 selected</span></div></div>@include('instructor.partials.enrolled-student-filters')<div class="table-container" role="region" tabindex="0" aria-label="Student enrollment table"><table aria-label="Enrolled students"><thead><tr><th scope="col">Select</th><th scope="col">Name</th><th scope="col">Status</th><th scope="col">Remove</th></tr></thead><tbody>
@forelse($enrollments as $row)<tr data-enrolled-student data-program="{{ $row->student->academicSection?->program ?? '' }}" data-year="{{ $row->student->academicSection?->year_level ?? '' }}" data-section="{{ $row->student->academicSection?->section ?? '' }}" data-search="{{ mb_strtolower($row->student->roster_name.' '.$row->student->university_id.' '.($row->student->academicSection?->display_name ?? '')) }}"><td><input type="checkbox" name="remove_ids[]" value="{{ $row->enrollment_id }}" aria-label="Select {{ $row->student->roster_name }}"></td><td><strong>{{ $row->student->roster_name }}</strong><small class="section-enrollment-meta">{{ $row->student->university_id }} · {{ $row->student->academicSection?->display_name ?? 'Not assigned' }}</small></td><td>{{ ucfirst($row->status->value) }}</td><td><button type="button" class="btn btn-sm btn-danger" data-row-remove="{{ $row->enrollment_id }}">Remove</button></td></tr>@empty<tr><td colspan="4">No enrolled students yet. Select eligible students to add.</td></tr>@endforelse
</tbody></table></div><nav class="section-enrollment-pager table-actions" data-page-group="enrolled" aria-label="Enrolled students pages"><button type="button" class="btn btn-sm btn-secondary" data-prev>Previous</button><span data-page-status role="status"></span><button type="button" class="btn btn-sm btn-secondary" data-next>Next</button></nav></section>
<section class="card"><div class="card-header"><h2>Available Students <small>({{ $availableStudents->count() }})</small></h2></div>
<div class="section-enrollment-tools"><label>Search students<input class="form-input" type="search" id="sectionStudentSearch" placeholder="Name, university ID or section"></label><div class="table-actions"><button type="button" class="btn btn-sm btn-secondary" id="sectionSelectAll">Select All</button><button type="button" class="btn btn-sm btn-secondary" id="sectionClear">Clear All</button><button type="button" class="btn btn-sm btn-primary" id="sectionEnrollSubmit">Add Selected</button><span id="sectionSelectionCount" role="status">0 selected</span></div></div>
<x-filter-panel label="Student filters">
<div class="filter-grid" data-enrollment-student-filters>
<label>Program<select class="form-input" data-student-filter="program" aria-label="Student program"><option value="">All programs</option></select></label>
<label>Year level<select class="form-input" data-student-filter="year" aria-label="Student year level"><option value="">All years</option></select></label>
<label>Section<select class="form-input" data-student-filter="section" aria-label="Student section"><option value="">All sections</option></select></label>
<button type="button" class="btn btn-secondary" data-clear-student-filters>Clear filters</button>
</div>
</x-filter-panel>
<div class="table-container" role="region" tabindex="0" aria-label="Student enrollment table"><table aria-label="Available active students"><thead><tr><th scope="col">Select</th><th scope="col">Name</th><th scope="col">Status</th><th scope="col">Add</th></tr></thead><tbody>
@forelse($availableStudents as $student)<tr data-section-student data-program="{{ $student->academicSection?->program ?? '' }}" data-year="{{ $student->academicSection?->year_level ?? '' }}" data-section="{{ $student->academicSection?->section ?? '' }}" data-search="{{ mb_strtolower($student->roster_name.' '.$student->university_id.' '.($student->academicSection?->display_name ?? '')) }}"><td><input type="checkbox" name="student_ids[]" value="{{ $student->user_id }}" aria-label="Enroll {{ $student->roster_name }}"></td><td><strong>{{ $student->roster_name }}</strong><small class="section-enrollment-meta">{{ $student->university_id }} · {{ $student->academicSection?->display_name ?? 'Not assigned' }}</small></td><td>{{ $student->status }}</td><td><button type="button" class="btn btn-sm btn-primary" data-row-add="{{ $student->user_id }}">Add</button></td></tr>@empty<tr><td colspan="4">No active students are available to add to this offering.</td></tr>@endforelse
<tr id="sectionNoMatches" hidden><td colspan="4">No students match your search.</td></tr></tbody></table></div><nav class="section-enrollment-pager table-actions" data-page-group="available" aria-label="Available students pages"><button type="button" class="btn btn-sm btn-secondary" data-prev>Previous</button><span data-page-status role="status"></span><button type="button" class="btn btn-sm btn-secondary" data-next>Next</button></nav></section>
</div>
<dialog id="sectionEnrollConfirm" aria-labelledby="sectionEnrollConfirmTitle"><h2 id="sectionEnrollConfirmTitle">Confirm enrollment changes</h2><p id="sectionEnrollConfirmSummary"></p><div class="table-actions"><button type="button" class="btn btn-secondary" id="sectionEnrollCancel" autofocus>Cancel</button><button type="button" class="btn btn-primary" id="sectionEnrollApprove">Confirm</button></div></dialog>
</form>
<script>
(() => {
const form=document.getElementById('sectionEnrollmentForm'), rows=[...form.querySelectorAll('[data-section-student]')], search=document.getElementById('sectionStudentSearch'), dialog=document.getElementById('sectionEnrollConfirm');
const boxes=()=>[...form.querySelectorAll('[name="student_ids[]"]')], removals=()=>[...form.querySelectorAll('[name="remove_ids[]"]:checked')];
let saving=false, pending=[];
function sync(){const count=boxes().filter(b=>b.checked).length;document.getElementById('sectionSelectionCount').textContent=count+' selected';document.getElementById('sectionEnrollSubmit').disabled=!count;document.getElementById('removeSelectionCount').textContent=removals().length+' selected';document.getElementById('removeSelected').disabled=!removals().length;}
function confirmChanges(kind, selected) {
    if (saving || !selected.length) return;
    pending = selected;
    if (kind === 'remove') {
        form.querySelectorAll('[name="student_ids[]"],[name="remove_ids[]"]').forEach(box => box.checked = pending.includes(box));
        form.requestSubmit();
        return;
    }
    document.getElementById('sectionEnrollConfirmSummary').textContent = 'Add ' + selected.length + ' student(s)?';
    dialog.showModal();
}
document.getElementById('enrolledClear').addEventListener('click',()=>{form.querySelectorAll('[name="remove_ids[]"]').forEach(box=>box.checked=false);sync();});
document.getElementById('enrolledSelectAll').addEventListener('click',()=>{form.querySelectorAll('[data-enrolled-student]').forEach(row=>{if(!row.hidden)row.querySelector('input').checked=true;});sync();});
document.getElementById('removeSelected').addEventListener('click',()=>confirmChanges('remove',removals()));
document.getElementById('sectionEnrollSubmit').addEventListener('click',()=>confirmChanges('add',boxes().filter(b=>b.checked)));
form.querySelectorAll('[data-row-remove]').forEach(button=>button.addEventListener('click',()=>confirmChanges('remove',[form.querySelector('[name="remove_ids[]"][value="'+button.dataset.rowRemove+'"]')])));
form.querySelectorAll('[data-row-add]').forEach(button=>button.addEventListener('click',()=>confirmChanges('add',[form.querySelector('[name="student_ids[]"][value="'+button.dataset.rowAdd+'"]')])));
form.querySelectorAll('[data-page-group]').forEach(pager=>{
 const enrolled=pager.dataset.pageGroup==='enrolled', items=[...form.querySelectorAll(enrolled?'[data-enrolled-student]':'[data-section-student]')], input=document.getElementById(enrolled?'enrolledStudentSearch':'sectionStudentSearch');
 let page=1; const size=10;
 function render(){const term=input.value.trim().toLowerCase(), matches=items.filter(row=>row.dataset.search.includes(term)&&(row.dataset.filterExcluded!=='true')), pages=Math.max(1,Math.ceil(matches.length/size));page=Math.min(page,pages);items.forEach(row=>row.hidden=true);matches.slice((page-1)*size,page*size).forEach(row=>row.hidden=false);pager.querySelector('[data-prev]').disabled=page===1;pager.querySelector('[data-next]').disabled=page===pages;pager.querySelector('[data-page-status]').textContent=matches.length?'Page '+page+' of '+pages+' · '+matches.length+' students':'0 students';if(!enrolled)document.getElementById('sectionNoMatches').hidden=!items.length||matches.length>0;}
 form.addEventListener('enrollment:filters-changed',()=>{page=1;render();});
 input.addEventListener('input',()=>{page=1;render();});pager.querySelector('[data-prev]').addEventListener('click',()=>{page--;render();});pager.querySelector('[data-next]').addEventListener('click',()=>{page++;render();});render();
});
document.getElementById('sectionSelectAll').addEventListener('click',()=>{rows.filter(row=>!row.hidden).forEach(row=>row.querySelector('input').checked=true);sync();});
document.getElementById('sectionClear').addEventListener('click',()=>{boxes().forEach(b=>b.checked=false);sync();});form.addEventListener('change',sync);
form.addEventListener('submit',event=>event.preventDefault());
document.getElementById('sectionEnrollCancel').addEventListener('click',()=>dialog.close());document.getElementById('sectionEnrollApprove').addEventListener('click',()=>{if(saving)return;saving=true;form.querySelectorAll('[name="student_ids[]"],[name="remove_ids[]"]').forEach(box=>box.checked=pending.includes(box));dialog.close();saving=false;form.requestSubmit();});sync();
})();
</script>
@endif
<style>.section-enrollment-tools label{display:grid;gap:6px;font-size:.82rem;font-weight:600}.section-enrollment-tools input[type="search"]{min-height:44px}.section-enrollment-grid .vx-filter-shell{padding:0 16px 12px}.section-enrollment-pager{display:flex;justify-content:flex-end;align-items:center;gap:10px;padding:12px 16px;border-top:1px solid var(--vx-border);font-size:.75rem;color:var(--vx-text-muted)}.section-enrollment-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}.section-enrollment-grid .card{min-width:0}.section-enrollment-grid h2{font-size:1rem;margin:0}.section-enrollment-grid h2 small,.section-enrollment-meta{color:var(--vx-text-muted);font-size:.75rem}.section-enrollment-meta{display:block;margin-top:4px}.section-enrollment-tools>.table-actions{justify-content:flex-end;flex-wrap:wrap}.section-enrollment-tools{padding:16px;display:grid;gap:12px}.section-remove{white-space:nowrap;display:flex;align-items:center;gap:6px}.section-enrollment-grid tbody tr:hover{background:var(--vx-surface-muted)}.section-enrollment-grid .card-header{padding:16px;border-bottom:1px solid var(--vx-border)}.section-enrollment-grid .card{border-radius:14px}.section-enrollment-grid td{padding:12px!important}.section-enrollment-grid table{min-width:360px}.section-enrollment-grid .table-container{overflow:auto}#sectionEnrollConfirm{margin:auto;width:min(420px,calc(100% - 24px));padding:24px;border:1px solid var(--vx-border);border-radius:16px;background:var(--vx-surface);color:var(--vx-text)}#sectionEnrollConfirm::backdrop{background:#10251daa}#sectionEnrollConfirm h2{font-size:1.15rem}#sectionEnrollConfirm p{margin:16px 0}@media(max-width:900px){.section-enrollment-grid{grid-template-columns:1fr}}</style>
