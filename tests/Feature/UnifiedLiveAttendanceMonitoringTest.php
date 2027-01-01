<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\CourseOffering;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnifiedLiveAttendanceMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_monitor_requires_instructor_role_and_session_ownership(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');
        $session = $this->openSession($instructor);

        $this->get(route('instructor.attendance-sessions.monitor', $session))->assertRedirect(route('login'));
        $this->actingAs($this->user('Student'))->get(route('instructor.attendance-sessions.monitor', $session))->assertForbidden();
        $this->actingAs($this->user('Administrator'))->get(route('instructor.attendance-sessions.monitor', $session))->assertForbidden();

        $other = $this->makeInstructor($instructor);
        $this->actingAs($other)->get(route('instructor.attendance-sessions.monitor', $session))->assertForbidden();

        $this->actingAs($instructor)->get(route('instructor.attendance-sessions.monitor', $session))
            ->assertRedirect(route('instructor.attendance-sessions.show', $session));
        $now = app(\App\Services\Attendance\ScheduledAttendanceOccurrenceService::class)->campusTime();
        $session->update(['session_date' => $now->toDateString()]);
        $session->schedule->update([
            'day_of_week' => $now->format('l'),
            'start_time' => '00:00:00',
            'end_time' => '23:59:59',
        ]);
        $this->get(route('instructor.attendance-sessions.monitor', $session))
            ->assertRedirect(route('instructor.monitoring-station.show', $session->room));

    }

    public function test_open_session_renders_both_existing_camera_workflows_and_safe_summary(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');
        $session = $this->openSession($instructor);

        $this->actingAs($this->user('Administrator'))->get(route('admin.teaching.attendance-sessions.monitor', $session))
            ->assertOk()
            ->assertSee('Live Attendance Monitoring')
            ->assertSee('Camera A')
            ->assertSee('Attendance Verification')
            ->assertSee('Camera controls')
            ->assertSee('Enable Cameras')
            ->assertSee('data-auto-start="true"', false)
            ->assertDontSee('Initialize Camera A')
            ->assertSee(route('api.attendance.barcode'), false)
            ->assertSee(route('api.attendance.face-confirmation'), false)
            ->assertSee('Camera B')
            ->assertSee('Occupancy Monitoring')
            ->assertDontSee('Initialize Camera B')
            ->assertSee('Start Camera B (optional)')
            ->assertSee(route('api.occupancy.events.store'), false)
            ->assertSee(route('api.occupancy.sessions.show', $session), false)
            ->assertSee('Attendance + Occupancy Session Summary')
            ->assertSee('Entry Anomaly Indicator')
            ->assertDontSee('Tailgating detected')
            ->assertDontSee('embedding_vector')
            ->assertDontSee('pending_token');
    }

    public function test_non_open_sessions_are_read_only_and_do_not_render_camera_controls(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');

        foreach (['scheduled', 'closed', 'cancelled'] as $status) {
            $session = $this->openSession($instructor);
            $session->update(['status' => $status, 'closes_at' => $status === 'closed' ? now() : null]);
            $this->actingAs($this->user('Administrator'))->get(route('admin.teaching.attendance-sessions.monitor', $session))
                ->assertOk()
                ->assertSee('Monitoring Unavailable')
                ->assertDontSee('id="multiFactorAttendanceApp"', false)
                ->assertDontSee('id="occupancyMonitorApp"', false);
        }
    }

    public function test_recent_attendance_is_scoped_to_the_monitored_session(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');
        $student = $this->user('Student');
        $session = $this->openSession($instructor);
        $other = AttendanceSession::create([
            'course_offering_id' => $session->course_offering_id,
            'schedule_id' => $session->schedule_id,
            'room_id' => $session->room_id,
            'opened_by' => $instructor->user_id,
            'session_date' => now()->subDay(),
            'opens_at' => now()->subDay(),
            'status' => 'closed',
        ]);
        $status = AttendanceStatus::where('status_name', 'Present')->firstOrFail();
        AttendanceRecord::where('session_id', $session->session_id)->delete();
        AttendanceRecord::create(['session_id' => $session->session_id, 'user_id' => $student->user_id, 'status_id' => $status->status_id, 'check_in_at' => now(), 'attendance_method' => 'barcode']);
        $otherStudent = User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->whereKeyNot($student->user_id)->firstOrFail();
        AttendanceRecord::where('session_id', $other->session_id)->delete();
        AttendanceRecord::create(['session_id' => $other->session_id, 'user_id' => $otherStudent->user_id, 'status_id' => $status->status_id, 'check_in_at' => now(), 'attendance_method' => 'barcode']);

        $this->actingAs($this->user('Administrator'))->get(route('admin.teaching.attendance-sessions.monitor', $session))
            ->assertOk()->assertSee($student->university_id)->assertDontSee($otherStudent->university_id);
    }

    public function test_diagnostic_pages_remain_available_but_are_not_primary_navigation(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');
        $this->actingAs($instructor)->get(route('instructor.facial-verification'))->assertOk();
        $this->get(route('instructor.occupancy-monitor'))->assertRedirect(route('instructor.live-monitoring.index'));
        $this->get(route('instructor.dashboard'))->assertOk()
            ->assertDontSee(route('instructor.facial-verification'), false)
            ->assertDontSee(route('instructor.occupancy-monitor'), false);
    }

    private function openSession(User $instructor): AttendanceSession
    {
        $offering = CourseOffering::with('schedules')->where('instructor_id', $instructor->user_id)->firstOrFail();
        $schedule = $offering->schedules->firstOrFail();

        return AttendanceSession::create([
            'course_offering_id' => $offering->offering_id,
            'schedule_id' => $schedule->schedule_id,
            'room_id' => $schedule->room_id,
            'opened_by' => $instructor->user_id,
            'session_date' => now(),
            'opens_at' => now(),
            'status' => 'open',
        ]);
    }

    private function user(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }

    private function makeInstructor(User $source): User
    {
        return User::create(['university_id' => 'LIVE-I2', 'email' => 'live-i2@gmail.com', 'password' => 'secret123', 'first_name' => 'Other', 'last_name' => 'Instructor', 'role_id' => $source->role_id, 'status' => 'Active']);
    }
}
