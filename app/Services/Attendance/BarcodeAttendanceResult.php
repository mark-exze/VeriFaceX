<?php

namespace App\Services\Attendance;

use App\Models\AttendanceRecord;
use App\Models\User;

final readonly class BarcodeAttendanceResult
{
    private function __construct(
        public bool $success,
        public string $result,
        public string $message,
        public int $httpStatus,
        public ?string $reason = null,
        public ?AttendanceRecord $attendance = null,
        public ?string $pendingToken = null,
        public ?User $student = null,
        public ?int $expiresIn = null,
        public ?int $matchedFaceIndex = null,
        public ?array $livenessChallenge = null,
    ) {}

    public static function accepted(AttendanceRecord $attendance, ?int $matchedFaceIndex = null): self
    {
        return new self(true, 'accepted', 'Attendance recorded.', 201, attendance: $attendance, matchedFaceIndex: $matchedFaceIndex);
    }

    public static function accessVerified(User $student, ?int $matchedFaceIndex = null, bool $guestScan = false): self
    {
        $message = $guestScan
            ? 'Scan recorded in the class activity report. Student is not enrolled.'
            : 'Identity verified. No class attendance was created because there is no eligible scheduled class.';

        return new self(true, 'access_verified', $message, 201, student: $student, matchedFaceIndex: $matchedFaceIndex);
    }

    public static function rejected(string $reason, string $message, int $httpStatus = 422): self
    {
        return new self(false, 'rejected', $message, $httpStatus, $reason);
    }

    public static function faceRequired(string $pendingToken, User $student, int $expiresIn, ?array $livenessChallenge = null): self
    {
        return new self(true, 'face_required', 'Barcode accepted. Facial verification is required.', 200, pendingToken: $pendingToken, student: $student, expiresIn: $expiresIn, livenessChallenge: $livenessChallenge);
    }

    public function toArray(): array
    {
        $payload = [
            'success' => $this->success,
            'result' => $this->result,
            'message' => $this->message,
        ];
        if ($this->reason !== null) {
            $payload['reason'] = $this->reason;
        }
        if ($this->attendance !== null) {
            $attendance = $this->attendance;
            $payload['attendance'] = [
                'attendance_id' => $attendance->attendance_id,
                'session_id' => $attendance->session_id,
                'user_id' => $attendance->user_id,
                'student_name' => $attendance->user->full_name,
                'university_id' => $attendance->user->university_id,
                'status' => $attendance->status->status_name,
                'check_in_at' => $attendance->check_in_at?->toIso8601String(),
            ];
        }
        if ($this->pendingToken !== null && $this->student !== null) {
            $payload['pending_token'] = $this->pendingToken;
            $payload['student'] = [
                'university_id' => $this->student->university_id,
                'name' => $this->student->full_name,
                'first_name' => $this->student->first_name,
            ];
            $payload['expires_in'] = $this->expiresIn;
            $payload['liveness_challenge'] = $this->livenessChallenge;
        }
        if ($this->result === 'access_verified' && $this->student !== null) {
            $payload['student'] = [
                'university_id' => $this->student->university_id,
                'name' => $this->student->full_name,
                'first_name' => $this->student->first_name,
            ];
        }
        if ($this->matchedFaceIndex !== null) {
            $payload['matched_face_index'] = $this->matchedFaceIndex;
        }

        return $payload;
    }
}
