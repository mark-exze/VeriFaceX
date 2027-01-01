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
use App\Services\Occupancy\OperationalAttentionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class OperationalAttentionPhaseFourBTest extends TestCase
{
    use RefreshDatabase;

    private User $administrator;

    private User $instructor;

    private User $student;

    private CourseOffering $offering;

    private Room $room;

    private Camera $camera;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-08-10 14:00:00');
        $this->administrator = $this->userWithRole('Administrator');
        $this->instructor = $this->userWithRole('Instructor');
        $this->student = $this->userWithRole('Student');
        $this->offering = CourseOffering::where('instructor_id', $this->instructor->user_id)->firstOrFail();
        $this->room = Room::where('room_name', 'ABCB 18')->firstOrFail();
        $this->camera = Camera::where('room_id', $this->room->room_id)->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_classifier_maps_existing_evidence_without_persisting_review_state(): void
    {
        $service = app(OperationalAttentionService::class);
        $session = $this->createSession('open');
        $closedSession = $this->createSession('closed', '2026-08-09');
        $base = ['attendance_count' => 1, 'occupancy_count' => 1, 'difference' => 0, 'status' => 'match', 'direction' => null, 'has_occupancy_data' => true];

        $this->assertSame('clear', $service->classify($session, $base, ['status' => 'clear'])['status']);
        $this->assertSame('pending', $service->classify($session, [...$base, 'difference' => 1, 'status' => 'mismatch', 'direction' => 'occupancy_higher'], ['status' => 'pending_correlation'])['status']);
        $this->assertSame('needs_review', $service->classify($session, [...$base, 'difference' => 1, 'status' => 'mismatch', 'direction' => 'occupancy_higher'], ['status' => 'possible_entry_anomaly'])['status']);
        $this->assertSame('needs_review', $service->classify($closedSession, [...$base, 'difference' => -1, 'status' => 'mismatch', 'direction' => 'attendance_higher'], ['status' => 'clear'])['status']);
        $this->assertSame('no_data', $service->classify($session, [...$base, 'occupancy_count' => null, 'difference' => null, 'status' => 'no_occupancy_data', 'has_occupancy_data' => false], ['status' => 'no_occupancy_data'])['status']);
        $this->assertDatabaseCount('system_logs', 0);
    }

    public function test_admin_attention_queue_is_authorized_and_supports_derived_filters(): void
    {
        $needsReview = $this->createSession('open');
        $this->occupancy($needsReview, 2, now()->subSeconds(20));
        $clear = $this->createSession('closed', '2026-08-09');
        $this->attendance($clear);
        $this->occupancy($clear, 1, now()->subMinute());
        $this->createSession('scheduled', '2026-08-08');

        $url = route('admin.operational-attention');
        $this->get($url)->assertRedirect();
        $this->actingAs($this->student)->get($url)->assertForbidden();
        $this->actingAs($this->instructor)->get($url)->assertForbidden();
        $this->actingAs($this->administrator)->get($url)->assertOk()->assertSee('Needs Review')->assertSee('Clear')->assertSee('No Data')->assertDontSee('Mark Reviewed')->assertDontSee('Acknowledge');

        $this->get(route('admin.operational-attention', ['attention_status' => 'needs_review', 'session_status' => 'open', 'course_id' => $this->offering->course_id, 'instructor_id' => $this->instructor->user_id, 'room_id' => $this->room->room_id, 'date_from' => '2026-08-10', 'date_to' => '2026-08-10']))
            ->assertOk()->assertViewHas('sessions', fn ($sessions) => $sessions->count() === 1 && $sessions->first()->is($needsReview));
    }

    public function test_instructor_session_detail_shows_attention_for_owned_session_only(): void
    {
        $session = $this->createSession('open');
        $this->occupancy($session, 2, now()->subSeconds(20));
        $this->actingAs($this->instructor)->get(route('instructor.attendance-sessions.show', $session))->assertOk()->assertSee('Attendance and occupancy review')->assertSee('Needs Review')->assertSee('no cause or identity is inferred');
        $other = $this->createUser('Instructor', 'ATTENTION-OTHER');
        $this->actingAs($other)->get(route('instructor.attendance-sessions.show', $session))->assertForbidden();
    }

    public function test_attention_page_uses_neutral_language_and_exposes_no_sensitive_data(): void
    {
        $this->createSession('open');
        $this->actingAs($this->administrator)->get(route('admin.operational-attention'))->assertOk()->assertSee('Operational Attention Review')->assertSee('does not persist acknowledgment or infer a cause')->assertDontSee('embedding_vector')->assertDontSee('barcode_value_hash')->assertDontSee('track_id')->assertDontSee('Unauthorized person');
    }

    private function createSession(string $status, string $date = '2026-08-10'): AttendanceSession
    {
        return AttendanceSession::create(['course_offering_id' => $this->offering->offering_id, 'room_id' => $this->room->room_id, 'opened_by' => $this->instructor->user_id, 'session_date' => $date, 'opens_at' => $date.' 08:00:00', 'closes_at' => in_array($status, ['closed', 'cancelled'], true) ? $date.' 09:00:00' : null, 'status' => $status]);
    }

    private function attendance(AttendanceSession $session): void
    {
        AttendanceRecord::create(['session_id' => $session->session_id, 'user_id' => $this->student->user_id, 'status_id' => AttendanceStatus::where('status_name', 'Present')->firstOrFail()->status_id, 'check_in_at' => $session->session_date->toDateString().' 08:05:00', 'attendance_method' => AttendanceMethod::MultiVerification]);
    }

    private function occupancy(AttendanceSession $session, int $resulting, Carbon $observedAt): void
    {
        OccupancyLog::create(['session_id' => $session->session_id, 'camera_id' => $this->camera->camera_id, 'direction' => 'IN', 'enter_count' => 1, 'exit_count' => 0, 'resulting_occupancy' => $resulting, 'observed_at' => $observedAt]);
    }

    private function createUser(string $role, string $id): User
    {
        return User::create(['university_id' => $id, 'email' => strtolower($id).'@gmail.com', 'password' => 'development-only-password', 'first_name' => $id, 'last_name' => 'User', 'role_id' => Role::where('role_name', $role)->firstOrFail()->role_id, 'status' => 'Active']);
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }
}
