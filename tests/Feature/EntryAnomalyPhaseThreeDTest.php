<?php

namespace Tests\Feature;

use App\Enums\AttendanceMethod;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\OccupancyLog;
use App\Models\Room;
use App\Models\User;
use App\Services\Occupancy\EntryAnomalyIndicatorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class EntryAnomalyPhaseThreeDTest extends TestCase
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
        Carbon::setTestNow('2026-08-10 10:00:00');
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

    public function test_no_data_equal_and_attendance_higher_states_are_conservative(): void
    {
        $service = app(EntryAnomalyIndicatorService::class);
        $this->assertSame('no_occupancy_data', $service->indicate($this->session)['status']);

        $this->occupancy(0);
        $this->assertSame('clear', $service->indicate($this->session)['status']);

        $this->attendance($this->student);
        $result = $service->indicate($this->session);
        $this->assertSame('clear', $result['status']);
        $this->assertSame(0, $result['magnitude']);
    }

    public function test_positive_difference_waits_then_becomes_a_possible_entry_anomaly(): void
    {
        $this->occupancy(1, now()->subSeconds(3));
        $service = app(EntryAnomalyIndicatorService::class);
        $pending = $service->indicate($this->session);
        $this->assertSame('pending_correlation', $pending['status']);
        $this->assertSame(1, $pending['magnitude']);
        $this->assertSame(10, $pending['correlation_window_seconds']);

        $this->travel(8)->seconds();
        $possible = $service->indicate($this->session);
        $this->assertSame('possible_entry_anomaly', $possible['status']);
        $this->assertSame(1, $possible['magnitude']);

        $this->attendance($this->student);
        $this->assertSame('clear', $service->indicate($this->session)['status']);
    }

    public function test_magnitude_and_resolution_follow_authoritative_counts(): void
    {
        $this->occupancy(3, now()->subSeconds(15));
        $service = app(EntryAnomalyIndicatorService::class);
        $this->assertSame(3, $service->indicate($this->session)['magnitude']);

        $this->attendance($this->student);
        $this->assertSame(2, $service->indicate($this->session)['magnitude']);

        $this->occupancy(1, now(), 'OUT');
        $resolved = $service->indicate($this->session);
        $this->assertSame('clear', $resolved['status']);
        $this->assertSame(0, $resolved['magnitude']);
    }

    public function test_session_isolation_and_state_refresh_transition(): void
    {
        $this->occupancy(1, now()->subSeconds(3));
        $other = AttendanceSession::create([
            'course_offering_id' => $this->session->course_offering_id,
            'room_id' => $this->session->room_id,
            'opened_by' => $this->instructor->user_id,
            'session_date' => today(),
            'opens_at' => now(),
            'status' => 'open',
        ]);
        $this->occupancy(8, now()->subMinute(), 'IN', $other);

        $this->actingAs($this->instructor)->getJson(route('api.occupancy.sessions.show', $this->session))
            ->assertOk()
            ->assertJsonPath('entry_indicator.status', 'pending_correlation')
            ->assertJsonPath('entry_indicator.magnitude', 1);

        $this->travel(8)->seconds();
        $this->getJson(route('api.occupancy.sessions.show', $this->session))
            ->assertOk()
            ->assertJsonPath('entry_indicator.status', 'possible_entry_anomaly')
            ->assertJsonPath('entry_indicator.magnitude', 1);
    }

    public function test_event_and_views_use_neutral_non_certain_language(): void
    {
        $payload = ['attendance_session_id' => $this->session->session_id, 'camera_id' => $this->camera->camera_id, 'direction' => 'IN'];
        $this->actingAs($this->instructor)->postJson(route('api.occupancy.events.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('entry_indicator.status', 'pending_correlation');

        $this->travel(11)->seconds();
        foreach ([route('instructor.attendance-sessions.show', $this->session)] as $url) {
            $this->get($url)->assertOk()
                ->assertSee('Possible Entry Anomaly')
                ->assertDontSee('Tailgating Detected')
                ->assertDontSee('Unauthorized Person Detected')
                ->assertDontSee('Intruder Detected');
        }

        $administrator = $this->userWithRole('Administrator');
        $this->actingAs($administrator)->get(route('admin.occupancy-logs'))
            ->assertOk()
            ->assertSee('Possible Entry Anomaly')
            ->assertDontSee('Start Monitoring');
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

    private function occupancy(int $resulting, ?Carbon $observedAt = null, string $direction = 'IN', ?AttendanceSession $session = null): void
    {
        OccupancyLog::create([
            'session_id' => ($session ?? $this->session)->session_id,
            'camera_id' => $this->camera->camera_id,
            'direction' => $direction,
            'enter_count' => $direction === 'IN' ? 1 : 0,
            'exit_count' => $direction === 'OUT' ? 1 : 0,
            'resulting_occupancy' => $resulting,
            'observed_at' => $observedAt ?? now(),
        ]);
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }
}
