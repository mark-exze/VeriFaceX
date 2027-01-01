<?php

namespace Tests\Feature;

use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstructorSectionCoursesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_enroll_students_without_section_assignment(): void
    {
        $this->seed();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $offering = CourseOffering::whereNotNull('section_id')->firstOrFail();
        $response = $this->actingAs($admin)->get(route('admin.teaching.enrollment', ['offering_id' => $offering->offering_id]))
            ->assertOk()->assertSee('Enroll Students')->assertSee('rosterEnrollment')
            ->assertSee('Enrolled students')->assertDontSee('adminEnrollmentOffering', false)->assertDontSee('Meeting time')
            ->assertSee(route('admin.teaching.enrollment.enroll'), false);
        if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
            file_put_contents($directory.'/admin-enrollment.html', $response->getContent());
        }
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $student->update(['academic_section_id' => null]);
        $this->postJson(route('admin.teaching.enrollment.enroll'), ['offering_id' => $offering->offering_id, 'student_ids' => [$student->user_id]])->assertRedirect();
        $this->postJson(route('admin.teaching.enrollment.enroll'), ['offering_id' => $offering->offering_id, 'student_ids' => [$student->user_id]], ['X-Refresh-Roster' => '1'])->assertOk()->assertJsonPath('added', 0);
    }

    public function test_roster_name_preserves_compound_names_and_omits_missing_middle(): void
    {
        $person = new User(['first_name' => 'John Carlo', 'last_name' => 'De la Cruz', 'middle_name' => 'tomas']);
        $this->assertSame('De la Cruz, John Carlo T.', $person->roster_name);
        $person->middle_name = null;
        $this->assertSame('De la Cruz, John Carlo', $person->roster_name);
    }

    public function test_inactive_student_batch_rejection_and_duplicate_retries_are_atomic(): void
    {
        $this->seed();
        $offering = CourseOffering::whereNotNull('section_id')->firstOrFail();
        $teacher = User::findOrFail($offering->instructor_id);
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $student->update(['academic_section_id' => $offering->section_id]);
        Enrollment::where('offering_id', $offering->offering_id)->where('student_id', $student->user_id)->delete();
        $other = $student->replicate();
        $other->email = 'batch-other@example.test';
        $other->university_id = 'BATCH-OTHER';
        $other->academic_section_id = null;
        $other->save();
        $this->actingAs($teacher)->get(route('instructor.class-roster', [$offering->offering_id, 'enroll' => 1]))->assertOk()
            ->assertSee($student->university_id)->assertSee('BATCH-OTHER');
        $other->update(['status' => 'Inactive']);
        $this->postJson(route('instructor.enrollment.enroll'), ['offering_id' => $offering->offering_id, 'student_ids' => [$student->user_id, $other->user_id]])->assertUnprocessable();
        $this->assertDatabaseMissing('enrollments', ['offering_id' => $offering->offering_id, 'student_id' => $student->user_id]);
        foreach ([1, 2] as $attempt) {
            $this->post(route('instructor.enrollment.enroll'), ['offering_id' => $offering->offering_id, 'student_ids' => [$student->user_id]])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame(1, Enrollment::where('offering_id', $offering->offering_id)->where('student_id', $student->user_id)->count());
        $this->assertNull(Enrollment::where('offering_id', $offering->offering_id)->where('student_id', $student->user_id)->firstOrFail()->schedule_id);
    }

    public function test_sections_count_distinct_active_students_and_preserve_authorized_context(): void
    {
        $this->seed();
        $teacher = User::whereHas('role', fn ($q) => $q->where('role_name', 'Instructor'))->firstOrFail();
        $offering = CourseOffering::where('instructor_id', $teacher->user_id)->whereNotNull('section_id')->firstOrFail();
        $copy = $offering->replicate();
        $copy->academic_year = '2099-2100';
        $copy->save();
        $room = Room::firstOrFail();
        foreach (['Lecture', 'Laboratory'] as $type) {
            Schedule::create(['offering_id' => $copy->offering_id, 'room_id' => $room->room_id,
                'day_of_week' => $type === 'Lecture' ? 'Monday' : 'Tuesday', 'start_time' => '08:00:00', 'end_time' => '09:00:00', 'schedule_type' => $type, 'status' => 'Active']);
        }
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        foreach ([$offering, $copy] as $item) {
            Enrollment::firstOrCreate(['offering_id' => $item->offering_id, 'student_id' => $student->user_id], ['status' => 'active', 'enrolled_at' => now()]);
        }
        $ids = CourseOffering::where('instructor_id', $teacher->user_id)->where('section_id', $offering->section_id)->pluck('offering_id');
        $expected = Enrollment::whereIn('offering_id', $ids)->where('status', 'active')->distinct()->count('student_id');
        $overview = $this->actingAs($teacher)->get(route('instructor.courses'))->assertOk()
            ->assertViewHas('sectionSummaries', fn ($groups) => $groups[$offering->section_id]['students'] === $expected
                && $groups[$offering->section_id]['courses'] === CourseOffering::whereIn('offering_id', $ids)->distinct()->count('course_id'))
            ->assertDontSee('> Enrollment', false);
        $details = $this->get(route('instructor.courses.section', $offering->section_id))->assertOk()
            ->assertSee($offering->course->course_code)->assertSee('Enroll Students')->assertSee('Back to Year & Sections')
            ->assertSee('Lecture')->assertSee('Laboratory')->assertSee($room->room_name);
        $enrollmentPage = $this->get(route('instructor.class-roster', [$offering->offering_id, 'enroll' => 1]))->assertOk()->assertSee('Class Roster')->assertSee('data-open-enrollment', false);
        if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
            file_put_contents($directory.'/instructor-section-overview.html', $overview->getContent());
            file_put_contents($directory.'/instructor-section-details.html', $details->getContent());
            file_put_contents($directory.'/instructor-enrollment.html', $enrollmentPage->getContent());
            file_put_contents($directory.'/instructor-roster.html', $this->get(route('instructor.class-roster', $offering->offering_id))->assertOk()->getContent());
        }
    }

    public function test_unassigned_empty_and_other_instructor_sections_are_safe(): void
    {
        $this->seed();
        $teacher = User::whereHas('role', fn ($q) => $q->where('role_name', 'Instructor'))->firstOrFail();
        $offering = CourseOffering::where('instructor_id', $teacher->user_id)->firstOrFail();
        $offering->update(['section_id' => null]);
        $this->actingAs($teacher)->get(route('instructor.courses.section', 'unassigned'))->assertOk()->assertSee('Unassigned section');
        $this->get(route('instructor.courses.section', 999999))->assertNotFound();
        $this->get(route('instructor.courses.section', 'invalid'))->assertNotFound();
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $this->actingAs($student)->get(route('instructor.courses.section', 'unassigned'))->assertForbidden();
        $other = $teacher->replicate();
        $other->email = 'section-other@example.test';
        $other->university_id = 'SECTION-OTHER';
        $other->save();
        CourseOffering::where('instructor_id', $teacher->user_id)->update(['instructor_id' => $other->user_id]);
        $this->actingAs($teacher)->get(route('instructor.courses'))->assertOk()->assertSee('No assigned sections yet');
        $this->get(route('instructor.courses.section', 'unassigned'))->assertNotFound();
        $this->get(route('instructor.class-roster', [$offering->offering_id, 'enroll' => 1]))->assertNotFound();
    }
}
