<?php

namespace App\Services\Occupancy;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\OccupancyLog;
use Illuminate\Support\Collection;

class AttendanceOccupancyComparisonService
{
    private const PHYSICALLY_PRESENT_STATUSES = ['present', 'late'];

    public function compare(AttendanceSession $session): array
    {
        $attendanceCount = $this->attendanceCount($session);
        $latestOccupancy = OccupancyLog::query()
            ->where('session_id', $session->session_id)
            ->whereNotNull('resulting_occupancy')
            ->latest('id')
            ->value('resulting_occupancy');

        return $this->result($attendanceCount, $latestOccupancy === null ? null : (int) $latestOccupancy);
    }

    public function compareWithOccupancy(AttendanceSession $session, int $occupancyCount): array
    {
        return $this->result($this->attendanceCount($session), $occupancyCount);
    }

    public function compareMany(Collection $sessions, Collection $occupancySummaries): Collection
    {
        $attendanceCounts = AttendanceRecord::query()
            ->join('attendance_statuses', 'attendance_statuses.status_id', '=', 'attendance_records.status_id')
            ->whereIn('attendance_records.session_id', $sessions->pluck('session_id'))
            ->whereRaw('LOWER(attendance_statuses.status_name) IN (?, ?)', self::PHYSICALLY_PRESENT_STATUSES)
            ->selectRaw('attendance_records.session_id, COUNT(*) as attendance_count')
            ->groupBy('attendance_records.session_id')
            ->pluck('attendance_count', 'session_id');

        return $sessions->mapWithKeys(function (AttendanceSession $session) use ($attendanceCounts, $occupancySummaries): array {
            $occupancy = $occupancySummaries->get($session->session_id);

            return [$session->session_id => $this->result(
                (int) $attendanceCounts->get($session->session_id, 0),
                $occupancy && $occupancy['recent_events']->isNotEmpty() ? $occupancy['current_occupancy'] : null,
            )];
        });
    }

    public function compareManyFromLatestOccupancy(Collection $sessions): Collection
    {
        $latestIds = OccupancyLog::query()
            ->whereIn('session_id', $sessions->pluck('session_id'))
            ->whereNotNull('resulting_occupancy')
            ->selectRaw('MAX(id)')
            ->groupBy('session_id');
        $latestOccupancies = OccupancyLog::query()
            ->whereIn('id', $latestIds)
            ->pluck('resulting_occupancy', 'session_id');
        $attendanceCounts = AttendanceRecord::query()
            ->join('attendance_statuses', 'attendance_statuses.status_id', '=', 'attendance_records.status_id')
            ->whereIn('attendance_records.session_id', $sessions->pluck('session_id'))
            ->whereRaw('LOWER(attendance_statuses.status_name) IN (?, ?)', self::PHYSICALLY_PRESENT_STATUSES)
            ->selectRaw('attendance_records.session_id, COUNT(*) as attendance_count')
            ->groupBy('attendance_records.session_id')
            ->pluck('attendance_count', 'session_id');

        return $sessions->mapWithKeys(fn (AttendanceSession $session): array => [
            $session->session_id => $this->result(
                (int) $attendanceCounts->get($session->session_id, 0),
                $latestOccupancies->has($session->session_id) ? (int) $latestOccupancies->get($session->session_id) : null,
            ),
        ]);
    }

    private function attendanceCount(AttendanceSession $session): int
    {
        return $session->attendanceRecords()
            ->whereHas('status', fn ($query) => $query->whereRaw('LOWER(status_name) IN (?, ?)', self::PHYSICALLY_PRESENT_STATUSES))
            ->count();
    }

    private function result(int $attendanceCount, ?int $occupancyCount): array
    {
        if ($occupancyCount === null) {
            return [
                'attendance_count' => $attendanceCount,
                'occupancy_count' => null,
                'difference' => null,
                'status' => 'no_occupancy_data',
                'direction' => null,
                'has_occupancy_data' => false,
            ];
        }

        $difference = $occupancyCount - $attendanceCount;

        return [
            'attendance_count' => $attendanceCount,
            'occupancy_count' => $occupancyCount,
            'difference' => $difference,
            'status' => $difference === 0 ? 'match' : 'mismatch',
            'direction' => match (true) {
                $difference > 0 => 'occupancy_higher',
                $difference < 0 => 'attendance_higher',
                default => null,
            },
            'has_occupancy_data' => true,
        ];
    }
}
