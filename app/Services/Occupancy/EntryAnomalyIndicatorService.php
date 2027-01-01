<?php

namespace App\Services\Occupancy;

use App\Models\AttendanceSession;
use App\Models\OccupancyLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class EntryAnomalyIndicatorService
{
    public function __construct(private AttendanceOccupancyComparisonService $comparisons) {}

    public function indicate(AttendanceSession $session, ?array $comparison = null): array
    {
        $comparison ??= $this->comparisons->compare($session);
        $latestEntryAt = OccupancyLog::query()
            ->where('session_id', $session->session_id)
            ->where('direction', 'IN')
            ->whereNotNull('observed_at')
            ->latest('observed_at')
            ->latest('id')
            ->value('observed_at');

        return $this->result($comparison, $latestEntryAt ? Carbon::parse($latestEntryAt) : null);
    }

    public function indicateMany(Collection $sessions, Collection $comparisons): Collection
    {
        $latestEntries = OccupancyLog::query()
            ->whereIn('session_id', $sessions->pluck('session_id'))
            ->where('direction', 'IN')
            ->whereNotNull('observed_at')
            ->selectRaw('session_id, MAX(observed_at) as observed_at')
            ->groupBy('session_id')
            ->pluck('observed_at', 'session_id');

        return $sessions->mapWithKeys(fn (AttendanceSession $session): array => [
            $session->session_id => $this->result(
                $comparisons->get($session->session_id),
                $latestEntries->has($session->session_id) ? Carbon::parse($latestEntries->get($session->session_id)) : null,
            ),
        ]);
    }

    private function result(array $comparison, ?Carbon $latestEntryAt): array
    {
        $window = (int) config('occupancy.entry_correlation_window_seconds', 10);
        $difference = $comparison['difference'];

        if (! $comparison['has_occupancy_data']) {
            return $this->payload('no_occupancy_data', 0, $window, null);
        }

        // This is count correlation only. It neither identifies a person nor determines a cause.
        if ($difference === null || $difference <= 0 || $latestEntryAt === null) {
            return $this->payload('clear', max(0, (int) ($difference ?? 0)), $window, $latestEntryAt);
        }

        $deadline = $latestEntryAt->copy()->addSeconds($window);
        $status = now()->lt($deadline) ? 'pending_correlation' : 'possible_entry_anomaly';

        return $this->payload($status, $difference, $window, $latestEntryAt, $deadline);
    }

    private function payload(string $status, int $magnitude, int $window, ?Carbon $latestEntryAt, ?Carbon $deadline = null): array
    {
        return [
            'status' => $status,
            'magnitude' => $magnitude,
            'correlation_window_seconds' => $window,
            'latest_entry_at' => $latestEntryAt?->toIso8601String(),
            'correlation_deadline' => $deadline?->toIso8601String(),
            'seconds_remaining' => $deadline ? max(0, (int) ceil(now()->floatDiffInSeconds($deadline, false))) : 0,
        ];
    }
}
