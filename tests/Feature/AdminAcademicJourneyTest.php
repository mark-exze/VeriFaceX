<?php

namespace Tests\Feature;

use App\Models\AcademicSection;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAcademicJourneyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_admin_creates_edits_and_returns_to_contextual_details_without_changing_ownership_or_schedule_ids(): void
    {
        $creation = $this->get(route('admin.teaching.courses'))->assertOk();
        if ($directory = getenv('OFFERING_UI_FIXTURES')) {
            file_put_contents($directory.'/admin-create-offering.html', $creation->getContent());
        }
        $teacher = User::whereHas('role', fn ($q) => $q->where('role_name', 'Instructor'))->firstOrFail();
        $course = Course::create(['course_code' => 'JOURNEY101', 'course_title' => 'Academic journey']);
        $room = Room::create(['room_name' => 'Journey room', 'building_name' => 'Test building', 'status' => 'Active']);
        $section = AcademicSection::firstOrFail();
        $payload = ['course_id' => $course->course_id, 'section_id' => $section->section_id, 'semester' => 'Summer', 'academic_year' => '2028-2029', 'status' => 'active', 'instructor_id' => $teacher->user_id, 'schedules' => [
            ['room_id' => $room->room_id, 'day_of_week' => 'Sunday', 'schedule_type' => 'Laboratory', 'start_time' => '18:00', 'end_time' => '19:00'],
        ]];
        $response = $this->post(route('admin.teaching.courses.store'), $payload)->assertSessionHasNoErrors();
        $offering = CourseOffering::where('course_id', $course->course_id)->firstOrFail();
        $details = route('admin.course-offerings', ['section' => $section->section_id, 'offering' => $offering->offering_id]);
        $response->assertRedirect($details);
        $detailsResponse = $this->get($details)->assertOk()->assertSee('Academic journey')->assertSee('Laboratory');
        $editResponse = $this->get(route('admin.teaching.courses.edit', $offering))->assertOk()
            ->assertSee('Back to Offering')->assertDontSee('Back to My Courses')
            ->assertDontSee('Schedule availability')->assertDontSee(route('admin.teaching.schedules.deactivate', $offering->schedules->first()), false)
            ->assertSeeInOrder(['Course Catalog', 'Year & Sections', 'Rooms', 'Schedules']);
        $this->get(route('admin.course-offerings', ['section' => $section->section_id]))->assertOk()
            ->assertSee('Schedule & Room')->assertSee('Laboratory')->assertSee('Journey room')
            ->assertSee(route('admin.teaching.schedules.deactivate', $offering->schedules->first()), false);
        if ($directory = getenv('FINAL_IMPROVEMENT_UI_FIXTURES')) {
            file_put_contents($directory.'/offering-details.html', $detailsResponse->getContent());
            file_put_contents($directory.'/offering-edit.html', $editResponse->getContent());
        }
        $scheduleId = $offering->schedules->first()->schedule_id;
        unset($payload['instructor_id']);
        $payload['schedules'][0]['schedule_id'] = $scheduleId;
        $payload['schedules'][0]['end_time'] = '20:00';
        $this->put(route('admin.teaching.courses.update', $offering), $payload)->assertSessionHasNoErrors()->assertRedirect($details);
        $this->assertSame($teacher->user_id, $offering->fresh()->instructor_id);
        $this->assertDatabaseHas('schedules', ['schedule_id' => $scheduleId, 'offering_id' => $offering->offering_id, 'schedule_type' => 'Laboratory', 'end_time' => '20:00']);
        $this->get(route('admin.teaching.class-roster', $offering))->assertRedirect($details);
        $this->get(route('admin.teaching.enrollment', ['offering_id' => $offering->offering_id]))->assertOk()->assertSee('JOURNEY101')->assertDontSee('Back to My Courses');
        $this->actingAs($teacher)->get(route('admin.teaching.courses.edit', $offering))->assertForbidden();
    }

    public function test_failed_offering_edit_keeps_all_meeting_rows_and_field_feedback(): void
    {
        $offering = CourseOffering::with('schedules')->firstOrFail();
        $url = route('admin.teaching.courses.edit', $offering);
        $this->from($url)->put(route('admin.teaching.courses.update', $offering), [
            'course_id' => $offering->course_id, 'program' => 'BSIT', 'year_level' => 3, 'section' => 'C',
            'semester' => 'Summer', 'academic_year' => 'invalid-year', 'status' => 'active',
            'schedules' => [2 => ['room_id' => $offering->schedules->first()->room_id, 'day_of_week' => 'Friday', 'schedule_type' => 'Laboratory', 'start_time' => '13:00', 'end_time' => '12:00']],
        ])->assertRedirect($url)->assertSessionHasErrors(['academic_year', 'schedules.2.end_time']);
        $this->get($url)->assertOk()->assertSee('value="invalid-year"', false)
            ->assertSee('schedules[2][end_time]', false)->assertSee('value="12:00"', false)->assertSee('field-error');
    }

    public function test_short_form_errors_reopen_the_correct_modal_without_losing_values(): void
    {
        foreach (['courses' => ['course_code' => 'RETRY101', 'course_title' => 'Retained title', 'units' => 0], 'rooms' => ['room_name' => 'Retained room', 'building_name' => '']] as $page => $payload) {
            $url = route('admin.'.$page);
            $this->from($url)->post(route('admin.'.$page.'.store'), $payload + ['_academic_form' => 'add'])->assertRedirect($url)->assertSessionHasErrors();
            $this->get($url)->assertOk()->assertSee('field-error')->assertSee('modal.style.display')->assertSee(reset($payload));
        }
    }
}
