<?php

namespace App\Services\Hybrid;

use App\Enums\AttendanceMethod;
use App\Enums\VerificationResult;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Enrollment;
use App\Models\OccupancyLog;
use App\Models\VerificationLog;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class LabEventSource
{
    public int $ineligibleSessions = 0;

    public function events(): array
    {
        $this->ineligibleSessions = 0;
        $events = [];
        $sessions = AttendanceSession::whereIn('room_id', config('hybrid.local_room_ids'))
            ->where(fn ($q) => $q->whereHas('verificationLogs', fn ($q) => $q->where('verified_at', '>=', now()->subSeconds(config('hybrid.max_age'))))
                ->orWhereHas('occupancyLogs', fn ($q) => $q->where('observed_at', '>=', now()->subSeconds(config('hybrid.max_age')))))
            ->orderBy('session_id')->limit(201)->get();
        if ($sessions->count() > 200) {
            throw new \RuntimeException('Session discovery exceeds capacity; review required.');
        }
        foreach ($sessions as $session) {
            $localId = $session->session_id;
            try {
                $identity = app(SessionIdentity::class)->describe($session);
            } catch (HttpExceptionInterface|AuthorizationException $e) {
                $this->ineligibleSessions++;

                continue;
            }

            $verificationLogs = VerificationLog::with('user')->where('session_id', $localId)
                ->where('result', VerificationResult::Accepted->value)
                ->whereHas('type', fn ($q) => $q->where('type_name', 'Face'))
                ->where('verified_at', '>=', now()->subSeconds(config('hybrid.max_age')))->orderBy('verification_id')->limit(2001)->get();
            if ($verificationLogs->count() > 2000) {
                throw new \RuntimeException('Laboratory verification scan exceeds capacity; review required.');
            }
            foreach ($verificationLogs as $log) {
                // Only a committed multi-factor attendance record is eligible, never a supplied flag.
                $attendanceId = $log->metadata['attendance_id'] ?? null;
                $record = $attendanceId ? AttendanceRecord::find($attendanceId) : null;
                if (! $record || $record->session_id !== $session->session_id || $record->user_id !== $log->user_id
                    || $record->attendance_method !== AttendanceMethod::MultiVerification
                    || ! $log->user?->privacy_consent_at) {
                    continue;
                }
                $barcodeExists = VerificationLog::where('session_id', $localId)->where('user_id', $log->user_id)
                    ->where('result', VerificationResult::Accepted->value)
                    ->whereHas('type', fn ($q) => $q->where('type_name', 'Barcode'))
                    ->where('metadata->attendance_id', $attendanceId)->exists();
                if (! $barcodeExists) {
                    continue;
                }
                $barcode = VerificationLog::where('session_id', $localId)->where('user_id', $log->user_id)->where('metadata->attendance_id', $attendanceId)->whereHas('type', fn ($q) => $q->where('type_name', 'Barcode'))->where('result', 'accepted')->firstOrFail();
                $references = [];
                foreach (['Barcode' => $barcode, 'Face' => $log] as $type => $evidence) {
                    $references[$type] = ['event_id' => hash('sha256', config('hybrid.station_id').':verification:'.$evidence->verification_id), 'observed_at' => $evidence->verified_at->timestamp];
                }
                $attendanceEvent = $this->event('attendance', $log->verification_id, $identity, $log->verified_at->timestamp, ['university_id' => $log->user->university_id, 'verification_refs' => $references]);
                // Version the receipt identity: already accepted legacy payloads remain immutable.
                $attendanceEvent['event_id'] = hash('sha256', config('hybrid.station_id').':attendance-monitor-v2:'.$log->verification_id);
                $events[] = $attendanceEvent;
            }
            $attempts = VerificationLog::with(['user', 'type'])->where('session_id', $localId)->where('verified_at', '>=', now()->subSeconds(config('hybrid.max_age')))->orderBy('verification_id')->limit(2001)->get();
            if ($attempts->count() > 2000) {
                throw new \RuntimeException('Laboratory verification scan exceeds capacity; review required.');
            }
            foreach ($attempts as $attempt) {
                if (! in_array($attempt->type?->type_name, ['Barcode', 'Face'], true)) {
                    continue;
                }
                // Completed factors travel with the authoritative attendance event.
                if ($attempt->result === VerificationResult::Accepted && isset($attempt->metadata['attendance_id'])) {
                    continue;
                }
                $extra = ['verification_type' => $attempt->type->type_name, 'result' => $attempt->result->value];
                if ($attempt->user?->role === 'Student' && $attempt->user->status === 'Active' && $attempt->user->privacy_consent_at
                    && Enrollment::where('student_id', $attempt->user_id)->where('offering_id', $session->course_offering_id)->where('status', 'active')->when($session->schedule_id, fn ($q, $id) => $q->where(fn ($q) => $q->whereNull('schedule_id')->orWhere('schedule_id', $id)))->exists()) {
                    $extra['university_id'] = $attempt->user->university_id;
                }
                $events[] = $this->event('verification', $attempt->verification_id, $identity, $attempt->verified_at->timestamp, $extra);
            }
            foreach (OccupancyLog::where('session_id', $localId)->where('observed_at', '>=', now()->subSeconds(config('hybrid.max_age')))->orderBy('id')->limit(2001)->get() as $log) {
                $events[] = $this->event('occupancy', $log->id, $identity, $log->observed_at->timestamp, ['direction' => $log->direction]);
            }
            if (count($events) > config('hybrid.queue_limit')) {
                throw new \RuntimeException('Laboratory event batch exceeds queue capacity.');
            }
        }
        if (count($events) > config('hybrid.queue_limit')) {
            throw new \RuntimeException('Laboratory event batch exceeds queue capacity.');
        }
        usort($events, fn ($a, $b) => $a['observed_at'] <=> $b['observed_at']);

        return $events;
    }

    private function event(string $kind, int $id, array $identity, int $time, array $extra): array
    {
        return ['event_id' => hash('sha256', config('hybrid.station_id').':'.$kind.':'.$id), 'kind' => $kind, 'session_identity' => $identity, 'observed_at' => $time, ...$extra];
    }
}
