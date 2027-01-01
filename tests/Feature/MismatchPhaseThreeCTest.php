<?php

namespace Tests\Feature;

use App\Enums\AttendanceMethod;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\OccupancyLog;
use App\Models\Role;
use App\Models\Room;
use App\Models\User;
use App\Services\Occupancy\AttendanceOccupancyComparisonService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MismatchPhaseThreeCTest extends TestCase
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
        $this->otherInstructor = $this->createUser('Instructor', 'MISMATCH-OTHER');
        $this->offering = CourseOffering::where('instructor_id', $this->instructor->user_id)->firstOrFail();
        $room = Room::where('room_name', 'ABCB 18')->firstOrFail();
        $this->camera = Camera::where('room_id', $room->room_id)->where('camera_type', 'line_crossing')->firstOrFail();
        $this->session = $this->createSession();
    }

    public function test_no_occupancy_observations_are_not_classified_as_mismatch(): void
    {
        $service = app(AttendanceOccupancyComparisonService::class);
        $this->assertSame([
            'attendance_count' => 0,
            'occupancy_count' => null,
            'difference' => null,
            'status' => 'no_occupancy_data',
            'direction' => null,
            'has_occupancy_data' => false,
        ], $service->compare($this->session));

        $this->recordAttendance($this->student, 'Present');
        $this->recordAttendance($this->createUser('Student', 'MISMATCH-S2'), 'Late');
        $this->recordAttendance($this->createUser('Student', 'MISMATCH-S3'), 'Present');
        $result = $service->compare($this->session);
        $this->assertSame(3, $result['attendance_count']);
        $this->assertSame('no_occupancy_data', $result['status']);
        $this->assertNull($result['occupancy_count']);
        $this->assertNull($result['difference']);
    }

    public function test_exact_match_and_both_mismatch_directions_are_classified_neutrally(): void
    {
        foreach ([$this->student, $this->createUser('Student', 'MISMATCH-S2'), $this->createUser('Student', 'MISMATCH-S3')] as $student) {
            $this->recordAttendance($student, 'Present');
        }
        $service = app(AttendanceOccupancyComparisonService::class);

        $this->occupancy(3);
        $match = $service->compare($this->session);
        $this->assertSame(0, $match['difference']);
        $this->assertSame('match', $match['status']);
        $this->assertNull($match['direction']);

        $this->occupancy(5);
        $higher = $service->compare($this->session);
        $this->assertSame(2, $higher['difference']);
        $this->assertSame('mismatch', $higher['status']);
        $this->assertSame('occupancy_higher', $higher['direction']);

        AttendanceRecord::where('session_id', $this->session->session_id)->delete();
        foreach (range(1, 5) as $index) {
            $this->recordAttendance($this->createUser('Student', 'MISMATCH-A'.$index), 'Present');
        }
        $this->occupancy(3);
        $lower = $service->compare($this->session);
        $this->assertSame(-2, $lower['difference']);
        $this->assertSame('mismatch', $lower['status']);
        $this->assertSame('attendance_higher', $lower['direction']);
    }

    public function test_present_and_late_count_but_absent_does_not(): void
    {
        $this->recordAttendance($this->student, 'Present');
        $this->recordAttendance($this->createUser('Student', 'STATUS-LATE'), 'Late');
        $this->recordAttendance($this->createUser('Student', 'STATUS-ABSENT'), 'Absent');
        $this->occupancy(2);

        $comparison = app(AttendanceOccupancyComparisonService::class)->compare($this->session);
        $this->assertSame(2, $comparison['attendance_count']);
        $this->assertSame(2, $comparison['occupancy_count']);
        $this->assertSame('match', $comparison['status']);
    }

    public function test_comparison_is_isolated_to_one_attendance_session(): void
    {
        $this->recordAttendance($this->student, 'Present');
        $this->occupancy(1);
        $other = $this->createSession();
        $otherStudent = $this->createUser('Student', 'OTHER-SESSION');
        $this->recordAttendance($otherStudent, 'Present', $other);
        $this->recordAttendance($this->createUser('Student', 'OTHER-SESSION-2'), 'Present', $other);
        $this->occupancy(7, $other);

        $service = app(AttendanceOccupancyComparisonService::class);
        $firstComparison = $service->compare($this->session);
        $this->assertSame(1, $firstComparison['attendance_count']);
        $this->assertSame(1, $firstComparison['occupancy_count']);
        $this->assertSame(0, $firstComparison['difference']);
        $otherComparison = $service->compare($other);
        $this->assertSame(2, $otherComparison['attendance_count']);
        $this->assertSame(7, $otherComparison['occupancy_count']);
        $this->assertSame(5, $otherComparison['difference']);
    }

    public function test_state_and_event_responses_include_current_comparison_with_ownership_enforced(): void
    {
        $this->recordAttendance($this->student, 'Present');
        $payload = ['attendance_session_id' => $this->session->session_id, 'camera_id' => $this->camera->camera_id, 'direction' => 'IN'];

        $this->postJson(route('api.occupancy.events.store'), $payload)->assertUnauthorized();
        $this->actingAs($this->student)->postJson(route('api.occupancy.events.store'), $payload)->assertForbidden();
        $this->actingAs($this->administrator)->getJson(route('api.occupancy.sessions.show', $this->session))->assertOk();
        $this->actingAs($this->otherInstructor)->getJson(route('api.occupancy.sessions.show', $this->session))->assertForbidden();

        $this->actingAs($this->instructor)->postJson(route('api.occupancy.events.store'), $payload)
            ->assertCreated()
            ->assertJsonPath('comparison.attendance_count', 1)
            ->assertJsonPath('comparison.occupancy_count', 1)
            ->assertJsonPath('comparison.difference', 0)
            ->assertJsonPath('comparison.status', 'match');
        $this->getJson(route('api.occupancy.sessions.show', $this->session))
            ->assertOk()
            ->assertJsonPath('comparison.status', 'match');
    }

    public function test_instructor_and_admin_views_render_neutral_comparison_language(): void
    {
        $this->recordAttendance($this->student, 'Present');
        $this->occupancy(3);

        foreach ([
            route('instructor.attendance-sessions.show', $this->session),
        ] as $url) {
            $this->actingAs($this->instructor)->get($url)
                ->assertOk()
                ->assertSee('Attendance vs Occupancy')
                ->assertSee('Current Verified Attendance')
                ->assertSee('Current Observed Occupancy')
                ->assertSee('Mismatch')
                ->assertSee('differs from verified attendance by 2')
                ->assertDontSee('tailgater')
                ->assertDontSee('unauthorized person');
        }

        $this->actingAs($this->administrator)->get(route('admin.occupancy-logs'))
            ->assertOk()
            ->assertSee('Attendance vs Occupancy')
            ->assertSee('Mismatch')
            ->assertDontSee('Start Monitoring')
            ->assertDontSee('tailgater');
    }

    public function test_closed_session_uses_final_comparison_wording(): void
    {
        $this->recordAttendance($this->student, 'Present');
        $this->occupancy(1);
        $this->session->update(['status' => 'closed', 'closes_at' => now()]);

        $this->actingAs($this->instructor)->get(route('instructor.attendance-sessions.show', $this->session))
            ->assertOk()
            ->assertSee('Final Attendance')
            ->assertSee('Last Recorded Occupancy')
            ->assertSee('Final Difference')
            ->assertSee('Match');
    }

    private function createSession(): AttendanceSession
    {
        return AttendanceSession::create([
            'course_offering_id' => $this->offering->offering_id,
            'room_id' => $this->camera->room_id,
            'opened_by' => $this->instructor->user_id,
            'session_date' => today(),
            'opens_at' => now(),
            'status' => 'open',
        ]);
    }

    private function recordAttendance(User $student, string $status, ?AttendanceSession $session = null): void
    {
        AttendanceRecord::create([
            'session_id' => ($session ?? $this->session)->session_id,
            'user_id' => $student->user_id,
            'status_id' => AttendanceStatus::where('status_name', $status)->firstOrFail()->status_id,
            'check_in_at' => now(),
            'attendance_method' => AttendanceMethod::Manual,
        ]);
    }

    private function occupancy(int $resulting, ?AttendanceSession $session = null): void
    {
        OccupancyLog::create([
            'session_id' => ($session ?? $this->session)->session_id,
            'camera_id' => $this->camera->camera_id,
            'direction' => 'IN',
            'enter_count' => 1,
            'exit_count' => 0,
            'resulting_occupancy' => $resulting,
            'observed_at' => now(),
        ]);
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
