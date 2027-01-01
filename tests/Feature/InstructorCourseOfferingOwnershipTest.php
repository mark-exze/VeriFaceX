<?php

namespace Tests\Feature;

use App\Models\AcademicSection;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstructorCourseOfferingOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_instructor_creates_an_owned_offering_and_schedule_from_master_data(): void
    {
        $this->seed();
        $instructor = $this->roleUser('Instructor');
        $course = Course::create(['course_code' => 'IT OWN', 'course_title' => 'Ownership']);
        $section = AcademicSection::firstOrFail();
        $room = Room::where('status', 'Active')->firstOrFail();

        $this->actingAs($instructor)->post(route('instructor.courses.store'), $this->payload($course, $section, $room))->assertRedirect();

        $offering = CourseOffering::where('course_id', $course->course_id)->firstOrFail();
        $this->assertSame($instructor->user_id, $offering->instructor_id);
        $this->assertDatabaseHas('schedules', ['offering_id' => $offering->offering_id, 'room_id' => $room->room_id, 'day_of_week' => 'Sunday']);
        $this->get(route('instructor.courses'))->assertOk()->assertSee('Create Course Offering')->assertSee('IT OWN');
        $this->get(route('instructor.courses.edit', $offering))->assertOk()
            ->assertSee('Edit Course Offering')
            ->assertSee('meetingTemplate', false)
            ->assertSee('meetingRowsContainer', false);
        $updated = $this->payload($course, $section, $room);
        $updated['start_time'] = '19:00';
        $updated['end_time'] = '20:00';
        $this->put(route('instructor.courses.update', $offering), $updated)->assertRedirect();
        $this->assertDatabaseHas('schedules', ['offering_id' => $offering->offering_id, 'start_time' => '19:00']);
    }

    public function test_instructor_can_assign_multiple_weekly_meetings_to_one_section_offering(): void
    {
        $this->seed();
        $instructor = $this->roleUser('Instructor');
        $course = Course::create(['course_code' => 'IT 427', 'course_title' => 'Integrative Programming Technologies II']);
        $section = AcademicSection::firstOrFail();
        $room = Room::where('status', 'Active')->firstOrFail();

        $payload = $this->payload($course, $section, $room);
        unset($payload['room_id'], $payload['day_of_week'], $payload['start_time'], $payload['end_time']);
        $payload['schedules'] = [
            ['room_id' => $room->room_id, 'day_of_week' => 'Monday', 'start_time' => '13:00', 'end_time' => '16:00'],
            ['room_id' => $room->room_id, 'day_of_week' => 'Thursday', 'start_time' => '09:00', 'end_time' => '12:00'],
        ];

        $this->actingAs($instructor)->post(route('instructor.courses.store'), $payload)->assertRedirect();
        $offering = CourseOffering::where('course_id', $course->course_id)->firstOrFail();
        $this->assertCount(2, $offering->schedules);
        $this->assertDatabaseHas('schedules', ['offering_id' => $offering->offering_id, 'day_of_week' => 'Monday', 'start_time' => '13:00']);
        $this->assertDatabaseHas('schedules', ['offering_id' => $offering->offering_id, 'day_of_week' => 'Thursday', 'start_time' => '09:00']);
    }

    public function test_instructor_identity_cannot_be_spoofed_and_other_roles_are_denied(): void
    {
        $this->seed();
        $instructor = $this->roleUser('Instructor');
        $other = User::whereHas('role', fn ($query) => $query->where('role_name', 'Instructor'))->whereKeyNot($instructor->user_id)->first() ?? $this->makeInstructor($instructor);
        $payload = $this->payload(Course::firstOrFail(), AcademicSection::firstOrFail(), Room::where('status', 'Active')->firstOrFail());
        $payload['instructor_id'] = $other->user_id;

        $this->actingAs($instructor)->from(route('instructor.courses'))->post(route('instructor.courses.store'), $payload)->assertSessionHasErrors('instructor_id');
        $this->actingAs($this->roleUser('Student'))->post(route('instructor.courses.store'), $payload)->assertForbidden();
    }

    public function test_duplicate_and_schedule_conflicts_are_rejected(): void
    {
        $this->seed();
        $instructor = $this->roleUser('Instructor');
        $course = Course::create(['course_code' => 'IT CON', 'course_title' => 'Conflicts']);
        $section = AcademicSection::firstOrFail();
        $room = Room::where('status', 'Active')->firstOrFail();
        $payload = $this->payload($course, $section, $room);

        $this->actingAs($instructor)->post(route('instructor.courses.store'), $payload)->assertRedirect();
        $this->from(route('instructor.courses'))->post(route('instructor.courses.store'), $payload)->assertSessionHasErrors('course_id');

        $payload['course_id'] = Course::whereKeyNot($course->course_id)->firstOrFail()->course_id;
        $payload['start_time'] = '18:30';
        $payload['end_time'] = '19:30';
        $this->from(route('instructor.courses'))->post(route('instructor.courses.store'), $payload)->assertSessionHasErrors('schedules.0.room_id');
    }

    public function test_instructor_cannot_update_another_instructors_offering(): void
    {
        $this->seed();
        $owner = $this->roleUser('Instructor');
        $other = $this->makeInstructor($owner);
        $offering = CourseOffering::where('instructor_id', $owner->user_id)->firstOrFail();
        $payload = $this->payload($offering->course, AcademicSection::firstOrFail(), Room::where('status', 'Active')->firstOrFail());

        $this->actingAs($other)->put(route('instructor.courses.update', $offering), $payload)->assertNotFound();
    }

    public function test_instructor_can_deactivate_and_reactivate_only_owned_schedules(): void
    {
        $this->seed();
        $owner = $this->roleUser('Instructor');
        $other = $this->makeInstructor($owner);
        $schedule = Schedule::whereHas('offering', fn ($query) => $query->where('instructor_id', $owner->user_id))->firstOrFail();

        $this->actingAs($owner)->confirmedMutation('PUT', route('instructor.schedules.deactivate', $schedule))->assertSessionHas('success');
        $this->assertSame(Schedule::STATUS_INACTIVE, $schedule->fresh()->status);
        $this->get(route('instructor.courses.edit', $schedule->offering_id))->assertOk()->assertSee('Reactivate');

        $this->actingAs($other)->put(route('instructor.schedules.reactivate', $schedule))->assertNotFound();
        $this->actingAs($owner)->confirmedMutation('PUT', route('instructor.schedules.reactivate', $schedule))->assertSessionHas('success');
        $this->assertSame(Schedule::STATUS_ACTIVE, $schedule->fresh()->status);

        AttendanceSession::create([
            'course_offering_id' => $schedule->offering_id,
            'schedule_id' => $schedule->schedule_id,
            'room_id' => $schedule->room_id,
            'opened_by' => $owner->user_id,
            'session_date' => today(),
            'opens_at' => now(),
            'status' => 'open',
        ]);
        $this->actingAs($owner)->put(route('instructor.schedules.deactivate', $schedule))->assertSessionHasErrors('action');
        $this->assertSame(Schedule::STATUS_ACTIVE, $schedule->fresh()->status);
    }

    public function test_admin_manages_instructor_workflows_without_taking_ownership(): void
    {
        $this->seed();
        $admin = $this->roleUser('Administrator');
        $instructor = $this->roleUser('Instructor');
        $student = $this->roleUser('Student');
        $course = Course::create(['course_code' => 'ADMIN101', 'course_title' => 'Admin managed class']);
        $payload = $this->payload($course, AcademicSection::firstOrFail(), Room::where('status', 'Active')->firstOrFail());
        $this->actingAs($admin);
        $this->post(route('admin.teaching.courses.store'), $payload)->assertSessionHasErrors('instructor_id');
        $this->post(route('admin.teaching.courses.store'), $payload + ['instructor_id' => $student->user_id])->assertSessionHasErrors('instructor_id');
        $this->post(route('admin.teaching.courses.store'), $payload + ['instructor_id' => $instructor->user_id])->assertSessionHasNoErrors();
        $offering = CourseOffering::where('course_id', $course->course_id)->firstOrFail();
        $this->assertSame($instructor->user_id, $offering->instructor_id);
        $schedule = $offering->schedules->first();
        foreach (['courses', 'courses.edit', 'enrollment', 'attendance-sessions.index', 'reports', 'facial-verification'] as $name) {
            $parameters = in_array($name, ['courses.edit', 'class-roster']) ? $offering : ($name === 'enrollment' ? ['offering_id' => $offering->offering_id] : []);
            $response = $this->get(route('admin.teaching.'.$name, $parameters))->assertOk();
            if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
                file_put_contents($directory.'/admin-teaching-'.str_replace('.', '-', $name).'.html', $response->getContent());
                if ($name === 'courses') {
                    file_put_contents($directory.'/admin-teaching-courses-empty.html', view('instructor.courses', array_replace($response->original->getData(), ['offerings' => collect()]))->render());
                }
            }
        }
        $this->get(route('admin.teaching.class-roster', $offering))->assertRedirect(route('admin.course-offerings', ['section' => $offering->section_id ?? 'unassigned', 'offering' => $offering->offering_id]));
        $this->get(route('admin.teaching.reports.csv'))->assertOk();
        $this->put(route('admin.teaching.courses.update', $offering), $payload + ['schedules' => [['schedule_id' => $schedule->schedule_id, 'room_id' => $schedule->room_id, 'day_of_week' => 'Sunday', 'start_time' => '18:00', 'end_time' => '19:00']]])->assertSessionHasNoErrors();
        $this->assertSame($instructor->user_id, $offering->fresh()->instructor_id);
        $this->confirmedMutation('PUT', route('admin.teaching.schedules.deactivate', $schedule))->assertSessionHas('success');
        $this->confirmedMutation('PUT', route('admin.teaching.schedules.reactivate', $schedule))->assertSessionHas('success');
        $this->post(route('admin.teaching.enrollment.enroll'), ['offering_id' => $offering->offering_id, 'student_ids' => [$student->user_id], 'schedule_ids' => [$student->user_id => $schedule->schedule_id]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('enrollments', ['offering_id' => $offering->offering_id, 'student_id' => $student->user_id]);
        $this->post(route('admin.teaching.attendance-sessions.store'), ['course_offering_id' => $offering->offering_id, 'schedule_id' => $schedule->schedule_id, 'room_id' => $schedule->room_id, 'session_date' => '2027-06-06', 'opens_at' => '2027-06-06 18:00:00', 'status' => 'scheduled'])->assertSessionHasNoErrors();
        $session = AttendanceSession::where('course_offering_id', $offering->offering_id)->whereDate('session_date', '2027-06-06')->firstOrFail();
        $this->assertSame($admin->user_id, $session->opened_by);
        $this->post(route('admin.teaching.attendance-sessions.open', $session))->assertSessionHasNoErrors();
        $this->get(route('admin.teaching.attendance-sessions.show', $session))->assertOk();
        $this->get(route('admin.teaching.attendance-sessions.monitor', $session))->assertOk();
        $this->get(route('admin.teaching.attendance-sessions.occupancy', $session))->assertOk();
        $this->get(route('api.occupancy.sessions.show', $session))->assertOk();
        $this->get(route('admin.teaching.monitoring-station.show', $schedule->room_id))->assertOk();
        $this->post(route('admin.teaching.attendance-sessions.close', $session))->assertSessionHasNoErrors();
        $enrollment = $offering->enrollments()->firstOrFail();
        $this->confirmedMutation('DELETE', route('admin.teaching.enrollment.remove', $enrollment->enrollment_id))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('enrollments', ['enrollment_id' => $enrollment->enrollment_id, 'status' => 'dropped']);
        $this->actingAs($instructor)->get(route('admin.teaching.courses'))->assertForbidden();
        $this->actingAs($student)->post(route('admin.teaching.enrollment.enroll'), [])->assertForbidden();
    }

    private function payload(Course $course, AcademicSection $section, Room $room): array
    {
        return ['course_id' => $course->course_id, 'section_id' => $section->section_id, 'semester' => 'Summer', 'academic_year' => '2027-2028', 'status' => 'active', 'room_id' => $room->room_id, 'day_of_week' => 'Sunday', 'start_time' => '18:00', 'end_time' => '19:00'];
    }

    private function roleUser(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }

    private function makeInstructor(User $source): User
    {
        return User::create(['university_id' => 'OWN-I2', 'email' => 'own-i2@gmail.com', 'password' => 'secret123', 'first_name' => 'Other', 'last_name' => 'Instructor', 'role_id' => $source->role_id, 'status' => 'Active']);
    }
}
