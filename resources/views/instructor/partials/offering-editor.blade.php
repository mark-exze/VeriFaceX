<dialog class="table-detail-dialog offering-dialog" id="offeringEditor" aria-labelledby="offeringEditorTitle">
    <header class="table-detail-dialog-header">
        <h2 class="offering-dialog-title"><i class="ri-edit-2-line" aria-hidden="true"></i><span id="offeringEditorTitle">Edit Course Offering</span></h2>
        <button type="button" class="btn btn-secondary" id="closeOfferingEditor">Close</button>
    </header>
    @if($errors->any())<div class="alert alert-error">{{ $errors->first() }}</div>@endif
<div class="table-detail-dialog-content"><form method="POST" action="{{ route(auth()->user()->teachingRoutePrefix().'courses.update',$offering) }}" class="offering-form">@csrf @method('PUT')
<div class="form-group"><label for="edit-course_id">Course</label><select id="edit-course_id" class="form-input" name="course_id" required>@foreach($courses as $course)<option value="{{ $course->course_id }}" @selected((string) old('course_id', $offering->course_id) === (string) $course->course_id)>{{ $course->course_code }} - {{ $course->course_title }}</option>@endforeach</select><x-field-error field="course_id" /></div>
<div class="form-group"><label for="edit-program">Program</label><input id="edit-program" class="form-input" name="program" value="{{ old('program', $offering->section?->program) }}" required><x-field-error field="program" /></div><div class="form-group"><label for="edit-year_level">Year Level</label><input type="number" min="1" max="10" id="edit-year_level" class="form-input" name="year_level" value="{{ old('year_level', $offering->section?->year_level) }}" required><x-field-error field="year_level" /></div><div class="form-group"><label for="edit-section">Section</label><input id="edit-section" class="form-input" name="section" value="{{ old('section', $offering->section?->section) }}" required><x-field-error field="section" /></div>
<div class="form-group"><label for="edit-semester">Semester</label><input id="edit-semester" class="form-input" name="semester" value="{{ old('semester', $offering->semester) }}" required><x-field-error field="semester" /></div><div class="form-group"><label for="edit-academic_year">Academic Year</label><input id="edit-academic_year" class="form-input" name="academic_year" value="{{ old('academic_year', $offering->academic_year) }}" required><x-field-error field="academic_year" /></div>
<div class="form-group"><label for="edit-status">Status</label><select id="edit-status" class="form-input" name="status">@foreach(\App\Enums\CourseOfferingStatus::cases() as $status)<option value="{{ $status->value }}" @selected(old('status', $offering->status->value)===$status->value)>{{ $status->label() }}</option>@endforeach</select><x-field-error field="status" /></div>
<div class="meeting-section"><div class="meeting-heading"><div><strong>Meeting Schedules</strong><p>Existing rows retain their attendance history links.</p></div><button type="button" class="btn btn-sm btn-secondary" id="addMeeting"><i class="ri-add-line"></i> Add Meeting</button></div><div id="meetingRows">@foreach(old('schedules', $offering->schedules->toArray()) as $scheduleIndex => $submittedSchedule)@php($schedule = $offering->schedules->firstWhere('schedule_id', $submittedSchedule['schedule_id'] ?? null))@include('instructor.partials.schedule-fields', compact('scheduleIndex', 'schedule'))@endforeach</div><template id="meetingTemplate">@include('instructor.partials.schedule-fields',['scheduleIndex'=>'__INDEX__','schedule'=>null])</template></div><div class="offering-dialog-footer"><button class="btn btn-primary">Save Changes</button></div></form></div>
@unless(auth()->user()->isAdministrator())
    @foreach($offering->schedules as $savedMeeting)
        <form id="deleteMeeting{{ $savedMeeting->schedule_id }}" method="POST" action="{{ route('instructor.schedules.destroy', $savedMeeting) }}" hidden>
            @csrf
            @method('DELETE')
        </form>
    @endforeach
@endunless
</dialog>
