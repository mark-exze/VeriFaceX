<?php

namespace App\Services\Attendance;

use App\Enums\EnrollmentStatus;
use App\Enums\VerificationResult;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\BarcodeCredential;
use App\Models\Device;
use App\Models\Enrollment;
use App\Models\Room;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use App\Services\Biometrics\FacialVerificationService;
use App\Services\Students\StudentDataSanitizer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class BarcodeAttendanceService
{
    public function __construct(
        private readonly PendingFaceVerificationStore $pendingStore,
        private readonly FacialVerificationService $facialVerification,
        private readonly ScheduledAttendanceOccurrenceService $occurrences,
    ) {}

    public function recordAtStation(User $instructor, Device $device, string $rawBarcodeValue): BarcodeAttendanceResult
    {
        if ($device->status !== 'Active') {
            return $this->rejectWithoutSession(null, $device->device_id, 'invalid_device', 'The monitoring device is inactive.', $device->room_id, $instructor->user_id);
        }

        return $this->recordAtRoom($instructor, $device->room, $rawBarcodeValue, $device->device_id);
    }

    public function recordAtRoom(User $instructor, Room $room, string $rawBarcodeValue, ?int $deviceId = null): BarcodeAttendanceResult
    {
        $mayMonitorRoom = $room->schedules()
            ->active()
            ->whereHas('offering', fn ($query) => $query->when(! $instructor->isAdministrator(), fn ($owned) => $owned->where('instructor_id', $instructor->user_id))->where('status', 'active'))
            ->exists();
        if (! $mayMonitorRoom) {
            throw new AuthorizationException('You are not authorized to monitor this room.');
        }

        [$student, $credential] = $this->resolveStudentIdentifier($rawBarcodeValue);
        if (! $student) {
            return $this->rejectWithoutSession(null, $deviceId, 'invalid_barcode', 'The barcode is invalid.', $room->room_id, $instructor->user_id);
        }

        if ($credential && (! $credential->is_active || $credential->revoked_at !== null)) {
            return $this->rejectWithoutSession($student, $deviceId, 'inactive_credential', 'The barcode credential is inactive.', $room->room_id, $instructor->user_id);
        }
        if ($student->role !== 'Student') {
            return $this->rejectWithoutSession($student, $deviceId, 'non_student_account', 'The barcode does not belong to a Student account.', $room->room_id, $instructor->user_id);
        }
        if ($student->status !== 'Active') {
            return $this->rejectWithoutSession($student, $deviceId, 'inactive_student', 'The Student account is inactive.', $room->room_id, $instructor->user_id);
        }

        $resolution = $this->occurrences->resolveForStudent($instructor, $student, $room);
        if ($resolution['status'] !== 'resolved') {
            if ($resolution['status'] === 'no_eligible_class') {
                if ($this->facialVerification->compatibleTemplateCount($student) === 0) {
                    return $this->rejectWithoutSession($student, $deviceId, 'face_not_enrolled', 'The Student has no compatible facial enrollment.', $room->room_id, $instructor->user_id);
                }

                $pending = $this->pendingStore->create([
                    'instructor_user_id' => $instructor->user_id,
                    'session_id' => null,
                    'student_user_id' => $student->user_id,
                    'course_offering_id' => null,
                    'device_id' => $deviceId,
                    'room_id' => $room->room_id,
                    'verification_mode' => 'off_schedule_access',
                    'created_at' => now()->toIso8601String(),
                ]);

                return BarcodeAttendanceResult::faceRequired($pending['token'], $student, $pending['expires_in'], $pending['liveness_challenge']);
            }

            $message = 'More than one eligible scheduled class was found. Attendance requires review.';

            return $this->rejectWithoutSession($student, $deviceId, $resolution['status'], $message, $room->room_id, $instructor->user_id);
        }

        return $this->record($instructor, $resolution['session'], $rawBarcodeValue, $deviceId, true);
    }

    public function record(User $instructor, AttendanceSession $session, string $rawBarcodeValue, ?int $deviceId = null, bool $scheduledOccurrence = false): BarcodeAttendanceResult
    {
        $this->assertOwnership($instructor, $session);

        return DB::transaction(function () use ($instructor, $session, $rawBarcodeValue, $deviceId, $scheduledOccurrence): BarcodeAttendanceResult {
            $lockedSession = AttendanceSession::with('offering')->lockForUpdate()->findOrFail($session->session_id);
            $this->assertOwnership($instructor, $lockedSession);

            if ($lockedSession->status !== 'open') {
                return $this->reject($lockedSession, null, $deviceId, 'session_not_open', 'The attendance session is not open.');
            }

            [$student, $credential] = $this->resolveStudentIdentifier($rawBarcodeValue, true);
            if (! $student) {
                return $this->reject($lockedSession, null, $deviceId, 'invalid_barcode', 'The barcode is invalid.');
            }

            if ($credential && (! $credential->is_active || $credential->revoked_at !== null)) {
                return $this->reject($lockedSession, $student, $deviceId, 'inactive_credential', 'The barcode credential is inactive.');
            }
            if ($student->role !== 'Student') {
                return $this->reject($lockedSession, $student, $deviceId, 'non_student_account', 'The barcode does not belong to a Student account.');
            }
            if ($student->status !== 'Active') {
                return $this->reject($lockedSession, $student, $deviceId, 'inactive_student', 'The Student account is inactive.');
            }

            $enrolled = Enrollment::where('offering_id', $lockedSession->course_offering_id)
                ->where('student_id', $student->user_id)
                ->where('status', EnrollmentStatus::Active->value)
                ->when($lockedSession->schedule_id, fn ($query, $scheduleId) => $query->where(
                    fn ($assigned) => $assigned->whereNull('schedule_id')->orWhere('schedule_id', $scheduleId)
                ))
                ->exists();
            $existing = AttendanceRecord::where('session_id', $lockedSession->session_id)
                ->where('user_id', $student->user_id)
                ->first();
            if ($existing) {
                return $this->reject($lockedSession, $student, $deviceId, 'duplicate_attendance', 'Attendance has already been recorded for this student.', 409, $existing->attendance_id);
            }

            if ($this->facialVerification->compatibleTemplateCount($student) === 0) {
                return $this->reject($lockedSession, $student, $deviceId, 'face_not_enrolled', 'The Student has no compatible facial enrollment.');
            }

            $pending = $this->pendingStore->create([
                'instructor_user_id' => $instructor->user_id,
                'session_id' => $lockedSession->session_id,
                'student_user_id' => $student->user_id,
                'course_offering_id' => $lockedSession->course_offering_id,
                'device_id' => $deviceId,
                'scheduled_occurrence' => $scheduledOccurrence,
                'guest_scan' => ! $enrolled,
                'created_at' => now()->toIso8601String(),
            ]);

            return BarcodeAttendanceResult::faceRequired($pending['token'], $student, $pending['expires_in'], $pending['liveness_challenge']);
        });
    }

    private function assertOwnership(User $instructor, AttendanceSession $session): void
    {
        if (! $session->offering()->when(! $instructor->isAdministrator(), fn ($owned) => $owned->where('instructor_id', $instructor->user_id))->exists()) {
            throw new AuthorizationException('You do not own this attendance session.');
        }
    }

    /**
     * Resolve either a separately issued barcode token or the exact University ID
     * encoded in a QR/code-128 symbol. Issued credentials take precedence so a
     * revoked credential cannot fall through to another identifier type.
     *
     * @return array{0: ?User, 1: ?BarcodeCredential}
     */
    private function resolveStudentIdentifier(string $rawValue, bool $lockForUpdate = false): array
    {
        $value = trim($rawValue);
        if ($value === '') {
            return [null, null];
        }

        $credentialQuery = BarcodeCredential::with('user')
            ->where('barcode_value_hash', BarcodeCredential::hashValue($value));

        if ($lockForUpdate) {
            $credentialQuery->lockForUpdate();
        }

        $credential = $credentialQuery->first();
        if ($credential) {
            return [$credential->user, $credential];
        }

        $universityId = StudentDataSanitizer::universityId($value);
        if (! StudentDataSanitizer::isValidUniversityId($universityId)) {
            return [null, null];
        }

        $studentQuery = User::query()->where('university_id', $universityId);
        if ($lockForUpdate) {
            $studentQuery->lockForUpdate();
        }

        return [$studentQuery->first(), null];
    }

    private function reject(AttendanceSession $session, ?User $user, ?int $deviceId, string $reason, string $message, int $status = 422, ?int $attendanceId = null): BarcodeAttendanceResult
    {
        VerificationLog::create([
            'session_id' => $session->session_id,
            'user_id' => $user?->user_id,
            'device_id' => $deviceId,
            'verification_type_id' => $this->barcodeType()->verification_type_id,
            'result' => VerificationResult::Rejected,
            'confidence_score' => null,
            'failure_reason' => $reason,
            'metadata' => array_filter(['offering_id' => $session->course_offering_id, 'attendance_id' => $attendanceId]),
            'verified_at' => now(),
        ]);

        return BarcodeAttendanceResult::rejected($reason, $message, $status);
    }

    private function barcodeType(): VerificationType
    {
        return VerificationType::where('type_name', 'Barcode')->firstOrFail();
    }

    private function rejectWithoutSession(?User $user, ?int $deviceId, string $reason, string $message, ?int $roomId = null, ?int $instructorId = null): BarcodeAttendanceResult
    {
        VerificationLog::create([
            'session_id' => null,
            'user_id' => $user?->user_id,
            'device_id' => $deviceId,
            'verification_type_id' => $this->barcodeType()->verification_type_id,
            'result' => VerificationResult::Rejected,
            'confidence_score' => null,
            'failure_reason' => $reason,
            'metadata' => array_filter(['room_id' => $roomId, 'instructor_id' => $instructorId]),
            'verified_at' => now(),
        ]);

        return BarcodeAttendanceResult::rejected($reason, $message, 422);
    }
}
