<?php

namespace App\Services\Monitoring;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\OccupancyLog;
use App\Models\Room;
use App\Models\VerificationLog;
use App\Services\Attendance\ScheduledAttendanceOccurrenceService;
use App\Services\Occupancy\AttendanceOccupancyComparisonService;
use App\Services\Occupancy\EntryAnomalyIndicatorService;
use App\Services\Occupancy\OperationalAttentionService;
use Illuminate\Support\Carbon;

final class AdminRoomState
{
    public function snapshot(Room $room, int $page = 1): array
    {
        $resolution = app(ScheduledAttendanceOccurrenceService::class)->resolveForRoomSystem($room);
        $session = $resolution['session'];
        if (! $session && $resolution['status'] !== 'ambiguous_schedule') {
            $open = AttendanceSession::where('room_id', $room->room_id)->where('status', 'open')->limit(2)->get();
            $session = $open->count() === 1 ? $open->first() : null;
        }
        $session?->loadMissing(['offering.course', 'offering.section', 'offering.instructor', 'schedule']);
        $schedule = $resolution['schedule'] ?? $session?->schedule;
        $verification = VerificationLog::query()->where(function ($query) use ($room, $session) {
            if ($session) {
                $query->where('session_id', $session->session_id);
            } else {
                $query->whereHas('session', fn ($q) => $q->where('room_id', $room->room_id))
                    ->orWhereHas('device', fn ($q) => $q->where('room_id', $room->room_id))
                    ->orWhere('metadata->room_id', $room->room_id);
            }
        })->where(fn ($q) => $q->where('verified_at', '>=', now()->startOfDay())->orWhere('created_at', '>=', now()->startOfDay()));
        $attendance = AttendanceRecord::query()->whereHas('session', fn ($q) => $q->where('room_id', $room->room_id))
            ->when($session, fn ($q) => $q->where('session_id', $session->session_id))
            ->where(fn ($q) => $q->where('attendance_records.check_in_at', '>=', now()->startOfDay())->orWhere('attendance_records.created_at', '>=', now()->startOfDay()));
        $occupancy = OccupancyLog::query()->whereHas('camera', fn ($q) => $q->where('room_id', $room->room_id))
            ->when($session, fn ($q) => $q->where('session_id', $session->session_id))
            ->where(fn ($q) => $q->where('observed_at', '>=', now()->startOfDay())->orWhere('created_at', '>=', now()->startOfDay()));
        $limit = min(5, max(1, $page)) * 20 + 1;
        $logs = (clone $verification)->with(['type', 'user'])->latest('verified_at')->latest('verification_id')->limit($limit)->get();
        $records = (clone $attendance)->with(['status', 'user'])->latest('check_in_at')->latest('attendance_id')->limit($limit)->get();
        $crossings = (clone $occupancy)->latest('observed_at')->latest('id')->limit($limit)->get();
        // Counting uses arrival order, exactly as the existing occupancy system does.
        $latestOccupancy = (clone $occupancy)->whereNotNull('resulting_occupancy')->latest('id')->first();
        $events = collect();
        foreach ($logs as $log) {
            $events->push($this->event('verification:'.$log->verification_id, $log->verified_at, $log->created_at, 'Camera A', ($log->type?->type_name ?? 'Verification').' verification', ucfirst($log->result->value), $log->session_id, $log->user, ($log->metadata['source'] ?? '') === 'trusted_lab'));
        }
        foreach ($records as $record) {
            $proof = $logs->first(fn ($log) => ($log->metadata['attendance_id'] ?? null) === $record->attendance_id && ($log->metadata['source'] ?? '') === 'trusted_lab');
            $events->push($this->event('attendance:'.$record->attendance_id, $proof?->verified_at ?? $record->check_in_at, $record->created_at, 'Attendance', 'Attendance recorded', $record->status->status_name, $record->session_id, $record->user, $proof !== null));
        }
        foreach ($crossings as $crossing) {
            $events->push($this->event('occupancy:'.$crossing->id, $crossing->observed_at, $crossing->created_at, 'Camera B', $crossing->direction === 'IN' ? 'Person entered' : 'Person exited', 'Occupancy: '.($crossing->resulting_occupancy ?? 'unavailable'), $crossing->session_id));
        }
        $events = $events->sort(fn ($a, $b) => [$b['occurred_at'], $b['id']] <=> [$a['occurred_at'], $a['id']])->values();
        $last = $events->first()['occurred_at'] ?? null;
        $comparison = $session ? app(AttendanceOccupancyComparisonService::class)->compare($session) : null;
        $attention = $session ? app(OperationalAttentionService::class)->classify($session, $comparison, app(EntryAnomalyIndicatorService::class)->indicate($session, $comparison)) : null;
        $latestBarcode = (clone $verification)->whereHas('type', fn ($q) => $q->where('type_name', 'Barcode'))->latest('verified_at')->first();
        $latestFace = (clone $verification)->whereHas('type', fn ($q) => $q->where('type_name', 'Face'))->latest('verified_at')->first();
        $attendanceTotals = (clone $attendance)->join('attendance_statuses as metric_status', 'metric_status.status_id', '=', 'attendance_records.status_id')
            ->selectRaw("COUNT(*) as recorded, SUM(CASE WHEN attendance_method = 'multi_verification' THEN 1 ELSE 0 END) as verified, SUM(CASE WHEN metric_status.status_name = 'Present' THEN 1 ELSE 0 END) as present, SUM(CASE WHEN metric_status.status_name = 'Late' THEN 1 ELSE 0 END) as late")->first();
        $occupancyTotals = (clone $occupancy)->selectRaw('SUM(enter_count) as entries, SUM(exit_count) as exits')->first();

        return [
            'updated_at' => now()->toIso8601String(),
            'deployment' => config('deployment.mode'),
            'room' => $room->room_name,
            'context' => [
                'course' => $session?->offering->course->course_code ?? $schedule?->offering->course->course_code ?? 'No active class',
                'instructor' => $session?->offering->instructor->full_name ?? $schedule?->offering->instructor->full_name ?? 'Not assigned',
                'section' => $session?->offering->section?->display_name ?? $schedule?->offering->section?->display_name ?? 'Not assigned',
                'schedule' => $schedule ? $schedule->day_of_week.' '.Carbon::parse($schedule->start_time)->format('g:i A').'–'.Carbon::parse($schedule->end_time)->format('g:i A') : 'No meeting selected',
                'status' => $resolution['status'] === 'ambiguous_schedule' ? 'Schedule conflict' : ($session?->status ?? 'Idle'),
                'session_id' => $session?->session_id,
            ],
            'camera_a' => ['registered' => $room->devices()->where('status', 'Active')->exists(), 'availability' => 'Unknown — no camera heartbeat', 'barcode' => $latestBarcode ? ucfirst($latestBarcode->result->value) : 'No scan recorded', 'face' => $latestFace ? ucfirst($latestFace->result->value) : 'No face result recorded', 'attendance' => $records->first()?->status->status_name ?? 'No attendance recorded', 'last_activity' => $logs->first()?->verified_at?->toIso8601String()],
            'camera_b' => ['registered' => $room->cameras()->where('status', 'Active')->where('camera_type', 'line_crossing')->exists(), 'availability' => 'Unknown — no camera heartbeat', 'direction' => $crossings->first()?->direction ?? 'No crossing', 'last_activity' => $crossings->first()?->observed_at?->toIso8601String()],
            'last_activity' => $last,
            'last_received_at' => $events->pluck('received_at')->filter()->sortDesc()->first(),
            'attention' => $attention ? ['status' => $attention['status'], 'label' => $attention['label'], 'reasons' => array_map(fn ($reason) => ucwords(str_replace('_', ' ', $reason)), $attention['reason_codes'])] : ['status' => 'no_data', 'label' => 'No Data', 'reasons' => ['No active session selected']],
            'activity_status' => $last && Carbon::parse($last)->gte(now()->subSeconds(15)) ? 'Recent recorded activity' : 'Stale or no recorded activity',
            'metrics' => [
                'recorded' => (int) $attendanceTotals->recorded,
                'scans' => (clone $verification)->whereHas('type', fn ($q) => $q->where('type_name', 'Barcode'))->count(),
                'verified' => (int) $attendanceTotals->verified,
                'rejected' => (clone $verification)->whereIn('result', ['rejected', 'error'])->count(),
                'present' => (int) $attendanceTotals->present,
                'late' => (int) $attendanceTotals->late,
                'occupancy' => $latestOccupancy?->resulting_occupancy,
                'entries' => (int) $occupancyTotals->entries, 'exits' => (int) $occupancyTotals->exits,
            ],
            'comparison' => $comparison ? ['attendance' => $comparison['attendance_count'], 'occupancy' => $comparison['occupancy_count'], 'difference' => $comparison['difference'], 'status' => $attention['label']] : null,
            'events' => $events->slice(($page - 1) * 20, 20)->values()->all(),
            'page' => $page, 'has_more' => $page < 5 && $events->count() > $page * 20,
            'scope' => $session ? 'Selected session; today’s recorded events' : 'Room activity recorded today; no active session selected',
        ];
    }

    private function event(string $id, $at, $received, string $source, string $event, string $result, ?int $session, $user = null, bool $synced = false): array
    {
        $delay = $at && $received ? max(0, $received->timestamp - $at->timestamp) : 0;

        return ['id' => $id, 'occurred_at' => $at?->toIso8601String(), 'received_at' => $received?->toIso8601String(), 'source' => $source, 'event' => $event, 'result' => $result, 'session_id' => $session,
            'student' => $user?->role === 'Student' ? $user->full_name : null,
            'provenance' => $synced ? 'Synchronized laboratory event' : (config('deployment.mode') === 'cloud' ? 'Cloud record' : 'Local record'),
            'delay_seconds' => $delay, 'delayed' => $delay > 15];
    }
}
