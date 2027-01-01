<?php

namespace App\Services\Occupancy;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\OccupancyIdentityLink;
use App\Models\OccupancyLog;
use App\Models\User;
use App\Models\VerificationLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PresenceReconciliationService
{
    /**
     * Camera B event IDs are unique per crossing, not person identities.
     * This read model never converts timing correlation into a confirmed identity.
     */
    public function state(AttendanceSession $session): array
    {
        $attendance = AttendanceRecord::query()
            ->with('user')
            ->where('session_id', $session->session_id)
            ->whereHas('status', fn ($q) => $q->whereRaw('LOWER(status_name) IN (?, ?)', ['present', 'late']))
            ->orderBy('attendance_id')
            ->get();

        $faceLogs = VerificationLog::query()
            ->where('session_id', $session->session_id)
            ->where('result', 'accepted')
            ->whereHas('type', fn ($q) => $q->where('type_name', 'Face'))
            ->orderByDesc('verification_id')
            ->get()
            ->unique('user_id')
            ->keyBy('user_id');

        $verified = $attendance->filter(fn ($a) => $faceLogs->has($a->user_id))->values();
        $links = OccupancyIdentityLink::query()
            ->with('occupancyLog')
            ->where('session_id', $session->session_id)
            ->orderBy('occupancy_log_id')
            ->get();
        $latestByUser = $links->keyBy('user_id');
        $events = OccupancyLog::query()
            ->with('entryEvidence')
            ->where('session_id', $session->session_id)
            ->whereIn('direction', ['IN', 'OUT'])
            ->orderByDesc('id')
            ->limit(60)
            ->get();
        $linkedEventIds = $links->pluck('occupancy_log_id')->all();

        $roster = $verified->map(function ($record) use ($latestByUser): array {
            $link = $latestByUser->get($record->user_id);
            return [
                'user_id' => $record->user_id,
                'student_name' => $record->user?->full_name ?? 'Removed student',
                'university_id' => $record->user?->university_id,
                'presence' => $link ? ($link->occupancyLog?->direction === 'IN' ? 'inside' : 'outside') : 'unresolved',
                'last_event_at' => $link?->occupancyLog?->observed_at?->toIso8601String(),
            ];
        })->values();

        $pending = $events->reject(fn ($event) => in_array($event->id, $linkedEventIds, true))
            ->map(function ($event) use ($verified, $latestByUser, $faceLogs): array {
                $candidates = $verified->filter(function ($attendance) use ($event, $latestByUser): bool {
                    $previous = $latestByUser->get($attendance->user_id)?->occupancyLog;
                    if ($previous && $previous->id >= $event->id) {
                        return false;
                    }
                    return $event->direction === 'IN'
                        ? ! $previous || $previous->direction === 'OUT'
                        : $previous && $previous->direction === 'IN';
                })->map(function ($attendance) use ($event, $faceLogs): array {
                    $verifiedAt = $faceLogs->get($attendance->user_id)?->verified_at;
                    $close = $event->direction === 'IN' && $verifiedAt
                        && $verifiedAt->betweenIncluded(
                            $event->observed_at->copy()->subSeconds((int) config('occupancy.presence_before_seconds', 30)),
                            $event->observed_at->copy()->addSeconds((int) config('occupancy.presence_after_seconds', 120))
                        );
                    return [
                        'user_id' => $attendance->user_id,
                        'student_name' => $attendance->user?->full_name ?? 'Removed student',
                        'university_id' => $attendance->user?->university_id,
                        'nearby_verification' => (bool) $close,
                        'camera_b_face_consistent' => $event->direction === 'IN'
                            && $event->entryEvidence?->recognized_user_id !== null
                            && (int) $event->entryEvidence->recognized_user_id === (int) $attendance->user_id,
                        'camera_b_face_conflict' => $event->direction === 'IN'
                            && $event->entryEvidence?->recognized_user_id !== null
                            && (int) $event->entryEvidence->recognized_user_id !== (int) $attendance->user_id,
                    ];
                })->values();

                return [
                    'occupancy_log_id' => $event->id,
                    'direction' => $event->direction,
                    'observed_at' => $event->observed_at?->toIso8601String(),
                    'candidates' => $candidates,
                    'association_status' => 'unresolved',
                ];
            })->values();

        return [
            'session_id' => $session->session_id,
            'verified_students' => $roster,
            'confirmed_inside' => $roster->where('presence', 'inside')->count(),
            'pending_crossings' => $pending,
            'confirmed_links' => $links->count(),
            'notice' => 'Camera B counts people but does not identify them. Only supervised identity links are confirmed.',
        ];
    }

    /**
     * The instructor attests to the actual person at the doorway.
     * Accepted face verification at Camera A is necessary but not itself a cross-camera match.
     */
    public function confirm(User $reviewer, int $sessionId, int $eventId, int $studentId): OccupancyIdentityLink
    {
        return DB::transaction(function () use ($reviewer, $sessionId, $eventId, $studentId): OccupancyIdentityLink {
            $session = AttendanceSession::query()->with('offering')->lockForUpdate()->findOrFail($sessionId);
            if (! $reviewer->isAdministrator() && $session->offering->instructor_id !== $reviewer->user_id) {
                abort(403, 'This session belongs to another instructor.');
            }
            if ($session->status !== 'open') {
                throw ValidationException::withMessages(['attendance_session_id' => 'Only open sessions may be reconciled.']);
            }

            $event = OccupancyLog::query()->where('session_id', $sessionId)
                ->whereIn('direction', ['IN', 'OUT'])->lockForUpdate()->findOrFail($eventId);
            if (OccupancyIdentityLink::query()->where('occupancy_log_id', $event->id)->exists()) {
                throw ValidationException::withMessages(['occupancy_log_id' => 'This crossing has already been associated.']);
            }

            $attendance = AttendanceRecord::query()->where('session_id', $sessionId)
                ->where('user_id', $studentId)
                ->whereHas('status', fn ($q) => $q->whereRaw('LOWER(status_name) IN (?, ?)', ['present', 'late']))
                ->first();
            $face = VerificationLog::query()->where('session_id', $sessionId)->where('user_id', $studentId)
                ->where('result', 'accepted')
                ->whereHas('type', fn ($q) => $q->where('type_name', 'Face'))
                ->orderByDesc('verification_id')->first();
            if (! $attendance || ! $face) {
                throw ValidationException::withMessages(['user_id' => 'The student must complete Camera A attendance and face verification.']);
            }

            $previous = OccupancyIdentityLink::query()
                ->with('occupancyLog')
                ->where('session_id', $sessionId)->where('user_id', $studentId)
                ->orderByDesc('occupancy_log_id')->first();
            if ($previous && $previous->occupancy_log_id >= $event->id) {
                throw ValidationException::withMessages(['occupancy_log_id' => 'Cannot associate an older crossing after a newer student event.']);
            }
            if ($event->direction === 'OUT' && (! $previous || $previous->occupancyLog?->direction !== 'IN')) {
                throw ValidationException::withMessages(['user_id' => 'Confirm this student entering before associating an exit.']);
            }
            if ($event->direction === 'IN' && $previous?->occupancyLog?->direction === 'IN') {
                throw ValidationException::withMessages(['user_id' => 'This student is already confirmed inside. Resolve the missing exit first.']);
            }

            return OccupancyIdentityLink::query()->create([
                'session_id' => $sessionId,
                'occupancy_log_id' => $event->id,
                'user_id' => $studentId,
                'attendance_id' => $attendance->attendance_id,
                'verification_id' => $face->verification_id,
                'reviewed_by' => $reviewer->user_id,
                'basis' => 'instructor_observation',
                'confirmed_at' => now(),
            ]);
        });
    }
}
