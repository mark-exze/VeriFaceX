<?php

namespace App\Services\Reporting;

use App\Enums\VerificationResult;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\OccupancyLog;
use App\Models\VerificationLog;
use App\Services\Occupancy\AttendanceOccupancyComparisonService;
use App\Services\Occupancy\EntryAnomalyIndicatorService;
use App\Services\Occupancy\OperationalAttentionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class InstructorScheduleActivityReportService
{
    public function __construct(
        private readonly AttendanceOccupancyComparisonService $comparisons,
        private readonly EntryAnomalyIndicatorService $entryIndicators,
        private readonly OperationalAttentionService $attention,
    ) {}

    public function events(?int $instructorId, array $filters): Collection
    {
        $sessions = $this->sessions($instructorId, $filters)
            ->with([
                'offering.course',
                'offering.section',
                'room',
                'attendanceRecords.user',
                'attendanceRecords.status',
                'verificationLogs.user',
                'verificationLogs.type',
                'occupancyLogs.camera',
                'occupancyLogs.entryEvidence.expectedUser',
                'occupancyLogs.entryEvidence.recognizedUser',
            ])
            ->get();

        $events = $sessions->flatMap(fn (AttendanceSession $session) => $this->sessionEvents($session));
        if ($sessions->isNotEmpty()) {
            $comparisons = $this->comparisons->compareManyFromLatestOccupancy($sessions);
            $indicators = $this->entryIndicators->indicateMany($sessions, $comparisons);
            $attention = $this->attention->classifyMany($sessions, $comparisons, $indicators);
            $events = $events->concat($sessions->map(
                fn (AttendanceSession $session) => $this->attentionEvent($session, $attention->get($session->session_id))
            )->filter());
        }

        $activities = (array) ($filters['activity'] ?? []);
        $levels = (array) ($filters['level'] ?? []);
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        return $events
            ->when($activities, fn (Collection $items) => $items->filter(
                fn (array $event) => in_array($event['kind'], $activities, true)
                    || (in_array('alert', $activities, true) && $event['level'] === 'alert')
            ))
            ->when($levels, fn (Collection $items) => $items->whereIn('level', $levels))
            ->when($search !== '', fn (Collection $items) => $items->filter(function (array $event) use ($search): bool {
                return str_contains(mb_strtolower(implode(' ', [
                    $event['title'],
                    $event['detail'],
                    $event['result'],
                    $event['student_id'],
                    $event['student_name'],
                    $event['course_code'],
                    $event['section'],
                    $event['room'],
                ])), $search);
            }))
            ->sortByDesc('occurred_at')
            ->values();
    }

    public function attendanceSummary(?int $instructorId, array $filters): Collection
    {
        $sessions = $this->sessions($instructorId, $filters)
            ->with(['offering.course', 'offering.section', 'attendanceRecords.user', 'attendanceRecords.status'])->get();
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));

        return $sessions->flatMap(fn (AttendanceSession $session) => $session->attendanceRecords->map(fn (AttendanceRecord $record) => [
            'offering_id' => $session->course_offering_id,
            'user_id' => $record->user_id,
            'session_id' => $session->session_id,
            'student_id' => $record->user?->university_id ?? 'Unavailable',
            'student' => $record->user?->name_with_middle_initial ?? 'Unavailable',
            'academic_year' => $session->offering->academic_year,
            'semester' => $session->offering->semester,
            'course' => $session->offering->course->course_code,
            'section' => $session->offering->section?->display_name ?? 'No section',
            'status' => ucfirst(mb_strtolower($record->status?->status_name ?? 'Unknown')),
        ]))->filter(fn (array $row) => $search === '' || str_contains(mb_strtolower(implode(' ', [$row['student_id'], $row['student'], $row['course'], $row['section']])), $search))
            ->groupBy(fn (array $row) => $row['offering_id'].'-'.$row['user_id'])
            ->map(function (Collection $rows): array {
                $counts = $rows->unique('session_id')->countBy('status');

                return collect($rows->first())->except(['status', 'session_id'])->all() + [
                    'present' => $counts->get('Present', 0),
                    'late' => $counts->get('Late', 0),
                    'absent' => $counts->get('Absent', 0),
                    'recorded' => $counts->sum(),
                ];
            })->sortBy(function (array $row) use ($filters): string {
                return match ($filters['sort'] ?? 'student') {
                    'term' => $row['academic_year'].' '.$row['semester'].' '.$row['course'].' '.$row['student'],
                    'course' => $row['course'].' '.$row['section'].' '.$row['academic_year'].' '.$row['semester'].' '.$row['student'],
                    default => $row['student'].' '.$row['student_id'].' '.$row['academic_year'].' '.$row['semester'].' '.$row['course'],
                };
            }, SORT_NATURAL | SORT_FLAG_CASE, ($filters['direction'] ?? 'asc') === 'desc')->values();
    }

    public function attendanceDetails(?int $instructorId, int $offering, int $student, array $filters): LengthAwarePaginator
    {
        return AttendanceRecord::query()->where('user_id', $student)
            ->whereIn('session_id', $this->sessions($instructorId, $filters)->where('course_offering_id', $offering)->select('session_id'))
            ->with(['status', 'session.room'])
            ->orderByDesc(AttendanceSession::select('session_date')->whereColumn('attendance_sessions.session_id', 'attendance_records.session_id')->limit(1))
            ->orderByDesc('attendance_id')->paginate(50);
    }

    private function sessions(?int $instructorId, array $filters): Builder
    {
        $cutoff = now(config('attendance.schedule_timezone'))->startOfDay()->subMonthsNoOverflow((int) config('attendance.report_retention_months', 6))->toDateString();
        $retention = $filters['retention'] ?? 'recent';

        return AttendanceSession::query()
            ->when($instructorId !== null, fn (Builder $query) => $query->whereHas('offering', fn (Builder $offering) => $offering->where('instructor_id', $instructorId)))
            ->when($filters['offering_ids'] ?? null, fn (Builder $query, array $ids) => $query->whereIn('course_offering_id', $ids))
            ->whereHas('offering', function (Builder $query) use ($filters): void {
                foreach (['academic_year', 'semester', 'course_id', 'section_id'] as $field) {
                    if (filled($filters[$field] ?? null)) {
                        $query->where($field, $filters[$field]);
                    }
                }
            })
            ->when($retention === 'recent', fn (Builder $query) => $query->whereDate('session_date', '>=', $cutoff))
            ->when($retention === 'archive', fn (Builder $query) => $query->whereDate('session_date', '<', $cutoff))
            ->when($filters['date_from'] ?? null, fn (Builder $query, string $date) => $query->whereDate('session_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn (Builder $query, string $date) => $query->whereDate('session_date', '<=', $date));
    }

    private function sessionEvents(AttendanceSession $session): Collection
    {
        return collect()
            ->concat($session->verificationLogs->map(fn (VerificationLog $log) => $this->verificationEvent($session, $log)))
            ->concat($session->attendanceRecords->map(fn (AttendanceRecord $record) => $this->attendanceEvent($session, $record)))
            ->concat($session->occupancyLogs->map(fn (OccupancyLog $log) => $this->occupancyEvent($session, $log)));
    }

    private function verificationEvent(AttendanceSession $session, VerificationLog $log): array
    {
        $type = mb_strtolower($log->type?->type_name ?? 'Verification');
        $kind = in_array($type, ['barcode', 'face'], true) ? $type : 'verification';
        $result = $log->result instanceof VerificationResult ? $log->result->value : (string) $log->result;
        $accepted = $result === VerificationResult::Accepted->value;
        $guestScan = $accepted && ($log->metadata['guest_scan'] ?? false);

        return $this->event($session, [
            'id' => 'verification-'.$log->verification_id,
            'occurred_at' => $guestScan ? CarbonImmutable::parse($log->metadata['scanned_at']) : $log->verified_at,
            'kind' => $kind,
            'kind_label' => Str::headline($kind),
            'icon' => $kind === 'barcode' ? 'ri-barcode-line' : 'ri-user-smile-line',
            'level' => $accepted ? 'success' : 'alert',
            'result' => $guestScan ? 'Not enrolled' : $log->outcomeLabel(),
            'title' => Str::headline($kind).' verification '.($accepted ? 'accepted' : 'rejected'),
            'detail' => $guestScan
                ? 'Verified scan recorded outside the class roster.'
                : ($log->failure_reason ? Str::headline($log->failure_reason) : 'Verification completed for the scheduled class.'),
            'student_id' => $log->user?->university_id,
            'student_name' => $log->user?->name_with_middle_initial,
        ]);
    }

    private function attendanceEvent(AttendanceSession $session, AttendanceRecord $record): array
    {
        $status = mb_strtolower($record->status?->status_name ?? 'recorded');
        $level = match ($status) {
            'late' => 'warning',
            'absent' => 'alert',
            default => 'success',
        };

        return $this->event($session, [
            'id' => 'attendance-'.$record->attendance_id,
            'occurred_at' => $record->check_in_at ?? $record->created_at,
            'kind' => 'attendance',
            'kind_label' => 'Attendance',
            'icon' => 'ri-calendar-check-line',
            'level' => $level,
            'result' => Str::headline($status),
            'title' => 'Attendance recorded',
            'detail' => 'Recorded using '.Str::headline($record->attendance_method?->value ?? (string) $record->attendance_method).'.',
            'student_id' => $record->user?->university_id,
            'student_name' => $record->user?->name_with_middle_initial,
        ]);
    }

    private function occupancyEvent(AttendanceSession $session, OccupancyLog $log): array
    {
        $entry = mb_strtoupper((string) $log->direction) === 'IN';
        $evidence = $log->entryEvidence;
        $identityMismatch = $evidence?->status === 'mismatch';
        $student = $evidence?->recognizedUser ?? $evidence?->expectedUser;
        $detail = ($entry ? 'Entry' : 'Exit').' crossing changed the room count to '.($log->resulting_occupancy ?? 'unknown').'.';
        if ($identityMismatch) {
            $detail .= ' The recognized student differed from the expected student.';
        }

        return $this->event($session, [
            'id' => 'occupancy-'.$log->getKey(),
            'occurred_at' => $log->observed_at ?? $log->created_at,
            'kind' => $entry ? 'entry' : 'exit',
            'kind_label' => $entry ? 'Entry' : 'Exit',
            'icon' => $entry ? 'ri-login-box-line' : 'ri-logout-box-r-line',
            'level' => $identityMismatch ? 'alert' : 'success',
            'result' => $identityMismatch ? 'Needs Review' : ($entry ? 'Entry counted' : 'Exit counted'),
            'title' => $entry ? 'Room entry detected' : 'Room exit detected',
            'detail' => $detail,
            'student_id' => $student?->university_id,
            'student_name' => $student?->name_with_middle_initial,
        ]);
    }

    private function attentionEvent(AttendanceSession $session, ?array $attention): ?array
    {
        if (! $attention || ! in_array($attention['status'], ['needs_review', 'pending'], true)) {
            return null;
        }

        $reason = collect($attention['reason_codes'])->map(fn (string $code) => Str::headline($code))->implode(', ');
        $timestamp = $session->occupancyLogs->max('observed_at') ?? $session->closes_at ?? $session->opens_at;

        return $this->event($session, [
            'id' => 'attention-'.$session->session_id,
            'occurred_at' => $timestamp,
            'kind' => 'alert',
            'kind_label' => 'Alert',
            'icon' => 'ri-alarm-warning-line',
            'level' => $attention['status'] === 'needs_review' ? 'alert' : 'warning',
            'result' => $attention['label'],
            'title' => 'Attendance and room-count alert',
            'detail' => $reason.' Attendance: '.$attention['attendance_count'].', room count: '.($attention['occupancy_count'] ?? 'no data').'.',
            'student_id' => null,
            'student_name' => null,
        ]);
    }

    private function event(AttendanceSession $session, array $event): array
    {
        return $event + [
            'session_id' => $session->session_id,
            'course_code' => $session->offering->course->course_code,
            'course_title' => $session->offering->course->course_title,
            'section' => $session->offering->section?->display_name ?? 'No section',
            'room' => $session->room?->room_name ?? 'No room',
            'session_date' => $session->session_date,
            'student_id' => null,
            'student_name' => null,
        ];
    }
}
