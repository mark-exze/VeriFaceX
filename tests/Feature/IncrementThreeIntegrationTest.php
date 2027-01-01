<?php

namespace Tests\Feature;

use App\Enums\AttendanceMethod;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\Role;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class IncrementThreeIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private AttendanceSession $session;

    private Camera $camera;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-08-10 09:00:00');
        $this->instructor = $this->userWithRole('Instructor');
        $this->student = $this->userWithRole('Student');
        $offering = CourseOffering::where('instructor_id', $this->instructor->user_id)->firstOrFail();
        $room = Room::where('room_name', 'ABCB 18')->firstOrFail();
        $this->camera = Camera::where('room_id', $room->room_id)->where('camera_type', 'line_crossing')->firstOrFail();
        $this->session = AttendanceSession::create([
            'course_offering_id' => $offering->offering_id,
            'room_id' => $room->room_id,
            'opened_by' => $this->instructor->user_id,
            'session_date' => today(),
            'opens_at' => now(),
            'status' => 'open',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_complete_increment_three_session_lifecycle_remains_coherent(): void
    {
        $this->attendance($this->student);
        $this->event('IN')
            ->assertCreated()
            ->assertJsonPath('current_occupancy', 1)
            ->assertJsonPath('comparison.status', 'match')
            ->assertJsonPath('entry_indicator.status', 'clear');

        $this->event('IN')
            ->assertCreated()
            ->assertJsonPath('current_occupancy', 2)
            ->assertJsonPath('comparison.difference', 1)
            ->assertJsonPath('entry_indicator.status', 'pending_correlation');

        $this->travel(11)->seconds();
        $this->state()
            ->assertOk()
            ->assertJsonPath('entry_indicator.status', 'possible_entry_anomaly');

        $secondStudent = $this->createUser('Student', 'INCREMENT3-STUDENT-2');
        $this->attendance($secondStudent);
        $this->state()
            ->assertOk()
            ->assertJsonPath('comparison.status', 'match')
            ->assertJsonPath('entry_indicator.status', 'clear');

        $this->event('OUT')
            ->assertCreated()
            ->assertJsonPath('current_occupancy', 1)
            ->assertJsonPath('comparison.direction', 'attendance_higher')
            ->assertJsonPath('entry_indicator.status', 'clear');

        $this->session->update(['status' => 'closed', 'closes_at' => now()]);
        $this->event('IN')->assertUnprocessable();
        $this->state()
            ->assertOk()
            ->assertJsonPath('monitoring_eligible', false)
            ->assertJsonPath('current_occupancy', 1)
            ->assertJsonCount(3, 'recent_events');
        $this->get(route('instructor.attendance-sessions.show', $this->session))
            ->assertOk()
            ->assertSee('Last Recorded Occupancy')
            ->assertSee('Final Attendance')
            ->assertSee('Final Difference')
            ->assertSee('Final Entry Review')
            ->assertDontSee('id="startOccupancyMonitor"', false);
    }

    public function test_increment_three_routes_enforce_ownership_and_keep_camera_b_anonymous(): void
    {
        $otherInstructor = $this->createUser('Instructor', 'INCREMENT3-OTHER');
        $monitor = route('instructor.attendance-sessions.occupancy', $this->session);
        $state = route('api.occupancy.sessions.show', $this->session);

        $this->actingAs($otherInstructor)->get($monitor)->assertForbidden();
        $this->getJson($state)->assertForbidden();
        $this->postJson(route('api.occupancy.events.store'), $this->payload('IN'))->assertForbidden();

        $response = $this->actingAs($this->instructor)
            ->postJson(route('api.occupancy.events.store'), $this->payload('IN'))
            ->assertCreated();
        foreach (['descriptor', 'embedding', 'barcode', 'track_id', 'bbox', 'image', 'video', 'student_id', 'user_id'] as $forbidden) {
            $response->assertDontSee($forbidden, false);
        }
    }

    public function test_no_observation_ui_does_not_present_zero_as_an_observed_room_count(): void
    {
        $this->actingAs($this->instructor)
            ->get(route('instructor.attendance-sessions.show', $this->session))
            ->assertOk()
            ->assertSee('No occupancy observations yet.')
            ->assertSee('id="sessionComparisonOccupancy">—</strong>', false);
    }

    private function attendance(User $student): void
    {
        AttendanceRecord::create([
            'session_id' => $this->session->session_id,
            'user_id' => $student->user_id,
            'status_id' => AttendanceStatus::where('status_name', 'Present')->firstOrFail()->status_id,
            'check_in_at' => now(),
            'attendance_method' => AttendanceMethod::Manual,
        ]);
    }

    private function event(string $direction)
    {
        return $this->actingAs($this->instructor)
            ->postJson(route('api.occupancy.events.store'), $this->payload($direction));
    }

    private function state()
    {
        return $this->actingAs($this->instructor)
            ->getJson(route('api.occupancy.sessions.show', $this->session));
    }

    private function payload(string $direction): array
    {
        return [
            'attendance_session_id' => $this->session->session_id,
            'camera_id' => $this->camera->camera_id,
            'direction' => $direction,
        ];
    }

    private function createUser(string $role, string $universityId): User
    {
        return User::create([
            'university_id' => $universityId,
            'email' => strtolower($universityId).'@gmail.com',
            'password' => 'development-only-password',
            'first_name' => $universityId,
            'last_name' => 'User',
            'role_id' => Role::where('role_name', $role)->firstOrFail()->role_id,
            'status' => 'Active',
        ]);
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }
}
