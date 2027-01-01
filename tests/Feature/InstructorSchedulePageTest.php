<?php

namespace Tests\Feature;

use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstructorSchedulePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_schedule_is_owned_and_preserves_multiple_overlapping_meetings(): void
    {
        $this->seed();
        $teacher = User::whereHas('role', fn ($q) => $q->where('role_name', 'Instructor'))->firstOrFail();
        $meeting = Schedule::whereHas('offering', fn ($q) => $q->where('instructor_id', $teacher->user_id))->firstOrFail();
        $copy = $meeting->replicate();
        $copy->start_time = '00:01:00';
        $copy->end_time = '23:59:00';
        $copy->schedule_type = 'Laboratory';
        $copy->save();
        $response = $this->actingAs($teacher)->get(route('instructor.schedule', ['instructor_id' => 999999]))->assertOk()
            ->assertSee('Weekly Meetings')->assertDontSee('No class')->assertSee('Hourly time scale')->assertSee('My Schedule')
            ->assertSee('Laboratory')->assertSee($meeting->offering->course->course_code)
            ->assertViewHas('schedules', fn ($items) => $items->contains('schedule_id', $meeting->schedule_id)
                && $items->contains('schedule_id', $copy->schedule_id)
                && $items->every(fn ($item) => $item->offering->instructor_id === $teacher->user_id));
        if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
            file_put_contents($directory.'/instructor-schedule.html', $response->getContent());
        }
        $this->get(route('instructor.dashboard'))->assertOk()->assertDontSee('Quick Actions')->assertDontSee('#dashboardActions')->assertDontSee('Dashboard sections')->assertSee('Attendance Trend');
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $this->actingAs($student)->get(route('instructor.schedule'))->assertForbidden();
        Schedule::whereHas('offering', fn ($q) => $q->where('instructor_id', $teacher->user_id))->delete();
        $this->actingAs($teacher)->get(route('instructor.schedule'))->assertOk()->assertSee('No teaching schedules yet');
    }
}
