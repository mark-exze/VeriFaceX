<?php

namespace Tests\Feature;

use App\Models\AcademicSection;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPhaseOneTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $instructor;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::whereHas('role', fn ($query) => $query->where('role_name', 'Administrator'))->firstOrFail();
        $this->instructor = User::whereHas('role', fn ($query) => $query->where('role_name', 'Instructor'))->firstOrFail();
        $this->student = User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_admin_can_manage_course_definitions(): void
    {
        $this->post(route('admin.courses.store'), ['course_code' => 'IT 401', 'course_title' => 'Capstone', 'units' => 3, 'lecture_hours' => 2, 'laboratory_hours' => 3, 'year_level' => 4, 'term' => 'First Semester'])->assertRedirect();
        $course = Course::where('course_code', 'IT 401')->firstOrFail();
        $this->put(route('admin.courses.update', $course->course_id), ['course_code' => 'IT 402', 'course_title' => 'Capstone Project', 'units' => 3, 'lecture_hours' => 1, 'laboratory_hours' => 6, 'year_level' => 4, 'term' => 'Second Semester'])->assertRedirect();
        $this->assertDatabaseHas('courses', ['course_id' => $course->course_id, 'course_code' => 'IT 402', 'course_title' => 'Capstone Project', 'units' => 3, 'lecture_hours' => 1, 'laboratory_hours' => 6, 'year_level' => 4, 'term' => 'Second Semester']);
        $offering = CourseOffering::create([
            'course_id' => $course->course_id,
            'instructor_id' => $this->instructor->user_id,
            'section_id' => AcademicSection::firstOrFail()->section_id,
            'semester' => 'Second Semester',
            'academic_year' => '2026-2027',
            'status' => 'active',
        ]);
        $this->get(route('admin.courses'))->assertOk()->assertSee('In use')->assertDontSee('Delete Course?');
        $this->put(route('admin.courses.deactivate', $course->course_id))->assertRedirect()->assertSessionHasErrors('action');
        $this->assertDatabaseHas('courses', ['course_id' => $course->course_id, 'status' => Course::STATUS_ACTIVE]);
        $this->assertDatabaseHas('course_offerings', ['offering_id' => $offering->offering_id]);
        $offering->delete();
        $this->get(route('admin.courses'))->assertOk()->assertSee('Deactivate');
        $this->confirmedMutation('PUT', route('admin.courses.deactivate', $course->course_id))->assertRedirect();
        $this->assertDatabaseHas('courses', ['course_id' => $course->course_id, 'status' => Course::STATUS_INACTIVE]);
        $this->confirmedMutation('PUT', route('admin.courses.reactivate', $course->course_id))->assertRedirect();
        $this->assertDatabaseHas('courses', ['course_id' => $course->course_id, 'status' => Course::STATUS_ACTIVE]);
    }

    public function test_admin_can_manage_course_offerings_and_duplicates_are_rejected(): void
    {
        $course = Course::create(['course_code' => 'IT 410', 'course_title' => 'Systems']);
        $section = AcademicSection::firstOrFail();
        $data = ['course_id' => $course->course_id, 'instructor_id' => $this->instructor->user_id, 'section_id' => $section->section_id, 'semester' => 'Second Semester', 'academic_year' => '2026-2027', 'status' => 'active'];
        $this->post(route('admin.course-offerings.store'), $data)->assertRedirect();
        $offering = CourseOffering::where('course_id', $course->course_id)->firstOrFail();
        $this->from(route('admin.course-offerings'))->post(route('admin.course-offerings.store'), $data)->assertSessionHasErrors();
        $data['status'] = 'completed';
        $this->confirmedMutation('PUT', route('admin.course-offerings.update', $offering->offering_id), $data)->assertRedirect();
        $this->assertSame('completed', $offering->fresh()->status->value);
        $this->confirmedMutation('DELETE', route('admin.course-offerings.destroy', $offering->offering_id))->assertRedirect();
        $this->assertDatabaseHas('course_offerings', ['offering_id' => $offering->offering_id, 'status' => 'inactive']);
    }

    public function test_admin_can_add_and_remove_enrollment_without_duplicates(): void
    {
        $offering = CourseOffering::firstOrFail();
        Enrollment::where('offering_id', $offering->offering_id)->where('student_id', $this->student->user_id)->delete();
        $data = ['offering_id' => $offering->offering_id, 'student_id' => $this->student->user_id];
        $this->post(route('admin.enrollments.store'), $data)->assertRedirect();
        $this->post(route('admin.enrollments.store'), $data)->assertRedirect();
        $this->assertSame(1, Enrollment::where($data)->count());
        $enrollment = Enrollment::where($data)->firstOrFail();
        $this->confirmedMutation('DELETE', route('admin.enrollments.destroy', $enrollment->enrollment_id))->assertRedirect();
        $this->assertDatabaseHas('enrollments', ['enrollment_id' => $enrollment->enrollment_id, 'status' => 'dropped']);
    }

    public function test_admin_can_manage_rooms_and_schedules_with_duplicate_validation(): void
    {
        $this->post(route('admin.rooms.store'), ['room_name' => 'LAB 2', 'building_name' => 'ABCB', 'floor' => '2', 'status' => 'Active'])->assertRedirect();
        $room = Room::where('room_name', 'LAB 2')->firstOrFail();
        $this->confirmedMutation('PUT', route('admin.rooms.update', $room->room_id), ['room_name' => 'LAB 3', 'building_name' => 'ABCB', 'floor' => '3', 'status' => 'Active'])->assertRedirect();
        $offering = CourseOffering::firstOrFail();
        $data = ['offering_id' => $offering->offering_id, 'room_id' => $room->room_id, 'day_of_week' => 'Tuesday', 'start_time' => '10:00', 'end_time' => '11:00'];
        $this->post(route('admin.schedules.store'), $data)->assertRedirect();
        $this->from(route('admin.schedules'))->post(route('admin.schedules.store'), $data)->assertSessionHasErrors('start_time');
        $this->from(route('admin.schedules'))->post(route('admin.schedules.store'), array_merge($data, ['start_time' => '10:30', 'end_time' => '11:30']))
            ->assertSessionHasErrors('start_time');
        $this->post(route('admin.schedules.store'), array_merge($data, ['start_time' => '11:00', 'end_time' => '12:00']))
            ->assertRedirect();
        $adjacentSchedule = Schedule::where(array_merge($data, ['start_time' => '11:00', 'end_time' => '12:00']))->firstOrFail();
        $schedule = Schedule::where($data)->firstOrFail();
        $this->confirmedMutation('PUT', route('admin.schedules.deactivate', $schedule))->assertSessionHas('success');
        $this->assertSame(Schedule::STATUS_INACTIVE, $schedule->fresh()->status);
        $replacementData = array_merge($data, ['start_time' => '10:15', 'end_time' => '10:45']);
        $this->post(route('admin.schedules.store'), $replacementData)->assertRedirect();
        $replacement = Schedule::query()->where($replacementData)->active()->firstOrFail();
        $this->from(route('admin.schedules'))->confirmedMutation('PUT', route('admin.schedules.reactivate', $schedule))->assertSessionHasErrors('start_time');
        $this->assertSame(Schedule::STATUS_INACTIVE, $schedule->fresh()->status);
        $replacement->delete();
        $this->confirmedMutation('PUT', route('admin.schedules.reactivate', $schedule))->assertSessionHas('success');
        $this->assertSame(Schedule::STATUS_ACTIVE, $schedule->fresh()->status);
        $data['day_of_week'] = 'Wednesday';
        $this->put(route('admin.schedules.update', $schedule->schedule_id), $data)->assertRedirect();
        $this->assertDatabaseHas('schedules', ['schedule_id' => $schedule->schedule_id, 'day_of_week' => 'Wednesday']);
        $this->confirmedMutation('DELETE', route('admin.rooms.destroy', $room->room_id))->assertSessionHas('error', 'This room has schedules or active operations and cannot be deactivated.');
        $this->assertSame('Active', $room->fresh()->status);
        $this->confirmedMutation('PUT', route('admin.rooms.update', $room->room_id), ['room_name' => 'LAB 3', 'building_name' => 'ABCB', 'floor' => '3', 'status' => 'Inactive'])
            ->assertSessionHas('error', 'This room has schedules or active operations and cannot be deactivated.');
        $this->assertSame('Active', $room->fresh()->status);
        $this->confirmedMutation('DELETE', route('admin.schedules.destroy', $schedule->schedule_id))->assertRedirect();
        $this->confirmedMutation('DELETE', route('admin.schedules.destroy', $adjacentSchedule->schedule_id))->assertRedirect();
        $this->assertDatabaseHas('record_archives', ['entity_type' => 'schedules', 'record_id' => $schedule->getKey()]);
        $this->confirmedMutation('DELETE', route('admin.data.destroy', 'schedules'), ['record_ids' => [$schedule->getKey(), $adjacentSchedule->getKey()]], true)->assertOk();
        $this->confirmedMutation('DELETE', route('admin.rooms.destroy', $room->room_id))->assertRedirect();
        $this->assertDatabaseHas('rooms', ['room_id' => $room->room_id, 'status' => 'Inactive']);
        $this->confirmedMutation('PUT', route('admin.rooms.reactivate', $room->room_id))->assertSessionHas('success', 'Room reactivated successfully.');
        $this->assertDatabaseHas('rooms', ['room_id' => $room->room_id, 'status' => 'Active']);
    }

    public function test_user_management_uses_named_roles_and_validates_updates(): void
    {
        $data = ['university_id' => 'A23-01-10101', 'first_name' => 'new', 'last_name' => 'student', 'email' => 'NEW.STUDENT@gmail.com', 'program' => 'bsit', 'year_level' => 3, 'section' => 'a'];
        $response = $this->post(route('admin.students.store'), $data)->assertRedirect(route('admin.students'));
        $student = User::where('university_id', 'A23-01-10101')->firstOrFail();
        $this->assertSame('Student', $student->role);
        $this->assertSame('Active', $student->status);
        $this->assertSame('new.student@gmail.com', $student->email);
        $this->assertTrue(password_verify($response->getSession()->get('created_student_credentials')[0]['temporary_password'], $student->password));
        $data['first_name'] = 'Updated';
        $this->put(route('admin.students.update', $student->user_id), $data)->assertRedirect();
        $this->assertSame('Updated', $student->fresh()->first_name);
        $this->confirmedMutation('DELETE', route('admin.students.destroy', $student->user_id))->assertRedirect();
        $this->assertSame('Inactive', $student->fresh()->status);
    }

    public function test_admin_management_pages_and_dashboard_render(): void
    {
        foreach (['admin.dashboard', 'admin.students', 'admin.faculty', 'admin.courses', 'admin.course-offerings', 'admin.enrollments', 'admin.rooms', 'admin.schedules'] as $route) {
            $this->get(route($route))->assertOk();
        }

        $this->get(route('admin.dashboard'))
            ->assertSee('Super Administrator Dashboard')
            ->assertSee('Recent System Activity')
            ->assertSee('Recent Outcomes')
            ->assertSee('Course Catalog Snapshot')
            ->assertDontSee('Quick Actions')
            ->assertDontSee('Attendance Trend');
    }
}
