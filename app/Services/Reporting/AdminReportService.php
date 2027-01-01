<?php

namespace App\Services\Reporting;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AdminReportService
{
    private const ATTENDANCE_STATUSES = ['Present', 'Late', 'Absent'];

    public function attendanceQuery(array $filters): Builder
    {
        $query = AttendanceRecord::query()->with([
            'user',
            'status',
            'session.room',
            'session.schedule',
            'session.offering.course',
            'session.offering.section',
            'session.offering.instructor',
        ]);

        $this->applyAttendanceFilters($query, $filters);

        return $query;
    }

    public function attendanceMetrics(array $filters): array
    {
        $query = AttendanceRecord::query();
        $this->applyAttendanceFilters($query, $filters);

        $counts = (clone $query)
            ->join('attendance_statuses', 'attendance_statuses.status_id', '=', 'attendance_records.status_id')
            ->selectRaw('attendance_statuses.status_name, COUNT(*) as total')
            ->groupBy('attendance_statuses.status_name')
            ->pluck('total', 'status_name');

        return [
            'Total Records' => (clone $query)->count(),
            ...collect(self::ATTENDANCE_STATUSES)->mapWithKeys(fn (string $status): array => [
                $status => (int) $counts->first(fn ($count, $name): bool => strcasecmp($name, $status) === 0, 0),
            ])->all(),
        ];
    }

    public function sessionQuery(array $filters): Builder
    {
        $query = AttendanceSession::query()
            ->with([
                'offering.course',
                'offering.section',
                'offering.instructor',
                'room',
                'schedule',
            ])
            ->withCount([
                'attendanceRecords',
                'attendanceRecords as present_count' => fn ($records) => $records->whereHas('status', fn ($statuses) => $statuses->whereRaw('LOWER(status_name) = ?', ['present'])),
                'attendanceRecords as late_count' => fn ($records) => $records->whereHas('status', fn ($statuses) => $statuses->whereRaw('LOWER(status_name) = ?', ['late'])),
            ]);

        $this->applySessionFilters($query, $filters);

        return $query;
    }

    public function sessionBaseMetrics(array $filters): array
    {
        $query = AttendanceSession::query();
        $this->applySessionFilters($query, $filters);

        return [
            'Sessions' => (clone $query)->count(),
            'With Occupancy Data' => (clone $query)->whereHas('occupancyLogs', fn ($events) => $events->whereNotNull('resulting_occupancy'))->count(),
        ];
    }

    public function pageSessionMetrics(Collection $comparisons, Collection $entryIndicators): array
    {
        return [
            'Matching on This Page' => $comparisons->where('status', 'match')->count(),
            'Mismatched on This Page' => $comparisons->where('status', 'mismatch')->count(),
            'Possible Entry Anomalies on This Page' => $entryIndicators->where('status', 'possible_entry_anomaly')->count(),
        ];
    }

    private function applyAttendanceFilters(Builder $query, array $filters): void
    {
        $this->applyRecordRelationshipFilters($query, $filters);
        $query->when($filters['student_id'] ?? null, fn (Builder $records, $id) => $records->where('user_id', $id));
        $query->when($filters['attendance_status'] ?? null, fn (Builder $records, $status) => $records->whereHas('status', fn ($statuses) => $statuses->whereRaw('LOWER(status_name) = ?', [strtolower($status)])));
        $query->when($filters['attendance_method'] ?? null, fn (Builder $records, $method) => $records->where('attendance_method', $method));
    }

    private function applySessionFilters(Builder $query, array $filters): void
    {
        $query->when($filters['date_from'] ?? null, fn (Builder $sessions, $date) => $sessions->whereDate('session_date', '>=', $date));
        $query->when($filters['date_to'] ?? null, fn (Builder $sessions, $date) => $sessions->whereDate('session_date', '<=', $date));
        $query->when($filters['offering_id'] ?? null, fn (Builder $sessions, $id) => $sessions->where('course_offering_id', $id));
        $query->when($filters['course_id'] ?? null, fn (Builder $sessions, $id) => $sessions->whereHas('offering', fn ($offerings) => $offerings->where('course_id', $id)));
        $query->when($filters['instructor_id'] ?? null, fn (Builder $sessions, $id) => $sessions->whereHas('offering', fn ($offerings) => $offerings->where('instructor_id', $id)));
        $query->when($filters['student_id'] ?? null, fn (Builder $sessions, $id) => $sessions->whereHas('attendanceRecords', fn ($records) => $records->where('user_id', $id)));
        $query->when($filters['session_status'] ?? null, fn (Builder $sessions, $status) => $sessions->where('status', $status));
    }

    private function applyRecordRelationshipFilters(Builder $query, array $filters): void
    {
        $query->when($filters['date_from'] ?? null, fn (Builder $records, $date) => $records->whereHas('session', fn ($sessions) => $sessions->whereDate('session_date', '>=', $date)));
        $query->when($filters['date_to'] ?? null, fn (Builder $records, $date) => $records->whereHas('session', fn ($sessions) => $sessions->whereDate('session_date', '<=', $date)));
        $query->when($filters['offering_id'] ?? null, fn (Builder $records, $id) => $records->whereHas('session', fn ($sessions) => $sessions->where('course_offering_id', $id)));
        $query->when($filters['course_id'] ?? null, fn (Builder $records, $id) => $records->whereHas('session.offering', fn ($offerings) => $offerings->where('course_id', $id)));
        $query->when($filters['instructor_id'] ?? null, fn (Builder $records, $id) => $records->whereHas('session.offering', fn ($offerings) => $offerings->where('instructor_id', $id)));
    }
}
