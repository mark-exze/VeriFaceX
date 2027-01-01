<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\EntryEvidence;
use App\Models\OccupancyIdentityLink;
use App\Models\Role;
use App\Models\Room;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdentityLinkedOccupancyTest extends TestCase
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
        $this->instructor = User::whereHas('role', fn ($q) => $q->where('role_name', 'Instructor'))->firstOrFail();
        $this->student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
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

    public function test_entry_first_is_pending_until_later_scan_and_instructor_confirmation(): void
    {
        $eventId = $this->crossing('IN');
        $this->actingAs($this->instructor)->getJson($this->presenceUrl())
            ->assertOk()
            ->assertJsonPath('pending_crossings.0.occupancy_log_id', $eventId)
            ->assertJsonPath('confirmed_inside', 0);

        $this->travel(25)->seconds();
        $this->verifyStudent($this->student);

        $this->getJson($this->presenceUrl())
            ->assertOk()
            ->assertJsonPath('verified_students.0.presence', 'unresolved')
            ->assertJsonPath('pending_crossings.0.candidates.0.user_id', $this->student->user_id)
            ->assertJsonPath('pending_crossings.0.candidates.0.nearby_verification', true)
            ->assertJsonPath('confirmed_inside', 0);
        $this->assertDatabaseCount('occupancy_identity_links', 0);

        $this->confirm($eventId)->assertCreated()->assertJsonPath('status', 'confirmed_by_instructor');
        $this->getJson($this->presenceUrl())
            ->assertOk()->assertJsonPath('confirmed_inside', 1)
            ->assertJsonPath('verified_students.0.presence', 'inside')
            ->assertJsonCount(0, 'pending_crossings');
        $this->assertDatabaseHas('occupancy_identity_links', [
            'occupancy_log_id' => $eventId,
            'user_id' => $this->student->user_id,
            'reviewed_by' => $this->instructor->user_id,
        ]);
        $this->assertDatabaseCount('attendance_records', 1);
    }

    public function test_camera_b_face_evidence_can_support_or_conflict_with_a_later_verified_scan(): void
    {
        $entry = $this->crossing('IN');
        EntryEvidence::query()->create([
            'occupancy_log_id' => $entry,
            'recognized_user_id' => $this->student->user_id,
            'status' => 'recognized_unverified',
            'capture_status' => 'captured',
            'face_count' => 1,
            'captured_at' => now(),
        ]);
        $this->travel(15)->seconds();
        $this->verifyStudent($this->student);
        $this->getJson($this->presenceUrl())
            ->assertOk()
            ->assertJsonPath('pending_crossings.0.candidates.0.camera_b_face_consistent', true)
            ->assertJsonPath('pending_crossings.0.candidates.0.camera_b_face_conflict', false)
            ->assertJsonPath('confirmed_inside', 0);

        EntryEvidence::where('occupancy_log_id', $entry)->update(['recognized_user_id' => $this->instructor->user_id]);
        $this->getJson($this->presenceUrl())
            ->assertOk()
            ->assertJsonPath('pending_crossings.0.candidates.0.camera_b_face_consistent', false)
            ->assertJsonPath('pending_crossings.0.candidates.0.camera_b_face_conflict', true);
        $this->assertDatabaseCount('occupancy_identity_links', 0);
    }

    public function test_scan_before_entry_can_be_associated_without_inferred_confirmation(): void
    {
        $this->verifyStudent($this->student);
        $this->travel(10)->seconds();
        $eventId = $this->crossing('IN');
        $this->getJson($this->presenceUrl())
            ->assertOk()->assertJsonPath('pending_crossings.0.candidates.0.nearby_verification', true)
            ->assertJsonPath('confirmed_inside', 0);
        $this->confirm($eventId)->assertCreated();
    }

    public function test_two_entries_are_not_auto_assigned_by_scan_order(): void
    {
        $first = $this->crossing('IN');
        $second = $this->crossing('IN');
        $this->verifyStudent($this->student);

        $this->getJson($this->presenceUrl())
            ->assertOk()->assertJsonCount(2, 'pending_crossings')
            ->assertJsonPath('confirmed_inside', 0);
        $this->assertDatabaseCount('occupancy_identity_links', 0);
        $this->confirm($second)->assertCreated();
        $this->confirm($first)->assertUnprocessable()->assertJsonValidationErrors('occupancy_log_id');
        $this->assertDatabaseCount('occupancy_identity_links', 1);
    }

    public function test_exit_requires_prior_confirmed_entry_and_reentry_does_not_duplicate_attendance(): void
    {
        $this->verifyStudent($this->student);
        $out = $this->crossing('OUT');
        $this->confirm($out)->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $in = $this->crossing('IN');
        $this->confirm($in)->assertCreated();
        $this->confirm($in)->assertUnprocessable()->assertJsonValidationErrors('occupancy_log_id');
        $secondIn = $this->crossing('IN');
        $this->confirm($secondIn)->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $exit = $this->crossing('OUT');
        $this->confirm($exit)->assertCreated();
        $this->getJson($this->presenceUrl())->assertJsonPath('verified_students.0.presence', 'outside');
        $return = $this->crossing('IN');
        $this->confirm($return)->assertCreated();
        $this->getJson($this->presenceUrl())->assertJsonPath('verified_students.0.presence', 'inside');
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseCount('occupancy_identity_links', 3);
    }

    public function test_reconciliation_requires_facial_verification_and_enforced_authorization(): void
    {
        $eventId = $this->crossing('IN');
        $this->confirm($eventId)->assertUnprocessable()->assertJsonValidationErrors('user_id');

        $other = User::create([
            'university_id' => 'PRESENCE-OTHER',
            'email' => 'presence.other@example.com',
            'password' => 'development-only-password',
            'first_name' => 'Other',
            'last_name' => 'Instructor',
            'role_id' => Role::where('role_name', 'Instructor')->firstOrFail()->role_id,
            'status' => 'Active',
        ]);
        $this->actingAs($other)->getJson($this->presenceUrl())->assertForbidden();
        $this->confirm($eventId)->assertForbidden();

        $this->actingAs($this->student)->getJson($this->presenceUrl())->assertForbidden();
        $this->confirm($eventId)->assertForbidden();

        $this->actingAs($this->instructor);
        $this->verifyStudent($this->student);
        $this->session->update(['status' => 'closed', 'closes_at' => now()]);
        $this->confirm($eventId)->assertUnprocessable()->assertJsonValidationErrors('attendance_session_id');
        $this->assertDatabaseCount('occupancy_identity_links', 0);
    }

    private function verifyStudent(User $student): void
    {
        AttendanceRecord::create([
            'session_id' => $this->session->session_id,
            'user_id' => $student->user_id,
            'status_id' => AttendanceStatus::resolveForRecording('Present')->status_id,
            'check_in_at' => now(),
            'attendance_method' => 'multi_verification',
        ]);
        VerificationLog::create([
            'session_id' => $this->session->session_id,
            'user_id' => $student->user_id,
            'verification_type_id' => VerificationType::where('type_name', 'Face')->firstOrFail()->verification_type_id,
            'result' => 'accepted',
            'verified_at' => now(),
        ]);
    }

    private function crossing(string $direction): int
    {
        return (int) $this->actingAs($this->instructor)
            ->postJson(route('api.occupancy.events.store'), [
                'attendance_session_id' => $this->session->session_id,
                'camera_id' => $this->camera->camera_id,
                'direction' => $direction,
            ])->assertCreated()->json('occupancy_log_id');
    }

    private function confirm(int $eventId)
    {
        return $this->postJson(route('api.occupancy.identity-links.store'), [
            'attendance_session_id' => $this->session->session_id,
            'occupancy_log_id' => $eventId,
            'user_id' => $this->student->user_id,
        ]);
    }

    private function presenceUrl(): string
    {
        return route('api.occupancy.sessions.presence', $this->session);
    }
}
