<?php

namespace App\Services\Students;

use App\Enums\VerificationResult;
use App\Models\AttendanceRecord;
use App\Models\EntryEvidence;
use App\Models\VerificationLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class StudentActivityTimelineService
{
    /** @return Collection<int, array<string, mixed>> */
    public function events(int $studentId, array $filters): Collection
    {
        $attendance = AttendanceRecord::query()
            ->where('user_id', $studentId)
            ->whereHas('session', fn (Builder $query) => $this->filterSession($query, $filters))
            ->with(['status', 'session.room', 'session.offering.course', 'session.offering.section'])
            ->get()
            ->map(fn (AttendanceRecord $record): array => $this->attendanceEvent($record));

        $verifications = VerificationLog::query()
            ->where('user_id', $studentId)
            ->whereNotNull('session_id')
            ->whereHas('session', fn (Builder $query) => $this->filterSession($query, $filters))
            ->with(['type', 'session.room', 'session.offering.course', 'session.offering.section'])
            ->get()
            ->map(fn (VerificationLog $log): array => $this->verificationEvent($log));

        $crossings = EntryEvidence::query()
            ->where(fn (Builder $query) => $query
                ->where('expected_user_id', $studentId)
                ->orWhere('recognized_user_id', $studentId))
            ->whereHas('occupancyLog.session', fn (Builder $query) => $this->filterSession($query, $filters))
            ->with([
                'occupancyLog.session.room',
                'occupancyLog.session.offering.course',
                'occupancyLog.session.offering.section',
            ])
            ->get()
            ->map(fn (EntryEvidence $evidence): array => $this->crossingEvent($evidence));

        $activity = $filters['activity'] ?? null;
        $status = mb_strtolower((string) ($filters['status'] ?? ''));
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        return $attendance
            ->concat($verifications)
            ->concat($crossings)
            ->when($activity, fn (Collection $events) => $events->where('kind', $activity))
            ->when($status !== '', fn (Collection $events) => $events->filter(
                fn (array $event): bool => $event['kind'] === 'attendance'
                    && mb_strtolower($event['result']) === $status
            ))
            ->when($search !== '', fn (Collection $events) => $events->filter(function (array $event) use ($search): bool {
                return str_contains(mb_strtolower(implode(' ', [
                    $event['title'],
                    $event['detail'],
                    $event['result'],
                    $event['course_code'],
                    $event['course_title'],
                    $event['section'],
                    $event['room'],
                ])), $search);
            }))
            ->sortByDesc('occurred_at')
            ->values();
    }

    private function filterSession(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['offering_id'] ?? null, fn (Builder $sessions, int|string $offeringId) => $sessions
                ->where('course_offering_id', (int) $offeringId))
            ->when($filters['date_from'] ?? null, fn (Builder $sessions, string $date) => $sessions
                ->whereDate('session_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $sessions, string $date) => $sessions
                ->whereDate('session_date', '<=', $date));
    }

    /** @return array<string, mixed> */
    private function attendanceEvent(AttendanceRecord $record): array
    {
        $status = Str::headline($record->status?->status_name ?? 'Recorded');
        $tone = match (mb_strtolower($status)) {
            'late' => 'warning',
            'absent' => 'danger',
            default => 'success',
        };

        return $this->event($record->session, [
            'id' => 'attendance-'.$record->attendance_id,
            'occurred_at' => $record->check_in_at ?? $record->created_at ?? $record->session->session_date->startOfDay(),
            'kind' => 'attendance',
            'kind_label' => 'Attendance',
            'icon' => 'ri-calendar-check-line',
            'tone' => $tone,
            'result' => $status,
            'title' => $status.' attendance recorded',
            'detail' => 'Recorded through '.Str::headline($record->attendance_method?->value ?? (string) $record->attendance_method).($record->remarks ? ' · '.$record->remarks : ''),
        ]);
    }

    /** @return array<string, mixed> */
    private function verificationEvent(VerificationLog $log): array
    {
        $type = mb_strtolower($log->type?->type_name ?? 'verification');
        $kind = in_array($type, ['barcode', 'face'], true) ? $type : 'verification';
        $result = $log->result instanceof VerificationResult ? $log->result->value : (string) $log->result;
        $accepted = $result === VerificationResult::Accepted->value;

        return $this->event($log->session, [
            'id' => 'verification-'.$log->verification_id,
            'occurred_at' => $log->verified_at ?? $log->created_at,
            'kind' => $kind,
            'kind_label' => $kind === 'barcode' ? 'Barcode Scan' : ($kind === 'face' ? 'Face Verification' : 'Verification'),
            'icon' => $kind === 'barcode' ? 'ri-barcode-line' : 'ri-user-smile-line',
            'tone' => $accepted ? 'success' : 'danger',
            'result' => Str::headline($result),
            'title' => Str::headline($kind).' verification '.($accepted ? 'accepted' : 'rejected'),
            'detail' => $log->failure_reason
                ? Str::headline($log->failure_reason)
                : 'Verification completed for the scheduled class.',
        ]);
    }

    /** @return array<string, mixed> */
    private function crossingEvent(EntryEvidence $evidence): array
    {
        $log = $evidence->occupancyLog;
        $entry = mb_strtoupper((string) $log->direction) === 'IN';
        $confirmed = in_array($evidence->status, ['confirmed', 'matched'], true);
        $status = Str::headline($evidence->status ?: 'Recorded');

        return $this->event($log->session, [
            'id' => 'crossing-'.$evidence->entry_evidence_id,
            'occurred_at' => $evidence->captured_at ?? $log->observed_at ?? $log->created_at,
            'kind' => $entry ? 'entry' : 'exit',
            'kind_label' => $entry ? 'Room Entry' : 'Room Exit',
            'icon' => $entry ? 'ri-login-box-line' : 'ri-logout-box-r-line',
            'tone' => $confirmed ? 'info' : 'warning',
            'result' => $status,
            'title' => $entry ? 'Room entry detected' : 'Room exit detected',
            'detail' => ($entry ? 'Entry' : 'Exit').' evidence was '.$status.'. Room count: '.($log->resulting_occupancy ?? 'not available').'.',
        ]);
    }

    /** @return array<string, mixed> */
    private function event($session, array $event): array
    {
        return $event + [
            'session_id' => $session->session_id,
            'session_date' => $session->session_date,
            'course_code' => $session->offering->course->course_code,
            'course_title' => $session->offering->course->course_title,
            'section' => $session->offering->section?->display_name ?? 'No section',
            'room' => $session->room?->room_name ?? 'No room',
        ];
    }
}
