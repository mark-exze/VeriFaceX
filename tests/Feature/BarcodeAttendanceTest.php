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
use App\Models\VerificationLog;
use App\Services\Attendance\MultiFactorAttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PDOException;
use ReflectionMethod;
use Tests\TestCase;

class BarcodeAttendanceTest extends TestCase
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
        $this->instructor = $this->userWithRole('Instructor');
        $this->student = $this->userWithRole('Student');
        $this->administrator = $this->userWithRole('Administrator');
        $this->offering = CourseOffering::where('instructor_id', $this->instructor->user_id)->firstOrFail();
        $room = Room::firstOrFail();
        $this->session = AttendanceSession::create(['course_offering_id' => $this->offering->offering_id, 'room_id' => $room->room_id, 'opened_by' => $this->instructor->user_id, 'session_date' => today(), 'opens_at' => now(), 'status' => 'open']);
        $this->barcode = BarcodeCredential::issueForUser($this->student)['token'];
        foreach (range(1, 3) as $_) {
            FaceEmbedding::forceCreate(['user_id' => $this->student->user_id, 'embedding_vector' => $this->descriptor(), 'model_version' => config('biometrics.phase_2a_model_version')]);
        }
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }

    private function scan(array $overrides = [])
    {
        return $this->postJson(route('api.attendance.barcode'), array_merge(['session_id' => $this->session->session_id, 'barcode' => $this->barcode], $overrides));
    }

    private function complete(array $overrides = [])
    {
        $pending = $this->scan($overrides)->assertOk()->assertJsonPath('result', 'face_required');

        return $this->postJson(route('api.attendance.face-confirmation'), ['pending_token' => $pending->json('pending_token'), 'descriptor' => $this->descriptor()]);
    }

    public function test_barcode_endpoint_requires_owning_instructor(): void
    {
        $this->scan()->assertUnauthorized();
        $this->actingAs($this->student)->scan()->assertForbidden();
        $this->actingAs($this->administrator)->scan()->assertOk();

        $otherInstructor = $this->createUser('OTHER-INSTRUCTOR', 'other.instructor@gmail.com', $this->instructor->role_id);
        $this->actingAs($otherInstructor)->scan()->assertForbidden();
        $this->actingAs($this->instructor)->scan()->assertOk()->assertJsonPath('result', 'face_required');
    }

    public function test_accepted_scan_creates_attendance_and_verification_log_without_spoofing(): void
    {
        $otherStudent = $this->createUser('SPOOFED-STUDENT', 'spoofed.student@gmail.com', $this->student->role_id);
        $this->actingAs($this->instructor)->scan(['user_id' => $otherStudent->user_id])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $response = $this->complete();

        $response->assertCreated()->assertJsonPath('success', true)->assertJsonPath('result', 'accepted')->assertJsonPath('attendance.user_id', $this->student->user_id)->assertJsonPath('attendance.status', 'Present');
        $attendance = AttendanceRecord::firstOrFail();
        $this->assertSame('multi_verification', $attendance->attendance_method->value);
        $this->assertSame($this->student->user_id, $attendance->user_id);
        $this->assertSame($this->instructor->user_id, $this->session->fresh()->opened_by);
        $logs = VerificationLog::where('result', 'accepted')->get();
        $this->assertCount(2, $logs);
        $this->assertTrue($logs->every(fn ($log) => $log->failure_reason === null));
        $this->assertTrue($logs->every(fn ($log) => $log->metadata['attendance_id'] === $attendance->attendance_id));
        $this->assertStringNotContainsString($this->barcode, $logs->pluck('metadata')->toJson());
        $this->assertFalse(AttendanceRecord::query()->where('remarks', 'like', '%'.$this->barcode.'%')->exists());
    }

    public function test_matching_face_recovers_missing_attendance_reference_status(): void
    {
        AttendanceStatus::query()->delete();
        $this->actingAs($this->instructor)->complete()->assertCreated()
            ->assertJsonPath('attendance.status', 'Present');
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseCount('attendance_statuses', 1);
        $this->assertSame(AttendanceStatus::resolveForRecording('Present')->getKey(), AttendanceStatus::resolveForRecording('Present')->getKey());
        $this->assertSame('Late', AttendanceStatus::resolveForRecording('Late')->status_name);
        $this->assertDatabaseCount('attendance_statuses', 2);
    }

    public function test_legacy_status_casing_preserves_existing_reference_record(): void
    {
        $status = AttendanceStatus::where('status_name', 'Present')->firstOrFail();
        $status->update(['status_name' => 'present']);
        $this->actingAs($this->instructor)->complete()->assertCreated();
        $this->assertDatabaseHas('attendance_records', ['status_id' => $status->getKey()]);
        $this->assertDatabaseCount('attendance_statuses', 3);
    }

    public function test_university_id_qr_or_barcode_identifies_the_enrolled_student(): void
    {
        $pending = $this->actingAs($this->instructor)->scan([
            'barcode' => '  '.$this->student->university_id.'  ',
        ]);

        $pending->assertOk()
            ->assertJsonPath('result', 'face_required')
            ->assertJsonPath('student.university_id', $this->student->university_id);

        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_invalid_and_inactive_credentials_are_rejected_and_logged(): void
    {
        $this->actingAs($this->instructor)->scan(['barcode' => 'unknown-secret-barcode'])->assertUnprocessable()->assertJsonPath('reason', 'invalid_barcode');
        $inactiveRaw = 'inactive-secret-barcode';
        BarcodeCredential::create(['user_id' => $this->student->user_id, 'barcode_value_hash' => BarcodeCredential::hashValue($inactiveRaw), 'is_active' => false, 'issued_at' => now(), 'revoked_at' => now()]);
        $this->scan(['barcode' => $inactiveRaw])->assertUnprocessable()->assertJsonPath('reason', 'inactive_credential');

        $this->assertDatabaseHas('verification_logs', ['failure_reason' => 'invalid_barcode', 'user_id' => null]);
        $this->assertDatabaseHas('verification_logs', ['failure_reason' => 'inactive_credential', 'user_id' => $this->student->user_id]);
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_inactive_student_and_non_student_are_rejected(): void
    {
        $this->student->update(['status' => 'Inactive']);
        $this->actingAs($this->instructor)->scan()->assertUnprocessable()->assertJsonPath('reason', 'inactive_student');

        $instructorBarcode = BarcodeCredential::issueForUser($this->instructor)['token'];
        $this->scan(['barcode' => $instructorBarcode])->assertUnprocessable()->assertJsonPath('reason', 'non_student_account');
        $this->assertDatabaseHas('verification_logs', ['failure_reason' => 'inactive_student']);
        $this->assertDatabaseHas('verification_logs', ['failure_reason' => 'non_student_account']);
    }

    public function test_closed_session_is_rejected_and_guest_scan_is_logged(): void
    {
        $this->session->update(['status' => 'closed', 'closes_at' => now()]);
        $this->actingAs($this->instructor)->scan()->assertUnprocessable()->assertJsonPath('reason', 'session_not_open');
        $this->session->update(['status' => 'open', 'closes_at' => null]);

        Enrollment::where('offering_id', $this->offering->offering_id)->where('student_id', $this->student->user_id)->delete();
        $this->complete()->assertCreated()->assertJsonPath('result', 'access_verified');
        $this->assertDatabaseCount('attendance_records', 0);
        $this->assertDatabaseHas('verification_logs', ['failure_reason' => 'session_not_open']);
        $this->assertDatabaseHas('verification_logs', ['session_id' => $this->session->session_id, 'result' => 'accepted']);
    }

    public function test_duplicate_scan_returns_conflict_and_creates_only_one_attendance(): void
    {
        $accepted = $this->actingAs($this->instructor)->complete()->assertCreated();
        $acceptedLogCount = VerificationLog::where('result', 'accepted')->count();
        $originalAttendance = AttendanceRecord::firstOrFail()->getRawOriginal();
        $duplicate = $this->scan()->assertConflict()->assertJsonPath('reason', 'duplicate_attendance');

        $this->assertSame(1, AttendanceRecord::where('session_id', $this->session->session_id)->where('user_id', $this->student->user_id)->count());
        $this->assertSame(1, VerificationLog::where('failure_reason', 'duplicate_attendance')->count());
        $this->assertSame($acceptedLogCount, VerificationLog::where('result', 'accepted')->count());
        $this->assertSame($originalAttendance, AttendanceRecord::firstOrFail()->getRawOriginal());
        $this->assertStringNotContainsString($this->barcode, $accepted->getContent());
        $this->assertStringNotContainsString($this->barcode, $duplicate->getContent());
        $this->assertStringNotContainsString($this->barcode, VerificationLog::query()->pluck('metadata')->toJson());
    }

    public function test_duplicate_race_path_preserves_student_and_queries_existing_record_by_session_and_user(): void
    {
        $this->actingAs($this->instructor)->complete()->assertCreated();
        $attendance = AttendanceRecord::firstOrFail();
        $acceptedLogCount = VerificationLog::where('result', 'accepted')->count();
        BarcodeCredential::where('user_id', $this->student->user_id)->delete();

        $service = app(MultiFactorAttendanceService::class);
        $createAttendance = new ReflectionMethod($service, 'createAttendance');

        try {
            $createAttendance->invoke($service, $this->session, $this->student, AttendanceStatus::where('status_name', 'Present')->firstOrFail(), CarbonImmutable::now());
            $this->fail('The duplicate insert did not raise the race exception.');
        } catch (AttendanceDuplicateRaceException $exception) {
            $this->assertSame($this->student->user_id, $exception->student->user_id);
        }

        $handleRace = new ReflectionMethod($service, 'handleDuplicateRace');
        $result = $handleRace->invoke($service, ['session_id' => $this->session->session_id, 'device_id' => null], $this->student);

        $this->assertSame(409, $result->httpStatus);
        $this->assertSame(1, AttendanceRecord::where('session_id', $this->session->session_id)->where('user_id', $this->student->user_id)->count());
        $this->assertSame($acceptedLogCount + 1, VerificationLog::where('result', 'accepted')->count());
        $duplicateLog = VerificationLog::where('failure_reason', 'duplicate_attendance')->sole();
        $this->assertSame($this->student->user_id, $duplicateLog->user_id);
        $this->assertSame($attendance->attendance_id, $duplicateLog->metadata['attendance_id']);
        $this->assertStringNotContainsString($this->barcode, $duplicateLog->metadata ? json_encode($duplicateLog->metadata) : '');
    }

    public function test_unrelated_unique_violation_is_rethrown_unchanged(): void
    {
        $previous = new PDOException("Duplicate entry for key 'barcode_credentials_barcode_value_hash_unique'", 23000);
        $exception = new UniqueConstraintViolationException('mysql', 'insert into `barcode_credentials` ...', [], $previous);
        $method = new ReflectionMethod(app(MultiFactorAttendanceService::class), 'throwAttendanceInsertViolation');

        try {
            $method->invoke(app(MultiFactorAttendanceService::class), $exception, $this->student);
            $this->fail('The unrelated unique violation was swallowed.');
        } catch (UniqueConstraintViolationException $caught) {
            $this->assertSame($exception, $caught);
        }
    }

    public function test_valid_device_is_logged_and_invalid_device_is_validation_error(): void
    {
        $device = Device::forceCreate(['device_name' => 'Scanner', 'room_id' => $this->session->room_id, 'status' => 'Active', 'installed_at' => now()]);
        $this->actingAs($this->instructor)->complete(['device_id' => $device->device_id])->assertCreated();
        $this->assertDatabaseHas('verification_logs', ['device_id' => $device->device_id, 'result' => 'accepted']);

        AttendanceRecord::query()->delete();
        $this->scan(['device_id' => 999999])->assertUnprocessable()->assertJsonValidationErrors('device_id');
    }

    public function test_session_page_shows_scanner_only_while_open_and_renders_recent_attendance(): void
    {
        $this->actingAs($this->instructor)->complete()->assertCreated();
        $this->actingAs(User::whereHas('role', fn ($query) => $query->where('role_name', 'Administrator'))->firstOrFail())->get(route('admin.teaching.attendance-sessions.monitor', $this->session))->assertOk()->assertSee('Student Barcode')->assertSee($this->student->university_id);

        $this->session->update(['status' => 'closed', 'closes_at' => now()]);
        $this->get(route('admin.teaching.attendance-sessions.monitor', $this->session))->assertOk()->assertDontSee('id="barcodeInput"', false)->assertSee($this->student->university_id);
    }

    private function createUser(string $universityId, string $email, int $roleId): User
    {
        return User::create(['university_id' => $universityId, 'email' => $email, 'password' => 'secret123', 'first_name' => 'Test', 'last_name' => 'User', 'role_id' => $roleId, 'status' => 'Active']);
    }

    private function descriptor(): array
    {
        return array_fill(0, 128, 0.01);
    }
}
