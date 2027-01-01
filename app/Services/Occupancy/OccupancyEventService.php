<?php

namespace App\Services\Occupancy;

use App\Models\AttendanceSession;
use App\Models\Camera;
use App\Models\OccupancyLog;
use App\Models\User;
use App\Services\Attendance\ScheduledAttendanceOccurrenceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OccupancyEventService
{
    public function __construct(private readonly ScheduledAttendanceOccurrenceService $occurrences) {}

    public function recordAtStation(User $instructor, Camera $camera, string $direction): OccupancyLog
    {
        return DB::transaction(function () use ($instructor, $camera, $direction): OccupancyLog {
            $authorizedCamera = Camera::with('room')->whereKey($camera->camera_id)
                ->where('camera_type', 'line_crossing')->where('status', 'Active')->lockForUpdate()->firstOrFail();
            $mayMonitorRoom = $authorizedCamera->room->schedules()
                ->active()
                ->whereHas('offering', fn ($query) => $query->when(! $instructor->isAdministrator(), fn ($owned) => $owned->where('instructor_id', $instructor->user_id))->where('status', 'active'))
                ->exists();
            if (! $mayMonitorRoom) {
                throw new AuthorizationException('You are not authorized to monitor this room.');
            }

            $resolution = $this->occurrences->resolveForRoom($instructor, $authorizedCamera->room);
            $previous = OccupancyLog::where('camera_id', $authorizedCamera->camera_id)
                ->where('observed_at', '>=', $this->occurrences->campusTime()->startOfDay())
                ->whereNotNull('resulting_occupancy')->latest('id')->lockForUpdate()->value('resulting_occupancy') ?? 0;
            $current = $direction === 'IN' ? $previous + 1 : max(0, $previous - 1);

            return OccupancyLog::create([
                'session_id' => $resolution['session']?->session_id,
                'camera_id' => $authorizedCamera->camera_id,
                'direction' => $direction,
                'enter_count' => $direction === 'IN' ? 1 : 0,
                'exit_count' => $direction === 'OUT' ? 1 : 0,
                'resulting_occupancy' => $current,
                'observed_at' => $this->occurrences->campusTime(),
            ]);
        });
    }

    public function record(User $instructor, AttendanceSession $session, Camera $camera, string $direction): OccupancyLog
    {
        return DB::transaction(function () use ($instructor, $session, $camera, $direction): OccupancyLog {
            // The session row is the per-session mutex for concurrent Camera B crossings.
            $lockedSession = AttendanceSession::query()
                ->with('offering')
                ->lockForUpdate()
                ->findOrFail($session->session_id);

            if (! $instructor->isAdministrator() && $lockedSession->offering->instructor_id !== $instructor->user_id) {
                throw new AuthorizationException('You do not own this attendance session.');
            }
            if ($lockedSession->status !== 'open') {
                throw ValidationException::withMessages(['attendance_session_id' => 'Occupancy monitoring requires an open attendance session.']);
            }

            $authorizedCamera = Camera::query()
                ->whereKey($camera->camera_id)
                ->where('room_id', $lockedSession->room_id)
                ->where('camera_type', 'line_crossing')
                ->where('status', 'Active')
                ->first();
            if (! $authorizedCamera) {
                throw ValidationException::withMessages(['camera_id' => 'Select an active Camera B assigned to the session room.']);
            }

            $previous = OccupancyLog::query()
                ->where('session_id', $lockedSession->session_id)
                ->whereNotNull('resulting_occupancy')
                ->latest('id')
                ->value('resulting_occupancy') ?? 0;
            $resulting = $direction === 'IN' ? $previous + 1 : max(0, $previous - 1);

            return OccupancyLog::create([
                'session_id' => $lockedSession->session_id,
                'camera_id' => $authorizedCamera->camera_id,
                'direction' => $direction,
                'enter_count' => $direction === 'IN' ? 1 : 0,
                'exit_count' => $direction === 'OUT' ? 1 : 0,
                'resulting_occupancy' => $resulting,
                'observed_at' => now(),
            ]);
        });
    }
}
