<?php

namespace App\Services\Occupancy;

use App\Models\AttendanceSession;
use Illuminate\Support\Collection;

class OperationalAttentionService
{
    public const STATUSES = ['clear', 'pending', 'needs_review', 'no_data'];

    public function classify(AttendanceSession $session, array $comparison, array $entryIndicator): array
    {
        if (! $comparison['has_occupancy_data'] || $entryIndicator['status'] === 'no_occupancy_data') {
            return $this->result('no_data', ['monitoring_data_unavailable'], $comparison, $entryIndicator);
        }

        if ($session->status === 'open' && $entryIndicator['status'] === 'pending_correlation') {
            return $this->result('pending', ['pending_correlation'], $comparison, $entryIndicator);
        }

        if ($entryIndicator['status'] === 'possible_entry_anomaly') {
            return $this->result('needs_review', ['possible_entry_anomaly', $comparison['direction']], $comparison, $entryIndicator);
        }

        if ($comparison['status'] === 'mismatch') {
            return $this->result('needs_review', ['count_mismatch', $comparison['direction']], $comparison, $entryIndicator);
        }

        return $this->result('clear', ['counts_match'], $comparison, $entryIndicator);
    }

    public function classifyMany(Collection $sessions, Collection $comparisons, Collection $entryIndicators): Collection
    {
        return $sessions->mapWithKeys(fn (AttendanceSession $session): array => [
            $session->session_id => $this->classify(
                $session,
                $comparisons->get($session->session_id),
                $entryIndicators->get($session->session_id),
            ),
        ]);
    }

    private function result(string $status, array $reasonCodes, array $comparison, array $entryIndicator): array
    {
        return [
            'status' => $status,
            'label' => match ($status) {
                'needs_review' => 'Needs Review',
                'no_data' => 'No Data',
                default => ucfirst($status),
            },
            'reason_codes' => array_values(array_filter($reasonCodes)),
            'comparison_status' => $comparison['status'],
            'entry_indicator_status' => $entryIndicator['status'],
            'attendance_count' => $comparison['attendance_count'],
            'occupancy_count' => $comparison['occupancy_count'],
            'difference' => $comparison['difference'],
            'direction' => $comparison['direction'],
        ];
    }
}
