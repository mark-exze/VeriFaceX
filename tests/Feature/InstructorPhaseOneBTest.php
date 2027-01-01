<?php

namespace Tests\Feature;

use App\Models\AcademicSection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstructorPhaseOneBTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private User $administrator;

    private CourseOffering $offering;

    private Schedule $schedule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->instructor = $this->userWithRole('Instructor');
        $this->student = $this->userWithRole('Student');
        $this->administrator = $this->userWithRole('Administrator');
        $this->offering = CourseOffering::with('schedules')->where('instructor_id', $this->instructor->user_id)->firstOrFail();
        $this->schedule = $this->offering->schedules->firstOrFail();
        $this->student->update(['academic_section_id' => $this->offering->section_id]);
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }

    private function sessionPayload(array $overrides = []): array
    {
        return array_merge([
            'course_offering_id' => $this->offering->offering_id,
            'schedule_id' => $this->schedule->schedule_id,
            'room_id' => $this->schedule->room_id,
            'session_date' => now()->addDay()->toDateString(),
            'opens_at' => now()->addDay()->setTime(8, 0)->format('Y-m-d H:i:s'),
            'status' => 'scheduled',
        ], $overrides);
    }

    public function test_instructor_routes_enforce_authentication_and_role(): void
    {
        $this->get(route('instructor.attendance-sessions.index'))->assertRedirect(route('login'));
        $this->actingAs($this->student)->get(route('instructor.attendance-sessions.index'))->assertForbidden();
        $this->actingAs($this->administrator)->get(route('instructor.attendance-sessions.index'))->assertForbidden();
        $this->actingAs($this->instructor)->get(route('instructor.attendance-sessions.index'))->assertOk();
    }

    public function test_instructor_only_sees_owned_offerings_and_rosters_render(): void
    {
        $other = $this->createInstructor('OTHER-I');
        $otherOffering = $this->createOffering($other, 'IT 500');

        $this->actingAs($this->instructor)->get(route('instructor.courses'))
            ->assertOk()
            ->assertSee($this->offering->course->course_code)
            ->assertViewHas('offerings', fn ($offerings) => $offerings->doesntContain('offering_id', $otherOffering->offering_id));
        $this->get(route('instructor.class-roster', $this->offering->offering_id))->assertOk()->assertSee($this->student->university_id);
        $this->get(route('instructor.class-roster', $otherOffering->offering_id))->assertNotFound();
    }

    public function test_instructors_can_deactivate_and_archive_only_their_own_offerings(): void
    {
        $this->actingAs($this->instructor);
        $owned = $this->offering->replicate();
        $owned->status = 'active';
        $owned->academic_year = '2090-2091';
        $owned->save();
        $other = $owned->replicate();
        $other->instructor_id = $this->administrator->getKey();
        $other->save();

        $this->put(route('instructor.courses.deactivate', $other))->assertNotFound();
        $this->delete(route('instructor.courses.destroy', $other))->assertNotFound();
        $url = route('instructor.courses.deactivate', $owned);
        $preview = $this->postJson(route('safeguards.preview'), ['method' => 'PUT', 'url' => $url, 'data' => []])
            ->assertOk()->assertJsonPath('plan.password_required', false)->json();
        $this->put($url, ['deletion_token' => $preview['token']])->assertSessionHas('success');
        $this->assertSame('inactive', $owned->refresh()->status->value);
        $this->put(route('instructor.courses.reactivate', $other))->assertNotFound();
        $this->put(route('instructor.courses.reactivate', $owned))->assertSessionHas('success');
        $this->assertSame('active', $owned->refresh()->status->value);

        $enrollment = $owned->enrollments()->create(['student_id' => $this->student->getKey(), 'status' => 'active']);
        $url = route('instructor.courses.destroy', $owned);
        $this->deleteJson($url)->assertUnprocessable();
        $preview = $this->postJson(route('safeguards.preview'), ['method' => 'DELETE', 'url' => $url, 'data' => []])
            ->assertOk()->assertJsonPath('plan.related.enrollments', 1)->json();
        $this->deleteJson($url, ['deletion_token' => $preview['token']])->assertOk();
        $this->assertModelExists($owned);
        $this->assertModelExists($enrollment);
        $this->assertDatabaseHas('record_archives', ['entity_type' => 'course_offerings', 'record_id' => $owned->getKey()]);
        $this->assertDatabaseHas('record_archives', ['entity_type' => 'enrollments', 'record_id' => $enrollment->getKey()]);
    }

    public function test_course_creation_modal_is_closed_by_default_and_reopens_for_validation_errors(): void
    {
        $this->actingAs($this->instructor)
            ->get(route('instructor.courses'))
            ->assertOk()
            ->assertSee('id="createOfferingToggle"', false)
            ->assertSee('aria-haspopup="dialog"', false)
            ->assertSee('data-initially-open="false"', false);

        $this->from(route('instructor.courses'))
            ->post(route('instructor.courses.store'), [])
            ->assertRedirect(route('instructor.courses'))
            ->assertSessionHasErrors();

        $this->get(route('instructor.courses'))
            ->assertOk()
            ->assertSee('aria-labelledby="createOfferingTitle"', false)
            ->assertSee('data-initially-open="true"', false)
            ->assertSee('role="alert"', false);
    }

    public function test_course_creation_uses_dropdowns_and_course_curriculum_metadata(): void
    {
        $course = Course::active()->firstOrFail();
        $course->update([
            'year_level' => 3,
            'term' => 'Second Semester',
        ]);

        $this->actingAs($this->instructor)
            ->get(route('instructor.courses'))
            ->assertOk()
            ->assertSee('id="offeringCourse" name="course_id"', false)
            ->assertSee('id="offeringProgram" name="program"', false)
            ->assertSee('id="offeringYearLevel" name="year_level"', false)
            ->assertSee('id="offeringSection" name="section"', false)
            ->assertSee('id="offeringSemester" name="semester"', false)
            ->assertSee('id="offeringAcademicYear" name="academic_year"', false)
            ->assertSee('data-year-level="3"', false)
            ->assertSee('data-term="Second Semester"', false)
            ->assertSee('syncCoursePlacement()', false);
    }

    public function test_instructor_cannot_create_session_for_another_offering(): void
    {
        $otherInstructor = $this->createInstructor('OTHER-II');
        $otherOffering = $this->createOffering($otherInstructor, 'IT 501');
        $this->actingAs($this->instructor)
            ->post(route('instructor.attendance-sessions.store'), $this->sessionPayload(['course_offering_id' => $otherOffering->offering_id, 'schedule_id' => null]))
            ->assertForbidden();

        $otherSession = AttendanceSession::create([
            'course_offering_id' => $otherOffering->offering_id,
            'schedule_id' => null,
            'room_id' => $this->schedule->room_id,
            'opened_by' => $otherInstructor->user_id,
            'session_date' => now()->toDateString(),
            'opens_at' => now(),
            'status' => 'scheduled',
        ]);
        $this->get(route('instructor.attendance-sessions.show', $otherSession))->assertForbidden();
        $this->post(route('instructor.attendance-sessions.open', $otherSession))->assertForbidden();
    }

    public function test_schedule_and_room_must_match_offering(): void
    {
        $otherOffering = $this->createOffering($this->instructor, 'IT 502');
        $otherRoom = Room::create(['room_name' => 'ABCB 19', 'building_name' => 'ABCB', 'status' => 'Active']);
        $otherSchedule = Schedule::create(['offering_id' => $otherOffering->offering_id, 'room_id' => $otherRoom->room_id, 'day_of_week' => 'Tuesday', 'start_time' => '10:00', 'end_time' => '11:00']);

        $this->actingAs($this->instructor)->from(route('instructor.attendance-sessions.index'))
            ->post(route('instructor.attendance-sessions.store'), $this->sessionPayload(['schedule_id' => $otherSchedule->schedule_id]))
            ->assertSessionHasErrors('schedule_id');
        $this->post(route('instructor.attendance-sessions.store'), $this->sessionPayload(['room_id' => $otherRoom->room_id]))
            ->assertSessionHasErrors('room_id');
    }

    public function test_session_creation_forces_authenticated_instructor_and_pages_render(): void
    {
        $this->actingAs($this->instructor)->post(route('instructor.attendance-sessions.store'), $this->sessionPayload(['opened_by' => $this->administrator->user_id]))->assertRedirect();
        $session = AttendanceSession::latest('session_id')->firstOrFail();
        $this->assertSame($this->instructor->user_id, $session->opened_by);
        $this->get(route('instructor.attendance-sessions.show', $session))->assertOk()->assertSee($this->offering->course->course_code);
        $this->get(route('instructor.dashboard'))
            ->assertOk()
            ->assertSee('Attendance Trend')
            ->assertSee('Status Distribution')
            ->assertSee('Attendance by Course');
    }

    public function test_scheduled_session_can_open_then_close_but_not_reopen(): void
    {
        $session = $this->createSession();
        $this->actingAs($this->instructor)->post(route('instructor.attendance-sessions.open', $session))->assertRedirect();
        $this->assertSame('open', $session->fresh()->status);
        $this->post(route('instructor.attendance-sessions.close', $session))->assertRedirect();
        $this->assertSame('closed', $session->fresh()->status);
        $this->assertNotNull($session->fresh()->closes_at);
        $this->from(route('instructor.attendance-sessions.show', $session))->post(route('instructor.attendance-sessions.open', $session))->assertSessionHasErrors('status');
    }

    public function test_scheduled_session_can_cancel_but_cannot_open(): void
    {
        $session = $this->createSession();
        $this->actingAs($this->instructor)->confirmedMutation('POST', route('instructor.attendance-sessions.cancel', $session))->assertRedirect();
        $this->assertSame('cancelled', $session->fresh()->status);
        $this->from(route('instructor.attendance-sessions.show', $session))->post(route('instructor.attendance-sessions.open', $session))->assertSessionHasErrors('status');
    }

    public function test_overlapping_open_sessions_for_offering_are_prevented(): void
    {
        $this->actingAs($this->instructor)->post(route('instructor.attendance-sessions.store'), $this->sessionPayload(['status' => 'open']))->assertRedirect();
        $this->from(route('instructor.attendance-sessions.index'))->post(route('instructor.attendance-sessions.store'), $this->sessionPayload(['schedule_id' => null, 'opens_at' => now()->format('Y-m-d H:i:s'), 'status' => 'open']))->assertSessionHasErrors('status');
        $this->assertSame(1, AttendanceSession::where('course_offering_id', $this->offering->offering_id)->where('status', 'open')->count());
    }

    public function test_only_active_students_can_be_enrolled_and_duplicates_remain_prevented(): void
    {
        Enrollment::where('offering_id', $this->offering->offering_id)->where('student_id', $this->student->user_id)->delete();
        $this->actingAs($this->instructor);
        $payload = ['offering_id' => $this->offering->offering_id, 'student_ids' => [$this->student->user_id]];

        $this->post(route('instructor.enrollment.enroll'), $payload)->assertRedirect();
        $this->post(route('instructor.enrollment.enroll'), $payload)->assertRedirect();

        $this->assertSame(1, Enrollment::where('offering_id', $this->offering->offering_id)->where('student_id', $this->student->user_id)->count());
    }

    public function test_multi_meeting_enrollment_is_offering_wide_and_preserves_existing_assignment(): void
    {
        Enrollment::where('offering_id', $this->offering->offering_id)->where('student_id', $this->student->user_id)->delete();
        $this->actingAs($this->instructor)->post(route('instructor.enrollment.enroll'), ['offering_id' => $this->offering->offering_id, 'student_ids' => [$this->student->user_id]])->assertRedirect()->assertSessionHasNoErrors();
        $row = Enrollment::where('offering_id', $this->offering->offering_id)->where('student_id', $this->student->user_id)->firstOrFail();
        $this->assertNull($row->schedule_id);
        $row->update(['schedule_id' => $this->schedule->schedule_id]);
        $this->post(route('instructor.enrollment.enroll'), ['offering_id' => $this->offering->offering_id, 'student_ids' => [$this->student->user_id]])->assertRedirect();
        $this->assertSame($this->schedule->schedule_id, $row->fresh()->schedule_id);
        $this->get(route('instructor.class-roster', [$this->offering->offering_id, 'enroll' => 1]))->assertOk()->assertDontSee('Meeting time')->assertSee('Enrolled students');
    }

    public function test_administrator_instructor_and_inactive_student_cannot_be_enrolled(): void
    {
        $inactiveStudent = User::create([
            'university_id' => 'INACTIVE-STUDENT',
            'email' => 'inactive.student@gmail.com',
            'password' => 'secret123',
            'first_name' => 'Inactive',
            'last_name' => 'Student',
            'role_id' => $this->student->role_id,
            'status' => 'Inactive',
        ]);
        $this->actingAs($this->instructor);

        foreach ([$this->administrator, $this->instructor, $inactiveStudent] as $ineligibleUser) {
            $this->from(route('instructor.enrollment', ['offering_id' => $this->offering->offering_id]))
                ->post(route('instructor.enrollment.enroll'), ['offering_id' => $this->offering->offering_id, 'student_ids' => [$ineligibleUser->user_id]])
                ->assertSessionHasErrors('student_ids');
            $this->assertDatabaseMissing('enrollments', ['offering_id' => $this->offering->offering_id, 'student_id' => $ineligibleUser->user_id]);
        }
    }

    public function test_instructor_cannot_add_or_remove_enrollment_for_another_offering(): void
    {
        $otherInstructor = $this->createInstructor('OTHER-ENROLLMENT');
        $otherOffering = $this->createOffering($otherInstructor, 'IT 503');
        $otherEnrollment = Enrollment::create(['offering_id' => $otherOffering->offering_id, 'student_id' => $this->student->user_id, 'enrolled_at' => now(), 'status' => 'active']);
        $this->actingAs($this->instructor);

        $this->post(route('instructor.enrollment.enroll'), ['offering_id' => $otherOffering->offering_id, 'student_ids' => [$this->student->user_id]])->assertNotFound();
        $this->delete(route('instructor.enrollment.remove', $otherEnrollment->enrollment_id))->assertForbidden();
        $this->post(route('instructor.enrollment.enroll'), ['offering_id' => $this->offering->offering_id, 'remove_ids' => [$otherEnrollment->enrollment_id]])->assertForbidden();
        $this->assertDatabaseHas('enrollments', ['enrollment_id' => $otherEnrollment->enrollment_id]);
    }

    public function test_attendance_page_uses_automatic_scheduled_occurrences_without_manual_session_form(): void
    {
        $this->actingAs($this->instructor)
            ->get(route('instructor.attendance-sessions.index'))
            ->assertOk()
            ->assertSee('Review every enrolled student for the selected scheduled class')
            ->assertDontSee('Create Attendance Session')
            ->assertDontSee('Open Session')
            ->assertDontSee('Close Session')
            ->assertDontSee('Cancel Session');
    }

    public function test_attendance_roster_shows_enrolled_students_and_supports_schedule_status_and_search_filters(): void
    {
        $date = CarbonImmutable::now(config('attendance.schedule_timezone'))->next($this->schedule->day_of_week);
        $this->actingAs($this->instructor)->get(route('instructor.attendance-sessions.index', ['date' => $date->toDateString()]))->assertOk();
        $session = AttendanceSession::where('schedule_id', $this->schedule->schedule_id)
            ->whereDate('session_date', $date->toDateString())->firstOrFail();
        $presentStudent = User::create([
            'university_id' => 'ATT-PRESENT-001',
            'email' => 'attendance.present@gmail.com',
            'password' => 'secret123',
            'first_name' => 'Present',
            'last_name' => 'Student',
            'role_id' => $this->student->role_id,
            'status' => 'Active',
        ]);
        $lateStudent = User::create([
            'university_id' => 'ATT-LATE-001',
            'email' => 'attendance.late@gmail.com',
            'password' => 'secret123',
            'first_name' => 'Late',
            'last_name' => 'Student',
            'role_id' => $this->student->role_id,
            'status' => 'Active',
        ]);
        foreach ([$presentStudent, $lateStudent] as $student) {
            Enrollment::create(['offering_id' => $this->offering->offering_id, 'student_id' => $student->user_id, 'enrolled_at' => now(), 'status' => 'active']);
        }
        AttendanceRecord::create([
            'session_id' => $session->session_id,
            'user_id' => $presentStudent->user_id,
            'status_id' => AttendanceStatus::where('status_name', 'Present')->value('status_id'),
            'check_in_at' => $session->opens_at,
            'attendance_method' => 'manual',
        ]);
        AttendanceRecord::create([
            'session_id' => $session->session_id,
            'user_id' => $lateStudent->user_id,
            'status_id' => AttendanceStatus::where('status_name', 'Late')->value('status_id'),
            'check_in_at' => $session->opens_at->addMinutes(20),
            'attendance_method' => 'manual',
        ]);

        $parameters = ['date' => $date->toDateString(), 'schedule_id' => $this->schedule->schedule_id];
        $this->get(route('instructor.attendance-sessions.index', $parameters))
            ->assertOk()
            ->assertSee('Enrolled Students')
            ->assertSee('ATT-PRESENT-001')
            ->assertSee('ATT-LATE-001')
            ->assertSee($this->student->university_id)
            ->assertSee('attendance-status-present', false)
            ->assertSee('attendance-status-late', false)
            ->assertSee('attendance-status-absent', false)
            ->assertDontSee('<th>Action</th>', false)
            ->assertDontSee('View Attendance');
        $this->get(route('instructor.attendance-sessions.index', $parameters + ['status' => 'present']))
            ->assertOk()->assertSee('ATT-PRESENT-001')->assertDontSee('ATT-LATE-001')->assertDontSee($this->student->university_id);
        $this->get(route('instructor.attendance-sessions.index', $parameters + ['search' => 'ATT-LATE']))
            ->assertOk()->assertSee('ATT-LATE-001')->assertDontSee('ATT-PRESENT-001');
    }

    public function test_instructor_profile_and_enrollment_use_clear_role_and_student_picker_labels(): void
    {
        Enrollment::where('offering_id', $this->offering->offering_id)
            ->where('student_id', $this->student->user_id)
            ->delete();

        $this->actingAs($this->instructor)->get(route('instructor.profile'))
            ->assertOk()
            ->assertSee('<label>Role</label>', false)
            ->assertSee('value="Instructor"', false)
            ->assertDontSee('<label>Department</label>', false);

        $this->get(route('instructor.class-roster', [$this->offering->offering_id, 'enroll' => 1]))
            ->assertOk()
            ->assertSee('Enrolled students')
            ->assertSee('Find available students')
            ->assertSee('Add Selected')
            ->assertSee('name="student_ids[]"', false)
            ->assertSee($this->student->university_id)
            ->assertDontSee('name="student_ids[]" multiple', false);
    }

    public function test_enrollment_and_class_roster_display_student_academic_sections(): void
    {
        $academicSection = AcademicSection::create([
            'program' => 'BSAIS-REGRESSION',
            'year_level' => 2,
            'section' => 'Q-REGRESSION',
        ]);
        $this->student->update(['academic_section_id' => $academicSection->section_id]);
        $unassignedStudent = User::create([
            'university_id' => 'UNASSIGNED-REGRESSION',
            'email' => 'unassigned.regression@gmail.com',
            'password' => 'secret123',
            'first_name' => 'Unassigned',
            'last_name' => 'Student',
            'role_id' => $this->student->role_id,
            'academic_section_id' => null,
            'status' => 'Active',
        ]);
        Enrollment::create([
            'offering_id' => $this->offering->offering_id,
            'student_id' => $unassignedStudent->user_id,
            'enrolled_at' => now(),
            'status' => 'active',
        ]);

        $this->actingAs($this->instructor)->get(route('instructor.class-roster', $this->offering))
            ->assertOk()
            ->assertSeeInOrder(['Student Name', 'University ID', 'Academic Section', 'Enrollment Status'])
            ->assertSeeInOrder([$this->student->university_id, 'BSAIS-REGRESSION-2Q-REGRESSION'])
            ->assertSeeInOrder(['UNASSIGNED-REGRESSION', 'Not assigned']);
    }

    private function createSession(): AttendanceSession
    {
        return AttendanceSession::create([...$this->sessionPayload(), 'opened_by' => $this->instructor->user_id]);
    }

    private function createInstructor(string $id): User
    {
        return User::create(['university_id' => $id, 'email' => strtolower($id).'@gmail.com', 'password' => 'secret123', 'first_name' => 'Other', 'last_name' => 'Instructor', 'role_id' => $this->instructor->role_id, 'status' => 'Active']);
    }

    private function createOffering(User $instructor, string $code): CourseOffering
    {
        $course = Course::create(['course_code' => $code, 'course_title' => 'Other Course']);

        return CourseOffering::create(['course_id' => $course->course_id, 'instructor_id' => $instructor->user_id, 'section_id' => null, 'semester' => 'First Semester', 'academic_year' => '2026-2027', 'status' => 'active']);
    }
}
