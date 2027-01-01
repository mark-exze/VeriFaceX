<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\OccupancyLog;
use App\Models\Role;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OccupancyPhaseThreeBTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private User $administrator;

    private User $otherInstructor;

    private CourseOffering $offering;

    private AttendanceSession $session;

    private Camera $camera;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->instructor = $this->userWithRole('Instructor');
        $this->student = $this->userWithRole('Student');
        $this->administrator = $this->userWithRole('Administrator');
        $this->otherInstructor = User::create([
            'university_id' => 'PHASE3B-OTHER',
            'email' => 'phase3b.other@gmail.com',
            'password' => 'development-only-password',
            'first_name' => 'Other',
            'last_name' => 'Instructor',
            'role_id' => Role::where('role_name', 'Instructor')->firstOrFail()->role_id,
            'status' => 'Active',
        ]);
        $this->offering = CourseOffering::where('instructor_id', $this->instructor->user_id)->firstOrFail();
        $room = Room::where('room_name', 'ABCB 18')->firstOrFail();
        $this->camera = Camera::where('room_id', $room->room_id)->where('camera_type', 'line_crossing')->firstOrFail();
        $this->session = $this->createSession('open');
    }

    public function test_session_monitor_and_state_routes_enforce_role_and_ownership(): void
    {
        $monitor = route('instructor.attendance-sessions.occupancy', $this->session);
        $state = route('api.occupancy.sessions.show', $this->session);

        $this->get($monitor)->assertRedirect();
        $this->getJson($state)->assertUnauthorized();
        $this->actingAs($this->student)->get($monitor)->assertForbidden();
        $this->actingAs($this->administrator)->get($monitor)->assertForbidden();
        $this->actingAs($this->otherInstructor)->get($monitor)->assertForbidden();
        $this->getJson($state)->assertForbidden();

        $this->actingAs($this->instructor)->get($monitor)->assertRedirect(route('instructor.attendance-sessions.show', $this->session).'#occupancy-history');
        $this->getJson($state)->assertOk()->assertJsonPath('monitoring_eligible', true);
    }

    public function test_persisted_state_and_history_are_recovered_after_reentry(): void
    {
        foreach (['IN', 'IN', 'IN', 'OUT'] as $direction) {
            $this->event($direction)->assertCreated();
        }

        $this->getJson(route('api.occupancy.sessions.show', $this->session))
            ->assertOk()
            ->assertJsonPath('current_occupancy', 2)
            ->assertJsonPath('total_entries', 3)
            ->assertJsonPath('total_exits', 1)
            ->assertJsonCount(4, 'recent_events')
            ->assertJsonPath('recent_events.0.direction', 'OUT')
            ->assertJsonPath('recent_events.0.resulting_occupancy', 2);

        $this->get(route('instructor.attendance-sessions.show', $this->session))
            ->assertOk()
            ->assertSee('Current Observed Occupancy')
            ->assertSee('>2</strong>', false)
            ->assertSee('Entries:')
            ->assertSee('Exits:')
            ->assertSee($this->camera->camera_name);
    }

    public function test_no_event_session_recovers_zero_state(): void
    {
        $this->actingAs($this->instructor)->getJson(route('api.occupancy.sessions.show', $this->session))
            ->assertOk()
            ->assertJsonPath('current_occupancy', 0)
            ->assertJsonPath('total_entries', 0)
            ->assertJsonPath('total_exits', 0)
            ->assertJsonCount(0, 'recent_events');
    }

    public function test_event_response_contains_authoritative_counters_only_after_acceptance(): void
    {
        $this->event('IN')->assertCreated()
            ->assertJsonPath('current_occupancy', 1)
            ->assertJsonPath('total_entries', 1)
            ->assertJsonPath('total_exits', 0)
            ->assertJsonPath('comparison.status', 'mismatch')
            ->assertJsonPath('comparison.direction', 'occupancy_higher')
            ->assertJsonMissing(['track_id', 'student_id', 'user_id', 'room_id']);
        $this->event('OUT')->assertCreated()
            ->assertJsonPath('current_occupancy', 0)
            ->assertJsonPath('total_entries', 1)
            ->assertJsonPath('total_exits', 1);
    }

    public function test_session_lifecycle_controls_monitoring_but_preserves_history(): void
    {
        $this->event('IN')->assertCreated();

        foreach (['closed', 'cancelled'] as $status) {
            $this->session->update(['status' => $status, 'closes_at' => $status === 'closed' ? now() : null]);
            $this->event('IN')->assertUnprocessable();
            $this->getJson(route('api.occupancy.sessions.show', $this->session))
                ->assertOk()
                ->assertJsonPath('monitoring_eligible', false)
                ->assertJsonPath('current_occupancy', 1)
                ->assertJsonCount(1, 'recent_events');
            $this->get(route('instructor.attendance-sessions.show', $this->session))
                ->assertOk()
                ->assertSee('Recent room crossings')
                ->assertDontSee('id="startOccupancyMonitor"', false);
        }

        $scheduled = $this->createSession('scheduled');
        $this->get(route('instructor.attendance-sessions.show', $scheduled))
            ->assertOk()->assertSee('Recent room crossings')->assertDontSee('id="startOccupancyMonitor"', false);
    }

    public function test_history_is_scoped_to_the_requested_session_and_newest_first(): void
    {
        $this->event('IN')->assertCreated();
        $this->event('OUT')->assertCreated();
        $otherSession = $this->createSession('open');
        OccupancyLog::create([
            'session_id' => $otherSession->session_id,
            'camera_id' => $this->camera->camera_id,
            'direction' => 'IN',
            'enter_count' => 1,
            'exit_count' => 0,
            'resulting_occupancy' => 99,
            'observed_at' => now()->addSecond(),
        ]);

        $response = $this->getJson(route('api.occupancy.sessions.show', $this->session))->assertOk();
        $this->assertSame(['OUT', 'IN'], collect($response->json('recent_events'))->pluck('direction')->all());
        $this->assertNotContains(99, collect($response->json('recent_events'))->pluck('resulting_occupancy')->all());
    }

    public function test_admin_has_audit_visibility_and_live_api_access(): void
    {
        $this->event('IN')->assertCreated();
        $this->actingAs($this->administrator)->get(route('admin.occupancy-logs'))
            ->assertOk()
            ->assertSee($this->offering->course->course_code)
            ->assertSee($this->instructor->full_name)
            ->assertSee($this->camera->camera_name)
            ->assertSee('Current Observed Occupancy')
            ->assertDontSee('Start Monitoring');
        $this->postJson(route('api.occupancy.events.store'), $this->payload())->assertCreated();
        $this->get(route('instructor.attendance-sessions.occupancy', $this->session))->assertForbidden();
    }

    public function test_admin_occupancy_log_includes_direct_off_schedule_crossings(): void
    {
        OccupancyLog::create([
            'session_id' => null,
            'camera_id' => $this->camera->camera_id,
            'direction' => 'IN',
            'enter_count' => 1,
            'exit_count' => 0,
            'resulting_occupancy' => 1,
            'observed_at' => now(),
        ]);

        $this->actingAs($this->administrator)->get(route('admin.occupancy-logs'))
            ->assertOk()
            ->assertSee('Direct / Off-schedule Observations')
            ->assertSee($this->camera->room->room_name)
            ->assertSee($this->camera->camera_name)
            ->assertSee('direction-in', false)
            ->assertDontSee('No occupancy observations found');

        $this->get(route('admin.occupancy-logs', ['room_id' => $this->camera->room_id]))
            ->assertOk()
            ->assertSee('Direct / Off-schedule Observations');
    }

    public function test_attendance_session_detail_integrates_occupancy_summary_and_history_action(): void
    {
        $this->event('IN')->assertCreated();
        $this->get(route('instructor.attendance-sessions.show', $this->session))
            ->assertOk()
            ->assertSee('Room occupancy')
            ->assertSee('Live Monitoring')
            ->assertSee('Current Observed Occupancy');

        $this->session->update(['status' => 'closed', 'closes_at' => now()]);
        $this->get(route('instructor.attendance-sessions.show', $this->session))
            ->assertOk()
            ->assertSee('Last Recorded Occupancy')
            ->assertSee('Recent room crossings')
            ->assertDontSee(route('instructor.attendance-sessions.monitor', $this->session), false);
    }

    private function createSession(string $status): AttendanceSession
    {
        return AttendanceSession::create([
            'course_offering_id' => $this->offering->offering_id,
            'room_id' => $this->camera->room_id,
            'opened_by' => $this->instructor->user_id,
            'session_date' => today(),
            'opens_at' => now(),
            'closes_at' => $status === 'closed' ? now() : null,
            'status' => $status,
        ]);
    }

    private function event(string $direction)
    {
        return $this->actingAs($this->instructor)->postJson(route('api.occupancy.events.store'), $this->payload($direction));
    }

    private function payload(string $direction = 'IN'): array
    {
        return ['attendance_session_id' => $this->session->session_id, 'camera_id' => $this->camera->camera_id, 'direction' => $direction];
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }
}
