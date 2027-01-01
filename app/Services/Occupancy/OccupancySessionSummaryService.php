<?php

namespace App\Services\Occupancy;

use App\Models\AttendanceSession;
use App\Models\OccupancyLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

class OccupancySessionSummaryService
{
    public function assertInstructorOwns(User $instructor, AttendanceSession $session): void
    {
        $session->loadMissing('offering');

        if (! $instructor->isAdministrator() && $session->offering->instructor_id !== $instructor->user_id) {
            throw new AuthorizationException('You do not own this attendance session.');
        }
    }

    public function summarize(AttendanceSession $session, int $recentLimit = 20): array
    {
        $session->loadMissing([
            'offering.course',
            'offering.section',
            'offering.instructor',
            'room.cameras' => fn ($query) => $query
                ->where('camera_type', 'line_crossing')
                ->where('status', 'Active')
                ->orderBy('camera_name'),
        ]);

        $events = $session->occupancyLogs()
            ->whereNotNull('resulting_occupancy');
        $totals = (clone $events)
            ->selectRaw('COALESCE(SUM(enter_count), 0) as total_entries, COALESCE(SUM(exit_count), 0) as total_exits')
            ->first();
        $latest = (clone $events)->latest('id')->first();
        $recent = (clone $events)->with(['camera', 'entryEvidence' => fn ($query) => $query->select('entry_evidence_id', 'occupancy_log_id', 'status', 'capture_status', 'snapshot_path', 'expires_at')])->latest('observed_at')->latest('id')->limit($recentLimit)->get();

        return [
            'session' => $session,
            'current_occupancy' => $latest?->resulting_occupancy ?? 0,
            'has_occupancy_data' => $latest !== null,
            'total_entries' => (int) $totals->total_entries,
            'total_exits' => (int) $totals->total_exits,
            'monitoring_eligible' => $session->status === 'open' && $session->room->cameras->isNotEmpty(),
            'cameras' => $session->room->cameras,
            'recent_events' => $recent,
        ];
    }

    public function safeState(array $summary): array
    {
        return [
            'session_id' => $summary['session']->session_id,
            'status' => $summary['session']->status,
            'monitoring_eligible' => $summary['monitoring_eligible'],
            'current_occupancy' => $summary['current_occupancy'],
            'has_occupancy_data' => $summary['has_occupancy_data'],
            'total_entries' => $summary['total_entries'],
            'total_exits' => $summary['total_exits'],
            'recent_events' => $summary['recent_events']->map(fn ($event): array => [
                'direction' => $event->direction,
                'resulting_occupancy' => $event->resulting_occupancy,
                'observed_at' => $event->observed_at->toIso8601String(),
                'camera' => $event->camera?->camera_name ?? 'Removed camera',
            ])->values(),
        ];
    }

    public function summarizeMany(Collection $sessions, int $recentLimit = 10): Collection
    {
        $sessionIds = $sessions->pluck('session_id');
        $totals = OccupancyLog::query()
            ->whereIn('session_id', $sessionIds)
            ->whereNotNull('resulting_occupancy')
            ->selectRaw('session_id, COALESCE(SUM(enter_count), 0) as total_entries, COALESCE(SUM(exit_count), 0) as total_exits')
            ->groupBy('session_id')
            ->get()
            ->keyBy('session_id');
        $latestIds = OccupancyLog::query()->whereIn('session_id', $sessionIds)
            ->whereNotNull('resulting_occupancy')->selectRaw('MAX(id) as id')->groupBy('session_id');
        $latest = OccupancyLog::query()->whereIn('id', $latestIds)->get()->keyBy('session_id');
        // Eager-load a bounded history per session instead of the complete log table.
        (new \Illuminate\Database\Eloquent\Collection($sessions->all()))->load(['occupancyLogs' => fn ($query) => $query
            ->whereNotNull('resulting_occupancy')
            ->with(['camera', 'entryEvidence' => fn ($evidence) => $evidence->select('entry_evidence_id', 'occupancy_log_id', 'status', 'capture_status', 'snapshot_path', 'expires_at')])
            ->latest('observed_at')->latest('id')->limit($recentLimit)]);
        $events = $sessions->mapWithKeys(fn ($session) => [$session->session_id => $session->occupancyLogs]);

        return $sessions->mapWithKeys(function (AttendanceSession $session) use ($events, $totals, $latest, $recentLimit): array {
            $sessionEvents = $events->get($session->session_id, collect());
            $sessionTotals = $totals->get($session->session_id);

            return [$session->session_id => [
                'session' => $session,
                'current_occupancy' => $latest->get($session->session_id)?->resulting_occupancy ?? 0,
                'has_occupancy_data' => $latest->has($session->session_id),
                'total_entries' => (int) ($sessionTotals?->total_entries ?? 0),
                'total_exits' => (int) ($sessionTotals?->total_exits ?? 0),
                'recent_events' => $sessionEvents->take($recentLimit),
            ]];
        });
    }
}
