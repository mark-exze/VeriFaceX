<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\Camera;
use App\Models\Room;
use App\Services\Attendance\ScheduledAttendanceOccurrenceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MonitoringStationController extends Controller
{
    public function index(Request $request, ScheduledAttendanceOccurrenceService $occurrences): View|RedirectResponse
    {
        $rooms = Room::query()
            ->whereHas('schedules', fn ($schedules) => $schedules
                ->active()
                ->whereHas('offering', fn ($query) => $query
                    ->when(! $request->user()->isAdministrator(), fn ($owned) => $owned->where('instructor_id', $request->user()->user_id))
                    ->where('status', 'active')))
            ->with([
                'devices' => fn ($query) => $query->where('status', 'Active'),
                'cameras' => fn ($query) => $query->where('status', 'Active')->where('camera_type', 'line_crossing'),
            ])
            ->orderBy('room_name')
            ->get();

        if ($rooms->count() === 1) {
            return redirect()->route($request->user()->teachingRoutePrefix().'monitoring-station.show', $rooms->first());
        }

        $contexts = $rooms->mapWithKeys(fn (Room $room): array => [
            $room->room_id => $occurrences->resolveForRoom($request->user(), $room),
        ]);

        return view('instructor.live-monitoring', compact('rooms', 'contexts'));
    }

    public function show(Request $request, Room $room, ScheduledAttendanceOccurrenceService $occurrences): View
    {
        $room->load(['devices' => fn ($query) => $query->where('status', 'Active')]);
        $authorized = $room->schedules()->active()->whereHas('offering', fn ($query) => $query
            ->when(! $request->user()->isAdministrator(), fn ($owned) => $owned->where('instructor_id', $request->user()->user_id))
            ->where('status', 'active'))->exists();

        if (! $authorized) {
            throw new AuthorizationException('You are not authorized to monitor this room.');
        }

        if (config('deployment.mode') === 'cloud' && ! config('deployment.browser_monitoring')) {
            $session = AttendanceSession::where('room_id', $room->room_id)
                ->whereHas('offering', fn ($q) => $q->when(! $request->user()->isAdministrator(), fn ($q) => $q->where('instructor_id', $request->user()->user_id)))
                ->latest('session_id')->first();

            return view('instructor.cloud-monitor', compact('session'));
        }

        Camera::updateOrCreate(
            [
                'room_id' => $room->room_id,
                'camera_name' => 'Browser Camera B',
                'camera_type' => 'line_crossing',
            ],
            [
                'ip_address' => null,
                'status' => 'Active',
            ],
        );
        $room->load(['cameras' => fn ($query) => $query->where('status', 'Active')->where('camera_type', 'line_crossing')]);

        $resolution = $occurrences->resolveForRoom($request->user(), $room);

        return view('instructor.monitoring-station', [
            'room' => $room,
            'device' => $room->devices->first(),
            'cameras' => $room->cameras,
            'session' => $resolution['session'],
            'classContext' => $resolution['status'],
            'initialState' => [
                'session_id' => $resolution['session']?->session_id,
                'monitoring_eligible' => true,
                'current_occupancy' => 0,
                'has_occupancy_data' => false,
                'total_entries' => 0,
                'total_exits' => 0,
                'recent_events' => [],
                'comparison' => ['attendance_count' => 0, 'occupancy_count' => null, 'difference' => null, 'status' => 'no_occupancy_data'],
                'entry_indicator' => ['status' => 'no_occupancy_data', 'magnitude' => 0],
            ],
        ]);
    }
}
