<?php

namespace App\Services\Reporting;

use App\Enums\AttendanceMethod;
use App\Models\AttendanceSession;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates the administrator dashboard from authoritative records.
 *
 * Attendance is grouped by the `session_date` column, which is already a
 * calendar date and therefore needs no timezone conversion. Verification and
 * occupancy use UTC `timestamp` columns, so those rows are projected down to
 * the columns the report needs and bucketed once in the academic timezone from
 * config/attendance.php. Every dataset is walked a single time instead of being
 * re-filtered once per metric, which is what the previous in-controller
 * implementation did for roughly twenty metrics.
 */
class AdminDashboardAnalyticsService
{
    public const RANGES = [7, 30, 90];

    public const DEFAULT_RANGE = 7;

    public function summarize(int $days = self::DEFAULT_RANGE): array
    {
        $days = in_array($days, self::RANGES, true) ? $days : self::DEFAULT_RANGE;
        $scheduleTimezone = config('attendance.schedule_timezone', 'UTC');
        $today = Carbon::today($scheduleTimezone);
        $start = $today->copy()->subDays($days - 1);

        $verification = $this->verification($start, $scheduleTimezone, $days);
        $occupancy = $this->occupancy($start, $scheduleTimezone, $days);

        return [
            'range' => [
                'days' => $days,
                'start' => $start->toDateString(),
                'end' => $today->toDateString(),
                'label' => $days === 1 ? 'Today' : "Last {$days} days",
            ],
            'attendance' => $this->attendance($start, $today, $days, $scheduleTimezone),
            'verification' => $verification,
            'occupancy' => $occupancy,
            'operations' => $this->operations($verification, $occupancy['net']),
        ];
    }

    /**
     * Attendance outcomes by day, by status, by capture method, by class hour,
     * and by course. `session_date` is a date column, so the whole breakdown
     * happens in the database.
     */
    private function attendance(Carbon $start, Carbon $today, int $days, string $timezone): array
    {
        $offset = $this->offsetMinutes($timezone, $start);
        $hour = $this->localHourExpression('attendance_records.check_in_at', $offset);

        // Everything is aggregated in the database and grouped by the day, the
        // outcome, the method, and the local hour together. One pass returns at
        // most days x statuses x methods x hours rows, so the amount of PHP
        // work is set by the width of the selected range rather than by how
        // many records exist in it. Pulling the rows themselves and counting
        // in a loop made this endpoint scale with total record count.
        $rows = DB::table('attendance_records')
            ->join('attendance_sessions', 'attendance_sessions.session_id', '=', 'attendance_records.session_id')
            ->join('attendance_statuses', 'attendance_statuses.status_id', '=', 'attendance_records.status_id')
            // `session_date` is cast to `date`, and Laravel still stores it with a
            // time component, so an upper bound of "2026-09-07" would drop the
            // final day of the range. The bound runs to the end of that day
            // instead, which covers both the timestamped form used by SQLite
            // and the plain date column used by MySQL while staying a range
            // comparison the index can serve. Wrapping the column in whereDate
            // would also work but applies DATE() per row and forces a scan.
            ->whereBetween('attendance_sessions.session_date', [
                $start->toDateString(),
                $today->copy()->endOfDay()->toDateTimeString(),
            ])
            ->selectRaw(
                'attendance_sessions.session_date as session_date,'
                .' attendance_statuses.status_name as status_name,'
                .' attendance_records.attendance_method as attendance_method,'
                ." {$hour} as local_hour,"
                .' COUNT(*) as total'
            )
            ->groupBy(
                'attendance_sessions.session_date',
                'attendance_statuses.status_name',
                'attendance_records.attendance_method',
                DB::raw($hour)
            )
            ->get();

        $byDate = $this->emptyBuckets($start, $days);
        // Counted by raw enum value, then relabelled, because the stored value
        // is never the human-readable label used as the collection key.
        $methodTotals = collect(AttendanceMethod::cases())->mapWithKeys(fn (AttendanceMethod $method): array => [$method->value => 0]);
        $hours = [];
        $records = 0;
        $breakdownCounts = [];
        // Keyed, not a list: Collection::has() tests keys, so a value list
        // would silently report every outcome as unrecognised.
        $statuses = ['Present' => true, 'Late' => true, 'Absent' => true];

        foreach ($rows as $row) {
            $total = (int) $row->total;
            $records += $total;

            $date = Carbon::parse($row->session_date)->toDateString();
            $status = (string) $row->status_name;

            if (isset($statuses[$status])) {
                $breakdownCounts[$status] = ($breakdownCounts[$status] ?? 0) + $total;
            }
            if ($methodTotals->has((string) $row->attendance_method)) {
                $methodTotals->put((string) $row->attendance_method, $methodTotals->get((string) $row->attendance_method) + $total);
            }
            if (isset($byDate[$date])) {
                $byDate[$date]['total'] += $total;
                if (isset($statuses[$status])) {
                    $byDate[$date]['statuses']->put($status, $byDate[$date]['statuses']->get($status) + $total);
                }
            }

            // An absent record has no check-in, so it must not skew class hours.
            if ($row->local_hour !== null) {
                $hours[(int) $row->local_hour] = ($hours[(int) $row->local_hour] ?? 0) + $total;
            }
        }

        ksort($hours);

        $breakdown = collect(['Present' => $breakdownCounts['Present'] ?? 0, 'Late' => $breakdownCounts['Late'] ?? 0, 'Absent' => $breakdownCounts['Absent'] ?? 0]);

        $methods = $methodTotals->mapWithKeys(fn (int $count, string $value): array => [
            str($value)->replace('_', ' ')->headline()->toString() => $count,
        ]);

        return [
            'trend' => collect($byDate)->map(fn (array $bucket, string $date): array => [
                'date' => $date,
                'label' => Carbon::parse($date)->format('M j'),
                'weekday' => Carbon::parse($date)->format('D'),
                'total' => $bucket['total'],
                'present' => $bucket['statuses']['Present'],
                'late' => $bucket['statuses']['Late'],
                'absent' => $bucket['statuses']['Absent'],
            ])->values(),
            'breakdown' => $breakdown,
            'methods' => $methods,
            'peakHours' => collect($hours)->map(fn (int $count, int $hour): array => [
                'hour' => $hour,
                'label' => $this->hourLabel($hour),
                'count' => $count,
            ])->values(),
            'busiestHour' => $hours === [] ? null : collect($hours)->sortDesc()->keys()->first(),
            'records' => $records,
        ];
    }

    /**
     * Verification outcomes and channels, bucketed once into academic-timezone
     * days so the trend lines up with the attendance calendar.
     */
    private function verification(Carbon $start, string $timezone, int $days): array
    {
        $startUtc = $start->copy()->startOfDay()->setTimezone($timezone)->utc();
        $offset = $this->offsetMinutes($timezone, $start);
        $date = $this->localDateExpression('verification_logs.verified_at', $offset);

        // Grouped in the database by day, channel, and outcome. The day is
        // derived from the stored UTC instant shifted by the campus offset, so
        // the trend lines up with the attendance calendar without reading the
        // rows into PHP. Off-schedule checks and face mismatches are conditional
        // sums in the same pass rather than a second scan.
        $rows = DB::table('verification_logs')
            ->where('verification_logs.verified_at', '>=', $startUtc)
            ->selectRaw(
                " {$date} as local_date,"
                .' verification_logs.verification_type_id as verification_type_id,'
                .' verification_logs.result as result,'
                .' COUNT(*) as total,'
                .' SUM(CASE WHEN verification_logs.session_id IS NULL THEN 1 ELSE 0 END) as off_schedule,'
                ." SUM(CASE WHEN verification_logs.failure_reason = 'face_mismatch' THEN 1 ELSE 0 END) as face_mismatches"
            )
            ->groupBy(DB::raw($date), 'verification_logs.verification_type_id', 'verification_logs.result')
            ->get();

        $types = DB::table('verification_types')->pluck('type_name', 'verification_type_id');

        $buckets = $this->emptyBuckets($start, $days);
        $outcomes = collect(['Accepted' => 0, 'Rejected' => 0, 'Error' => 0]);
        $channels = collect(['Barcode' => 0, 'Face' => 0]);
        $offSchedule = 0;
        $faceMismatches = 0;
        $total = 0;

        foreach ($rows as $row) {
            $count = (int) $row->total;
            $total += $count;
            $result = ucfirst((string) $row->result);
            $channel = (string) ($types[$row->verification_type_id] ?? '');

            if ($outcomes->has($result)) {
                $outcomes->put($result, $outcomes->get($result) + $count);
            }
            if ($channels->has($channel)) {
                $channels->put($channel, $channels->get($channel) + $count);
            }

            $offSchedule += (int) $row->off_schedule;
            $faceMismatches += (int) $row->face_mismatches;

            $bucketDate = (string) $row->local_date;
            if (isset($buckets[$bucketDate])) {
                $buckets[$bucketDate]['total'] += $count;
                if ($buckets[$bucketDate]['statuses']->has($result)) {
                    $buckets[$bucketDate]['statuses']->put($result, $buckets[$bucketDate]['statuses']->get($result) + $count);
                }
            }
        }

        return [
            'trend' => collect($buckets)->map(fn (array $bucket, string $date): array => [
                'date' => $date,
                'label' => Carbon::parse($date)->format('M j'),
                'total' => $bucket['total'],
                'accepted' => $bucket['statuses']['Accepted'],
                'rejected' => $bucket['statuses']['Rejected'],
                'error' => $bucket['statuses']['Error'],
            ])->values(),
            'outcomes' => $outcomes,
            'channels' => $channels,
            'offSchedule' => $offSchedule,
            'faceMismatches' => $faceMismatches,
            'total' => $total,
            'acceptanceRate' => $this->rate($outcomes['Accepted'], $total),
        ];
    }

    /**
     * Anonymous entry and exit crossings. Aggregates carry the running room
     * count, so the flow is summed rather than counted per row.
     */
    private function occupancy(Carbon $start, string $timezone, int $days): array
    {
        $startUtc = $start->copy()->startOfDay()->setTimezone($timezone)->utc();
        $offset = $this->offsetMinutes($timezone, $start);
        $date = $this->localDateExpression('occupancy_logs.observed_at', $offset);

        // Summed by day in the database. The running room count means the peak
        // has to come from MAX() rather than from summing the column.
        $rows = DB::table('occupancy_logs')
            ->where('occupancy_logs.observed_at', '>=', $startUtc)
            ->selectRaw(
                " {$date} as local_date,"
                .' COALESCE(SUM(occupancy_logs.enter_count), 0) as entries,'
                .' COALESCE(SUM(occupancy_logs.exit_count), 0) as exits,'
                .' COALESCE(MAX(occupancy_logs.resulting_occupancy), 0) as peak,'
                .' COUNT(*) as events'
            )
            ->groupBy(DB::raw($date))
            ->get();

        $buckets = $this->emptyBuckets($start, $days);
        $entries = 0;
        $exits = 0;
        $peak = 0;
        $events = 0;

        foreach ($rows as $row) {
            $entries += (int) $row->entries;
            $exits += (int) $row->exits;
            $events += (int) $row->events;
            $peak = max($peak, (int) $row->peak);

            $bucketDate = (string) $row->local_date;
            if (isset($buckets[$bucketDate])) {
                $buckets[$bucketDate]['total'] += (int) $row->entries;
                $buckets[$bucketDate]['statuses']['Exits'] += (int) $row->exits;
            }
        }

        $outcomes = $this->evidenceOutcomes($startUtc);
        $net = $entries - $exits;

        return [
            'trend' => collect($buckets)->map(fn (array $bucket, string $date): array => [
                'date' => $date,
                'label' => Carbon::parse($date)->format('M j'),
                'entries' => $bucket['total'],
                'exits' => $bucket['statuses']['Exits'],
                'net' => $bucket['total'] - $bucket['statuses']['Exits'],
            ])->values(),
            'flow' => collect(['Entries' => $entries, 'Exits' => $exits]),
            'net' => $net,
            'peak' => $peak,
            'evidence' => $outcomes,
            'events' => $events,
        ];
    }

    /**
     * Derived counts that describe operations rather than a single dataset.
     * Verification signals are reused from the projection already made, so this
     * adds no further reads of the verification log.
     */
    private function operations(array $verification, int $net): array
    {
        $lifecycle = collect(['Scheduled', 'Open', 'Closed', 'Cancelled']);

        return [
            'sessionLifecycle' => $lifecycle->mapWithKeys(fn (string $status): array => [
                $status => AttendanceSession::where('status', strtolower($status))->count(),
            ]),
            'accountComposition' => collect([
                'Students' => User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->count(),
                'Instructors' => User::whereHas('role', fn ($query) => $query->where('role_name', 'Instructor'))->count(),
            ]),
            'signals' => collect([
                'Off-schedule checks' => $verification['offSchedule'],
                'Face mismatches' => $verification['faceMismatches'],
                'Verification errors' => $verification['outcomes']['Error'],
                'Rejected checks' => $verification['outcomes']['Rejected'],
                'Inactive accounts' => User::where('status', 'Inactive')->count(),
            ]),
        ];
    }

    /**
     * Evidence outcomes for the crossings in the same window.
     *
     * Scoped by joining back to the occupancy log rather than by listing the
     * ids that were read above. The id list was proportional to the number of
     * crossings, so a busy week produced a WHERE ... IN clause with hundreds of
     * thousands of values and a statement too large to prepare reliably.
     *
     * @return Collection<string, int>
     */
    private function evidenceOutcomes(Carbon $startUtc): Collection
    {
        $counts = collect([
            'Confirmed' => 0,
            'Mismatch' => 0,
            'Visual Only' => 0,
            'Unavailable' => 0,
        ]);

        $rows = DB::table('entry_evidences')
            ->join('occupancy_logs', 'occupancy_logs.id', '=', 'entry_evidences.occupancy_log_id')
            ->where('occupancy_logs.observed_at', '>=', $startUtc)
            ->selectRaw('entry_evidences.status as status, COUNT(*) as total')
            ->groupBy('entry_evidences.status')
            ->get();

        // `status` is the single source of the classification: confirmed,
        // mismatch, visual_only, or capture_unavailable.
        $labels = [
            'confirmed' => 'Confirmed',
            'mismatch' => 'Mismatch',
            'visual_only' => 'Visual Only',
            'capture_unavailable' => 'Unavailable',
        ];

        foreach ($rows as $row) {
            $label = $labels[(string) $row->status] ?? null;
            if ($label !== null) {
                $counts->put($label, $counts->get($label) + (int) $row->total);
            }
        }

        return $counts;
    }

    /**
     * Minutes to add to a stored UTC instant to reach academic wall-clock time.
     *
     * Derived from Carbon rather than hardcoded so the configured campus
     * timezone is honoured. A zone that observes daylight saving would need the
     * conversion applied per row rather than once per range; the configured
     * zone is a fixed offset, so one value is exact for the whole window.
     */
    private function offsetMinutes(string $timezone, Carbon $moment): int
    {
        return (int) round($moment->copy()->setTimezone($timezone)->getOffset() / 60);
    }

    /**
     * SQL expression for the academic-local hour of a stored UTC datetime.
     */
    private function localHourExpression(string $column, int $offsetMinutes): string
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            return "HOUR({$column} + INTERVAL {$offsetMinutes} MINUTE)";
        }

        return "CAST(strftime('%H', {$column}, '+{$offsetMinutes} minutes') AS INTEGER)";
    }

    /**
     * SQL expression for the academic-local date of a stored UTC datetime.
     */
    private function localDateExpression(string $column, int $offsetMinutes): string
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            return "DATE({$column} + INTERVAL {$offsetMinutes} MINUTE)";
        }

        return "DATE({$column}, '+{$offsetMinutes} minutes')";
    }

    /**
     * One bucket per calendar day in the range, pre-seeded so a quiet day
     * renders as a real zero instead of disappearing from the axis.
     *
     * @return array<string, array{total: int, statuses: Collection<string, int>}>
     */
    private function emptyBuckets(Carbon $start, int $days): array
    {
        $buckets = [];

        for ($offset = 0; $offset < $days; $offset++) {
            $date = $start->copy()->addDays($offset)->toDateString();
            $buckets[$date] = [
                'total' => 0,
                'statuses' => collect(['Present' => 0, 'Late' => 0, 'Absent' => 0, 'Accepted' => 0, 'Rejected' => 0, 'Error' => 0, 'Exits' => 0]),
            ];
        }

        return $buckets;
    }

    private function rate(int $part, int $whole): float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : 0.0;
    }

    private function hourLabel(int $hour): string
    {
        $suffix = $hour < 12 ? 'AM' : 'PM';
        $display = $hour % 12 ?: 12;

        return "{$display} {$suffix}";
    }
}
