<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\Device;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LiveMonitoringAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_one_instructor_room_redirects_directly_to_monitoring_station(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');
        $owned = CourseOffering::where('instructor_id', $instructor->user_id)->with('schedules.room')->firstOrFail();
        $owned->update(['status' => 'active']);
        $ownedRoom = $owned->schedules->first()->room;
        $otherRoom = Room::create(['room_name' => 'PRIVATE 99', 'building_name' => 'Private', 'status' => 'Active']);

        $response = $this->actingAs($instructor)->get(route('instructor.live-monitoring.index'));

        $response->assertRedirect(route('instructor.monitoring-station.show', $ownedRoom));
        $this->get(route('instructor.monitoring-station.show', $otherRoom))->assertForbidden();
        $this->get(route('instructor.dashboard'))->assertOk()->assertSee(route('instructor.live-monitoring.index'), false);
    }

    public function test_multiple_instructor_rooms_show_selector_and_zero_rooms_show_empty_state(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');
        $offering = CourseOffering::where('instructor_id', $instructor->user_id)->with('schedules.room')->firstOrFail();
        $offering->update(['status' => 'active']);
        $firstRoom = $offering->schedules->first()->room;
        $secondRoom = Room::create(['room_name' => 'ABCB 20', 'building_name' => 'ABCB', 'status' => 'Active']);
        Schedule::create(['offering_id' => $offering->offering_id, 'room_id' => $secondRoom->room_id, 'day_of_week' => 'Tuesday', 'start_time' => '10:00', 'end_time' => '11:00']);

        $this->actingAs($instructor)->get(route('instructor.live-monitoring.index'))
            ->assertOk()->assertSee($firstRoom->room_name)->assertSee($secondRoom->room_name);

        $offering->update(['status' => 'inactive']);
        $this->get(route('instructor.live-monitoring.index'))
            ->assertOk()->assertSee('No rooms are assigned through your active schedules.');
    }

    public function test_monitoring_routes_enforce_authentication_and_roles(): void
    {
        $this->seed();
        $room = Room::firstOrFail();

        $this->get(route('instructor.live-monitoring.index'))->assertRedirect(route('login'));
        $this->get(route('admin.live-monitoring.index'))->assertRedirect(route('login'));
        $this->actingAs($this->user('Student'))->get(route('instructor.live-monitoring.index'))->assertForbidden();
        $this->get(route('admin.live-monitoring.index'))->assertForbidden();
        $this->actingAs($this->user('Instructor'))->get(route('admin.live-monitoring.show', $room))->assertForbidden();
        $this->actingAs($this->user('Administrator'))->get(route('instructor.monitoring-station.show', $room))->assertForbidden();
    }

    public function test_admin_can_view_registered_rooms_and_safe_read_only_state(): void
    {
        $this->seed();
        $admin = $this->user('Administrator');
        $room = Room::firstOrFail();
        Device::create(['device_name' => 'Camera A Station', 'room_id' => $room->room_id, 'status' => 'Active']);
        Camera::create(['camera_name' => 'Camera B', 'camera_type' => 'line_crossing', 'room_id' => $room->room_id, 'status' => 'Active']);

        $this->actingAs($admin)->get(route('admin.live-monitoring.index'))
            ->assertOk()->assertSee($room->room_name)->assertSee('Local camera limitation')
            ->assertSee(route('admin.live-monitoring.show', $room), false);

        $this->get(route('admin.live-monitoring.show', $room))
            ->assertOk()->assertSee('Review classroom activity')
            ->assertSee('Camera A — Verification Activity')
            ->assertSee('Camera B — Occupancy Activity')
            ->assertDontSee('barcode_value_hash')->assertDontSee('pending_token')
            ->assertDontSee('embedding_vector')->assertDontSee('track_id')
            ->assertDontSee('multiFactorAttendanceApp')->assertDontSee('occupancyMonitorApp');
    }

    public function test_current_class_resolution_is_owned_for_instructor_and_system_wide_for_admin(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');
        $offering = CourseOffering::where('instructor_id', $instructor->user_id)->with('schedules.room')->firstOrFail();
        $schedule = $offering->schedules->first();
        $offering->update(['status' => 'active']);
        $schedule->update(['day_of_week' => 'Monday', 'start_time' => '08:00', 'end_time' => '09:30']);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-17 08:05', 'Asia/Manila'));
        $this->actingAs($instructor)->get(route('instructor.live-monitoring.index'))
            ->assertRedirect(route('instructor.monitoring-station.show', $schedule->room));
        $this->get(route('instructor.monitoring-station.show', $schedule->room))
            ->assertOk()->assertSee($offering->course->course_code);
        $sessionsBeforeAdminRead = AttendanceSession::count();
        $this->actingAs($this->user('Administrator'))->get(route('admin.live-monitoring.index'))
            ->assertOk()->assertSee($offering->course->course_code);
        $this->assertSame($sessionsBeforeAdminRead, AttendanceSession::count());
    }

    private function user(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }
}
