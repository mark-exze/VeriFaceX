<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceMethod;
use App\Enums\EnrollmentStatus;
use App\Enums\VerificationResult;
use App\Exceptions\AttendanceDuplicateRaceException;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Enrollment;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use App\Services\Biometrics\FacialVerificationResult;
use App\Services\Biometrics\FacialVerificationService;
use App\Services\Biometrics\VerificationEvidenceService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class MultiFactorAttendanceService
{
    public function __construct(
        private readonly PendingFaceVerificationStore $pendingStore,
        private readonly FacialVerificationService $facialVerification,
        private readonly VerificationEvidenceService $verificationEvidence,
        private readonly ScheduledAttendanceOccurrenceService $occurrences,
    ) {}

    /** @param array<int, array<int, mixed>> $liveDescriptors */
    public function confirm(User $instructor, string $pendingToken, array $liveDescriptors, array $faceSnapshots = [], array $liveness = []): BarcodeAttendanceResult
    {
        // Preserve the service's original single-descriptor contract for internal callers.
        if (isset($liveDescriptors[0]) && ! is_array($liveDescriptors[0])) {
            $liveDescriptors = [$liveDescriptors];
        }

        return $this->pendingStore->withLock($pendingToken, function () use ($instructor, $pendingToken, $liveDescriptors, $faceSnapshots, $liveness): BarcodeAttendanceResult {
            $state = $this->pendingStore->get($pendingToken);
            if (! $state) {
                $reason = $this->pendingStore->wasIssued($pendingToken)
                    ? 'pending_verification_expired'
                    : 'pending_verification_invalid';

                return BarcodeAttendanceResult::rejected($reason, 'The pending facial verification is invalid or expired.', 422);
            }

            if ((int) $state['instructor_user_id'] !== $instructor->user_id) {
                throw new AuthorizationException('This pending verification belongs to another Instructor.');
            }

            $challenge = $state['liveness_challenge'] ?? null;
            if (($challenge !== null || config('biometrics.attendance_liveness_enabled')) &&
                ! AttendanceLiveness::accepts($challenge, $liveness, count($liveDescriptors))) {
                $this->pendingStore->consume($pendingToken);

                return BarcodeAttendanceResult::rejected('liveness_required', 'A live face could not be confirmed. Present your face directly to Camera A and rescan.');
            }

            try {
                $result = DB::transaction(fn (): BarcodeAttendanceResult => $this->finalize($instructor, $state, $liveDescriptors, $faceSnapshots));
            } catch (AttendanceDuplicateRaceException $exception) {
                $result = $this->handleDuplicateRace($state, $exception->student);
            }

            $this->pendingStore->consume($pendingToken);

            return $result;
        });
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<int, array<int, mixed>>  $liveDescriptors
     */
    private function finalize(User $instructor, array $state, array $liveDescriptors, array $faceSnapshots): BarcodeAttendanceResult
    {
        if (($state['verification_mode'] ?? null) === 'off_schedule_access') {
            return $this->finalizeOffScheduleAccess($instructor, $state, $liveDescriptors, $faceSnapshots);
        }

        $session = AttendanceSession::with('offering')->lockForUpdate()->findOrFail((int) $state['session_id']);
        $this->assertPendingContext($instructor, $session, $state);
        $student = User::query()->lockForUpdate()->findOrFail((int) $state['student_user_id']);
        $deviceId = isset($state['device_id']) ? (int) $state['device_id'] : null;

        $scheduledOccurrence = (bool) ($state['scheduled_occurrence'] ?? false);
        if ($scheduledOccurrence) {
            $this->occurrences->synchronizeLifecycle($session);
        }

        if ($session->status !== 'open' || ($scheduledOccurrence && ! $this->occurrences->isWithinOccurrenceWindow($session))) {
            return $this->rejectAfterBarcode($session, $student, $deviceId, 'session_not_open', 'The attendance session is no longer open.');
        }
        if (! $student->role()->where('role_name', 'Student')->exists()) {
            return $this->rejectAfterBarcode($session, $student, $deviceId, 'non_student_account', 'The resolved account is no longer a Student.');
        }
        if ($student->status !== 'Active') {
            return $this->rejectAfterBarcode($session, $student, $deviceId, 'inactive_student', 'The Student account is inactive.');
        }

        $enrolled = Enrollment::where('offering_id', $session->course_offering_id)
            ->where('student_id', $student->user_id)
            ->where('status', EnrollmentStatus::Active->value)
            ->when($session->schedule_id, fn ($query, $scheduleId) => $query->where(
                fn ($assigned) => $assigned->whereNull('schedule_id')->orWhere('schedule_id', $scheduleId)
            ))
            ->exists();
        if (! $enrolled && ! ($state['guest_scan'] ?? false)) {
            return $this->rejectAfterBarcode($session, $student, $deviceId, 'not_enrolled', 'The Student is no longer actively enrolled.');
        }

        $existing = AttendanceRecord::where('session_id', $session->session_id)
            ->where('user_id', $student->user_id)
            ->first();
        if ($existing) {
            return $this->rejectAfterBarcode($session, $student, $deviceId, 'duplicate_attendance', 'Attendance has already been recorded for this Student.', 409, $existing->attendance_id);
        }

        $faceResult = $this->facialVerification->verifyBestCandidate($student, $liveDescriptors);
        if (! $faceResult->matched) {
            $reason = in_array($faceResult->reason, ['no_enrollment', 'incompatible_templates'], true)
                ? 'incompatible_templates'
                : ($faceResult->reason ?? 'face_mismatch');

            return $this->rejectAfterBarcode($session, $student, $deviceId, $reason, $this->faceFailureMessage($reason), faceResult: $faceResult, faceSnapshots: $faceSnapshots);
        }

        if (! $enrolled) {
            $metadata = ['guest_scan' => true, 'scanned_at' => $state['created_at']];
            $this->createVerificationLog($session, $student, $deviceId, 'Barcode', VerificationResult::Accepted, null, null, extraMetadata: $metadata);
            $this->createFaceVerificationLog($session, $student, $deviceId, VerificationResult::Accepted, null, null, $faceResult, $faceSnapshots, $metadata);

            return BarcodeAttendanceResult::accessVerified($student, $faceResult->candidateIndex, guestScan: true);
        }

        $scannedAt = CarbonImmutable::parse($state['created_at']);
        $statusName = $scheduledOccurrence
            ? $this->occurrences->attendanceStatusName($session, $scannedAt)
            : 'Present';
        $attendanceStatus = AttendanceStatus::resolveForRecording($statusName);
        $attendance = $this->createAttendance($session, $student, $attendanceStatus, $scannedAt);
        $this->createVerificationLog($session, $student, $deviceId, 'Barcode', VerificationResult::Accepted, null, $attendance->attendance_id);
        $this->createFaceVerificationLog($session, $student, $deviceId, VerificationResult::Accepted, null, $attendance->attendance_id, $faceResult, $faceSnapshots);

        return BarcodeAttendanceResult::accepted($attendance->load(['user', 'status']), $faceResult->candidateIndex);
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<int, array<int, mixed>>  $liveDescriptors
     */
    private function finalizeOffScheduleAccess(User $instructor, array $state, array $liveDescriptors, array $faceSnapshots): BarcodeAttendanceResult
    {
        if ((int) $state['instructor_user_id'] !== $instructor->user_id) {
            throw new AuthorizationException('The pending verification context is not authorized.');
        }

        $student = User::query()->lockForUpdate()->findOrFail((int) $state['student_user_id']);
        $deviceId = isset($state['device_id']) ? (int) $state['device_id'] : null;
        $roomId = isset($state['room_id']) ? (int) $state['room_id'] : null;
        if (! $student->role()->where('role_name', 'Student')->exists() || $student->status !== 'Active') {
            return $this->rejectOffScheduleAccess($student, $deviceId, $roomId, 'inactive_student', 'The Student account is no longer active.');
        }

        $faceResult = $this->facialVerification->verifyBestCandidate($student, $liveDescriptors);
        if (! $faceResult->matched) {
            $reason = in_array($faceResult->reason, ['no_enrollment', 'incompatible_templates'], true)
                ? 'incompatible_templates'
                : ($faceResult->reason ?? 'face_mismatch');

            return $this->rejectOffScheduleAccess($student, $deviceId, $roomId, $reason, $this->faceFailureMessage($reason), $faceResult, $faceSnapshots);
        }

        $roomMetadata = ['room_id' => $roomId, 'instructor_id' => $instructor->user_id];
        $this->createVerificationLog(null, $student, $deviceId, 'Barcode', VerificationResult::Accepted, null, null, extraMetadata: $roomMetadata);
        $this->createFaceVerificationLog(null, $student, $deviceId, VerificationResult::Accepted, null, null, $faceResult, $faceSnapshots, $roomMetadata);

        return BarcodeAttendanceResult::accessVerified($student, $faceResult->candidateIndex);
    }

    private function rejectOffScheduleAccess(User $student, ?int $deviceId, ?int $roomId, string $reason, string $message, ?FacialVerificationResult $faceResult = null, array $faceSnapshots = []): BarcodeAttendanceResult
    {
        $roomMetadata = ['room_id' => $roomId];
        $this->createVerificationLog(null, $student, $deviceId, 'Barcode', VerificationResult::Accepted, null, null, extraMetadata: $roomMetadata);
        $this->createFaceVerificationLog(null, $student, $deviceId, VerificationResult::Rejected, $reason, null, $faceResult, $faceSnapshots, $roomMetadata);

        return BarcodeAttendanceResult::rejected($reason, $message);
    }

    /** @param array<string, mixed> $state */
    private function assertPendingContext(User $instructor, AttendanceSession $session, array $state): void
    {
        if ((int) $state['course_offering_id'] !== $session->course_offering_id
            || (int) $state['instructor_user_id'] !== $instructor->user_id
            || (! $instructor->isAdministrator() && ! $session->offering()->where('instructor_id', $instructor->user_id)->exists())) {
            throw new AuthorizationException('The pending verification context is not authorized.');
        }
    }

    private function rejectAfterBarcode(
        AttendanceSession $session,
        User $student,
        ?int $deviceId,
        string $reason,
        string $message,
        int $status = 422,
        ?int $attendanceId = null,
        ?FacialVerificationResult $faceResult = null,
        array $faceSnapshots = [],
    ): BarcodeAttendanceResult {
        $this->createVerificationLog($session, $student, $deviceId, 'Barcode', VerificationResult::Accepted, null, $attendanceId);
        $this->createFaceVerificationLog($session, $student, $deviceId, VerificationResult::Rejected, $reason, $attendanceId, $faceResult, $faceSnapshots);

        return BarcodeAttendanceResult::rejected($reason, $message, $status);
    }

    /** @param array<string, mixed> $state */
    private function handleDuplicateRace(array $state, User $student): BarcodeAttendanceResult
    {
        $session = AttendanceSession::findOrFail((int) $state['session_id']);
        $existing = AttendanceRecord::where('session_id', $session->session_id)
            ->where('user_id', $student->user_id)
            ->first();

        return DB::transaction(fn (): BarcodeAttendanceResult => $this->rejectAfterBarcode(
            $session,
            $student,
            isset($state['device_id']) ? (int) $state['device_id'] : null,
            'duplicate_attendance',
            'Attendance has already been recorded for this Student.',
            409,
            $existing?->attendance_id,
        ));
    }

    private function createAttendance(AttendanceSession $session, User $student, AttendanceStatus $present, CarbonImmutable $scannedAt): AttendanceRecord
    {
        try {
            return AttendanceRecord::create([
                'session_id' => $session->session_id,
                'user_id' => $student->user_id,
                'status_id' => $present->status_id,
                'check_in_at' => $scannedAt->setTimezone(config('app.timezone')),
                'check_out_at' => null,
                'attendance_method' => AttendanceMethod::MultiVerification,
                'remarks' => null,
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            $this->throwAttendanceInsertViolation($exception, $student);
        }
    }

    private function throwAttendanceInsertViolation(UniqueConstraintViolationException $exception, User $student): never
    {
        if (! $this->isAttendanceDuplicateViolation($exception)) {
            throw $exception;
        }

        throw new AttendanceDuplicateRaceException($student, $exception);
    }

    private function isAttendanceDuplicateViolation(UniqueConstraintViolationException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'attendance_records_session_id_user_id_unique')
            || str_contains($message, 'unique constraint failed: attendance_records.session_id, attendance_records.user_id')
            || str_contains($message, 'unique constraint failed: attendance_records.user_id, attendance_records.session_id');
    }

    private function createVerificationLog(
        ?AttendanceSession $session,
        User $student,
        ?int $deviceId,
        string $typeName,
        VerificationResult $result,
        ?string $reason,
        ?int $attendanceId,
        ?FacialVerificationResult $faceResult = null,
        array $extraMetadata = [],
    ): VerificationLog {
        $metadata = array_filter(array_merge([
            'offering_id' => $session?->course_offering_id,
            'attendance_id' => $attendanceId,
            'model_version' => $faceResult?->modelVersion,
            'best_distance' => $faceResult?->bestDistance,
            'threshold' => $faceResult?->threshold,
        ], $extraMetadata), fn ($value) => $value !== null);

        return VerificationLog::create([
            'session_id' => $session?->session_id,
            'user_id' => $student->user_id,
            'device_id' => $deviceId,
            'verification_type_id' => VerificationType::where('type_name', $typeName)->firstOrFail()->verification_type_id,
            'result' => $result,
            'confidence_score' => null,
            'failure_reason' => $reason,
            'metadata' => $metadata,
            'verified_at' => now(),
        ]);
    }

    private function createFaceVerificationLog(
        ?AttendanceSession $session,
        User $student,
        ?int $deviceId,
        VerificationResult $result,
        ?string $reason,
        ?int $attendanceId,
        ?FacialVerificationResult $faceResult,
        array $faceSnapshots,
        array $extraMetadata = [],
    ): VerificationLog {
        $log = $this->createVerificationLog(
            $session,
            $student,
            $deviceId,
            'Face',
            $result,
            $reason,
            $attendanceId,
            $faceResult,
            $extraMetadata,
        );

        $candidateIndex = $faceResult?->candidateIndex;
        $snapshot = $candidateIndex !== null ? ($faceSnapshots[$candidateIndex] ?? null) : null;
        $this->verificationEvidence->storeFor($log, is_string($snapshot) ? $snapshot : null);

        return $log;
    }

    private function faceFailureMessage(string $reason): string
    {
        return match ($reason) {
            'face_mismatch' => 'The live face does not match the barcode-identified Student.',
            'incompatible_templates' => 'The Student has no compatible facial templates.',
            default => 'Facial verification was rejected.',
        };
    }
}
