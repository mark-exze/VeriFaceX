<?php

namespace Tests\Feature;

use App\Exceptions\AttendanceDuplicateRaceException;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\BarcodeCredential;
use App\Models\CourseOffering;
use App\Models\Device;
use App\Models\Enrollment;
use App\Models\FaceEmbedding;
use App\Models\Room;
use App\Models\User;
use App\Models\VerificationEvidence;
use App\Models\VerificationLog;
use App\Services\Attendance\MultiFactorAttendanceService;
use App\Services\Attendance\PendingFaceVerificationStore;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use PDOException;
use ReflectionMethod;
use Tests\TestCase;

class AttendancePhaseTwoCTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private User $administrator;

    private CourseOffering $offering;

    private AttendanceSession $session;

    private string $barcode;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cache::clear();
        $this->instructor = $this->userWithRole('Instructor');
        $this->student = $this->userWithRole('Student');
        $this->administrator = $this->userWithRole('Administrator');
        $this->offering = CourseOffering::where('instructor_id', $this->instructor->user_id)->firstOrFail();
        $this->session = AttendanceSession::create([
            'course_offering_id' => $this->offering->offering_id,
            'room_id' => Room::firstOrFail()->room_id,
            'opened_by' => $this->instructor->user_id,
            'session_date' => today(),
            'opens_at' => now(),
            'status' => 'open',
        ]);
        $this->barcode = BarcodeCredential::issueForUser($this->student)['token'];
        $this->storeTemplates($this->student, $this->descriptor());
    }

    public function test_administrator_can_complete_its_own_verification_context(): void
    {
        $token = $this->actingAs($this->administrator)->pendingToken();
        $this->confirm($token)->assertCreated();
        $this->assertDatabaseHas('attendance_records', ['user_id' => $this->student->user_id, 'session_id' => $this->session->session_id]);
    }

    public function test_liveness_required_before_attendance_and_token_is_consumed_on_failure(): void
    {
        config(['biometrics.attendance_liveness_enabled' => true]);
        $pending = $this->actingAs($this->instructor)->prepare()->assertOk();
        $challenge = $pending->json('liveness_challenge');
        $this->assertSame(['anti-spoof-mn3-v1'], $challenge);
        $token = $pending->json('pending_token');
        $this->confirm($token)->assertUnprocessable()->assertJsonPath('reason', 'liveness_required');
        $this->assertNull(app(PendingFaceVerificationStore::class)->get($token));
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_passive_liveness_allows_existing_identity_check(): void
    {
        config(['biometrics.attendance_liveness_enabled' => true]);
        $pending = $this->actingAs($this->instructor)->prepare()->assertOk();
        $evidence = ['model' => 'anti-spoof-mn3-v1', 'scores' => [0.98]];
        $this->postJson(route('api.attendance.face-confirmation'), [
            'pending_token' => $pending->json('pending_token'),
            'descriptor' => $this->descriptor(),
            'liveness' => $evidence,
        ])->assertCreated();
        $this->assertSame(1, AttendanceRecord::count());
    }

    public function test_passive_liveness_rejects_low_confidence_before_identity_check(): void
    {
        config(['biometrics.attendance_liveness_enabled' => true]);
        $pending = $this->actingAs($this->instructor)->prepare()->assertOk();
        $this->postJson(route('api.attendance.face-confirmation'), [
            'pending_token' => $pending->json('pending_token'),
            'descriptor' => $this->descriptor(),
            'liveness' => ['model' => 'anti-spoof-mn3-v1', 'scores' => [0.2]],
        ])->assertUnprocessable()->assertJsonPath('reason', 'liveness_required');
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_barcode_stage_returns_safe_pending_state_without_attendance(): void
    {
        $device = Device::forceCreate(['device_name' => 'Phase 2C Scanner', 'room_id' => $this->session->room_id, 'status' => 'Active', 'installed_at' => now()]);
        $response = $this->actingAs($this->instructor)->prepare(['device_id' => $device->device_id])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('result', 'face_required')
            ->assertJsonPath('student.university_id', $this->student->university_id)
            ->assertJsonPath('expires_in', 90);

        $token = $response->json('pending_token');
        $this->assertIsString($token);
        $this->assertSame(64, strlen($token));
        $this->assertNotSame($this->barcode, $token);
        $this->assertSame(0, AttendanceRecord::count());
        $this->assertSame(0, VerificationLog::count());

        $state = app(PendingFaceVerificationStore::class)->get($token);
        $this->assertSame($this->instructor->user_id, $state['instructor_user_id']);
        $this->assertSame($this->student->user_id, $state['student_user_id']);
        $this->assertSame($device->device_id, $state['device_id']);
        $serialized = json_encode($state, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($this->barcode, $serialized);
        $this->assertStringNotContainsString('descriptor', $serialized);
        $this->assertStringNotContainsString('embedding', $serialized);
    }

    public function test_endpoints_require_owning_instructor_and_pending_token_is_bound_to_instructor(): void
    {
        $this->prepare()->assertUnauthorized();
        $this->actingAs($this->student)->prepare()->assertForbidden();
        $this->actingAs($this->administrator)->prepare()->assertOk();

        $otherInstructor = User::create([
            'university_id' => 'PHASE2C-OTHER', 'email' => 'phase2c.other@gmail.com', 'password' => 'secret123',
            'first_name' => 'Other', 'last_name' => 'Instructor', 'role_id' => $this->instructor->role_id, 'status' => 'Active',
        ]);
        $this->actingAs($otherInstructor)->prepare()->assertForbidden();

        $token = $this->actingAs($this->instructor)->pendingToken();
        $this->actingAs($otherInstructor)->confirm($token)->assertForbidden();
        $this->actingAs($this->student)->confirm($token)->assertForbidden();
        $this->actingAs($this->administrator)->confirm($token)->assertForbidden();
        $this->actingAs($this->instructor)->confirm($token)->assertCreated();
    }

    public function test_barcode_stage_preserves_rejection_rules_and_requires_facial_enrollment(): void
    {
        $this->actingAs($this->instructor)->prepare(['barcode' => 'invalid-secret'])->assertUnprocessable()->assertJsonPath('reason', 'invalid_barcode');

        $inactiveRaw = 'inactive-phase2c-secret';
        BarcodeCredential::create(['user_id' => $this->student->user_id, 'barcode_value_hash' => BarcodeCredential::hashValue($inactiveRaw), 'is_active' => false, 'issued_at' => now(), 'revoked_at' => now()]);
        $this->prepare(['barcode' => $inactiveRaw])->assertUnprocessable()->assertJsonPath('reason', 'inactive_credential');

        $instructorBarcode = BarcodeCredential::issueForUser($this->instructor)['token'];
        $this->prepare(['barcode' => $instructorBarcode])->assertUnprocessable()->assertJsonPath('reason', 'non_student_account');

        $this->student->update(['status' => 'Inactive']);
        $this->prepare()->assertUnprocessable()->assertJsonPath('reason', 'inactive_student');
        $this->student->update(['status' => 'Active']);

        Enrollment::where('offering_id', $this->offering->offering_id)->where('student_id', $this->student->user_id)->update(['status' => 'dropped']);
        $this->prepare()->assertOk()->assertJsonPath('result', 'face_required');
        Enrollment::where('offering_id', $this->offering->offering_id)->where('student_id', $this->student->user_id)->update(['status' => 'active']);

        FaceEmbedding::where('user_id', $this->student->user_id)->delete();
        $this->prepare()->assertUnprocessable()->assertJsonPath('reason', 'face_not_enrolled');

        $this->session->update(['status' => 'closed', 'closes_at' => now()]);
        $this->prepare()->assertUnprocessable()->assertJsonPath('reason', 'session_not_open');
        $this->assertSame(0, AttendanceRecord::count());
        $this->assertSame(6, VerificationLog::where('result', 'rejected')->count());
    }

    public function test_matching_face_creates_multifactor_attendance_and_two_accepted_logs(): void
    {
        $device = Device::forceCreate(['device_name' => 'Combined Scanner', 'room_id' => $this->session->room_id, 'status' => 'Active', 'installed_at' => now()]);
        $token = $this->actingAs($this->instructor)->pendingToken(['device_id' => $device->device_id]);
        $response = $this->confirm($token)
            ->assertCreated()
            ->assertJsonPath('result', 'accepted')
            ->assertJsonPath('comparison.attendance_count', 1)
            ->assertJsonPath('comparison.status', 'no_occupancy_data')
            ->assertJsonPath('entry_indicator.status', 'no_occupancy_data');

        $attendance = AttendanceRecord::sole();
        $this->assertSame('Present', $attendance->status->status_name);
        $this->assertSame('multi_verification', $attendance->attendance_method->value);
        $this->assertSame($this->student->user_id, $attendance->user_id);
        $this->assertSame(2, VerificationLog::where('result', 'accepted')->count());
        $this->assertDatabaseHas('verification_logs', ['device_id' => $device->device_id, 'user_id' => $this->student->user_id, 'result' => 'accepted']);
        $this->assertNull(app(PendingFaceVerificationStore::class)->get($token));
        $this->confirm($token)->assertUnprocessable()->assertJsonPath('reason', 'pending_verification_invalid');
        $this->assertSame(1, AttendanceRecord::count());
        $this->assertStringNotContainsString((string) $this->descriptor()[0], $response->getContent());

        $this->actingAs($this->student)->get(route('student.dashboard'))->assertOk()->assertViewHas('attendanceSummary', fn ($summary) => $summary['Present'] === 1);
        $this->get(route('student.attendance.history'))->assertOk()->assertSee($this->offering->course->course_code)->assertSee('Present')->assertSee('Multi Verification');
    }

    public function test_multiple_detected_faces_select_the_candidate_matching_the_barcode_student(): void
    {
        $token = $this->actingAs($this->instructor)->pendingToken();
        $mismatch = array_fill(0, 128, 0.8);

        $this->postJson(route('api.attendance.face-confirmation'), [
            'pending_token' => $token,
            'descriptors' => [$mismatch, array_fill(0, 128, 0.7), array_fill(0, 128, 0.6), array_fill(0, 128, 0.5), $this->descriptor()],
        ])->assertCreated()
            ->assertJsonPath('result', 'accepted')
            ->assertJsonPath('matched_face_index', 4);

        $this->assertDatabaseHas('attendance_records', ['user_id' => $this->student->user_id]);
    }

    public function test_face_confirmation_stores_only_the_matched_live_face_as_private_evidence(): void
    {
        Storage::fake('local');
        $token = $this->actingAs($this->instructor)->pendingToken();

        $this->postJson(route('api.attendance.face-confirmation'), [
            'pending_token' => $token,
            'descriptors' => [array_fill(0, 128, 0.8), $this->descriptor()],
            'face_snapshots' => [$this->jpegDataUrl(), $this->jpegDataUrl()],
        ])->assertCreated()->assertJsonPath('matched_face_index', 1);

        $faceLog = VerificationLog::query()->whereHas('type', fn ($query) => $query->where('type_name', 'Face'))->sole();
        $evidence = VerificationEvidence::query()->sole();
        $this->assertSame($faceLog->verification_id, $evidence->verification_id);
        Storage::disk('local')->assertExists($evidence->snapshot_path);

        $this->actingAs($this->administrator)->get(route('admin.verification-activity'))
            ->assertOk()
            ->assertSee('View face')
            ->assertDontSee($evidence->snapshot_path);
        $this->get(route('admin.evidence.verifications.show', $evidence))
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->actingAs($this->instructor)->get(route('admin.evidence.verifications.show', $evidence))->assertForbidden();
    }

    public function test_face_mismatch_logs_barcode_accepted_and_face_rejected_without_attendance(): void
    {
        $token = $this->actingAs($this->instructor)->pendingToken();
        $this->confirm($token, $this->descriptor(0.25))
            ->assertUnprocessable()
            ->assertJsonPath('reason', 'face_mismatch');

        $this->assertSame(0, AttendanceRecord::count());
        $barcodeLog = VerificationLog::whereHas('type', fn ($query) => $query->where('type_name', 'Barcode'))->sole();
        $faceLog = VerificationLog::whereHas('type', fn ($query) => $query->where('type_name', 'Face'))->sole();
        $this->assertSame('accepted', $barcodeLog->result->value);
        $this->assertSame('rejected', $faceLog->result->value);
        $this->assertSame('face_mismatch', $faceLog->failure_reason);
        $this->assertNull(app(PendingFaceVerificationStore::class)->get($token));
        $this->confirm($token)->assertUnprocessable()->assertJsonPath('reason', 'pending_verification_invalid');
    }

    public function test_invalid_expired_and_spoofed_pending_requests_are_rejected(): void
    {
        $this->actingAs($this->instructor)->confirm(str_repeat('x', 64))->assertUnprocessable()->assertJsonPath('reason', 'pending_verification_invalid');
        $token = $this->pendingToken();
        $this->travel(91)->seconds();
        $this->confirm($token)->assertUnprocessable()->assertJsonPath('reason', 'pending_verification_expired');
        $this->travelBack();

        $token = $this->pendingToken();
        $this->postJson(route('api.attendance.face-confirmation'), [
            'pending_token' => $token,
            'descriptor' => $this->descriptor(),
            'student_id' => $this->administrator->user_id,
            'session_id' => 999999,
            'matched' => true,
            'threshold' => 99,
        ])->assertUnprocessable()->assertJsonValidationErrors(['student_id', 'session_id', 'matched', 'threshold']);
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_finalization_revalidates_session_student_enrollment_and_duplicate_state(): void
    {
        $this->actingAs($this->instructor);

        $token = $this->pendingToken();
        $this->session->update(['status' => 'closed', 'closes_at' => now()]);
        $this->confirm($token)->assertUnprocessable()->assertJsonPath('reason', 'session_not_open');
        $this->session->update(['status' => 'open', 'closes_at' => null]);

        $token = $this->pendingToken();
        $this->student->update(['status' => 'Inactive']);
        $this->confirm($token)->assertUnprocessable()->assertJsonPath('reason', 'inactive_student');
        $this->student->update(['status' => 'Active']);

        $token = $this->pendingToken();
        Enrollment::where('offering_id', $this->offering->offering_id)->where('student_id', $this->student->user_id)->update(['status' => 'dropped']);
        $this->confirm($token)->assertUnprocessable()->assertJsonPath('reason', 'not_enrolled');
        Enrollment::where('offering_id', $this->offering->offering_id)->where('student_id', $this->student->user_id)->update(['status' => 'active']);

        $token = $this->pendingToken();
        $this->createAttendanceDirectly();
        $this->confirm($token)->assertConflict()->assertJsonPath('reason', 'duplicate_attendance');
        $this->assertSame(1, AttendanceRecord::count());
    }

    public function test_two_pending_tokens_can_finalize_only_one_attendance(): void
    {
        $this->actingAs($this->instructor);
        $first = $this->pendingToken();
        $second = $this->pendingToken();

        $this->confirm($first)->assertCreated();
        $this->confirm($second)->assertConflict()->assertJsonPath('reason', 'duplicate_attendance');
        $this->assertSame(1, AttendanceRecord::count());
        $this->assertSame(3, VerificationLog::where('result', 'accepted')->count());
    }

    public function test_duplicate_insert_classification_remains_narrow(): void
    {
        $service = app(MultiFactorAttendanceService::class);
        $method = new ReflectionMethod($service, 'throwAttendanceInsertViolation');
        $previous = new PDOException("Duplicate entry for key 'barcode_credentials_barcode_value_hash_unique'", 23000);
        $unrelated = new UniqueConstraintViolationException('mysql', 'insert into `barcode_credentials` ...', [], $previous);

        try {
            $method->invoke($service, $unrelated, $this->student);
            $this->fail('The unrelated unique violation was swallowed.');
        } catch (UniqueConstraintViolationException $caught) {
            $this->assertSame($unrelated, $caught);
        }

        $this->createAttendanceDirectly();
        $create = new ReflectionMethod($service, 'createAttendance');
        $this->expectException(AttendanceDuplicateRaceException::class);
        $create->invoke($service, $this->session, $this->student, AttendanceStatus::where('status_name', 'Present')->firstOrFail(), CarbonImmutable::now());
    }

    public function test_session_page_exposes_barcode_first_face_confirmation_ui_only_while_open(): void
    {
        $response = $this->actingAs(User::whereHas('role', fn ($query) => $query->where('role_name', 'Administrator'))->firstOrFail())->get(route('admin.teaching.attendance-sessions.monitor', $this->session));
        $response->assertOk()
            ->assertSee('Identify Student')
            ->assertSee('Confirm Identified Student')
            ->assertSee('id="attendanceFaceVideo"', false)
            ->assertSee(config('biometrics.model_path'), false)
            ->assertDontSee('embedding_vector');

        $this->session->update(['status' => 'closed', 'closes_at' => now()]);
        $this->get(route('admin.teaching.attendance-sessions.monitor', $this->session))
            ->assertOk()
            ->assertDontSee('id="barcodeInput"', false)
            ->assertDontSee('id="attendanceFaceVideo"', false);
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }

    private function prepare(array $overrides = [])
    {
        return $this->postJson(route('api.attendance.barcode'), array_merge([
            'session_id' => $this->session->session_id,
            'barcode' => $this->barcode,
        ], $overrides));
    }

    private function pendingToken(array $overrides = []): string
    {
        return $this->prepare($overrides)->assertOk()->assertJsonPath('result', 'face_required')->json('pending_token');
    }

    private function confirm(string $token, ?array $descriptor = null)
    {
        return $this->postJson(route('api.attendance.face-confirmation'), [
            'pending_token' => $token,
            'descriptor' => $descriptor ?? $this->descriptor(),
        ]);
    }

    /** @return array<int, float> */
    private function descriptor(float $value = 0.01): array
    {
        return array_fill(0, 128, $value);
    }

    private function storeTemplates(User $student, array $descriptor): void
    {
        foreach (range(1, 3) as $_) {
            FaceEmbedding::forceCreate([
                'user_id' => $student->user_id,
                'embedding_vector' => $descriptor,
                'model_version' => config('biometrics.phase_2a_model_version'),
            ]);
        }
    }

    private function jpegDataUrl(): string
    {
        return 'data:image/jpeg;base64,'.base64_encode(base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9oADAMBAAIAAwAAABAf/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPxB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPxB//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxB//9k=', true));
    }

    private function createAttendanceDirectly(): AttendanceRecord
    {
        return AttendanceRecord::create([
            'session_id' => $this->session->session_id,
            'user_id' => $this->student->user_id,
            'status_id' => AttendanceStatus::where('status_name', 'Present')->firstOrFail()->status_id,
            'check_in_at' => now(),
            'attendance_method' => 'multi_verification',
        ]);
    }
}
