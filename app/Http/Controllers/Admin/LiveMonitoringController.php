<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Services\Attendance\ScheduledAttendanceOccurrenceService;
use App\Services\Monitoring\AdminRoomState;
use App\Services\Occupancy\AttendanceOccupancyComparisonService;
use App\Services\Occupancy\EntryAnomalyIndicatorService;
use App\Services\Occupancy\OccupancySessionSummaryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LiveMonitoringController extends Controller
{
    public function index(ScheduledAttendanceOccurrenceService $occurrences): View
    {
        $rooms = $this->monitorableRooms()->get();
        $contexts = $rooms->mapWithKeys(fn (Room $room): array => [
            $room->room_id => $occurrences->resolveForRoomSystem($room),
        ]);

        return view('admin.live-monitoring', compact('rooms', 'contexts'));
    }

    public function show(
        Room $room,
        ScheduledAttendanceOccurrenceService $occurrences,
        OccupancySessionSummaryService $summaries,
        AttendanceOccupancyComparisonService $comparisons,
        EntryAnomalyIndicatorService $entryIndicators,
    ): View {
        abort_unless($this->monitorableRooms()->whereKey($room->room_id)->exists(), 404);
        $room->load([
            'devices' => fn ($query) => $query->where('status', 'Active'),
            'cameras' => fn ($query) => $query->where('status', 'Active')->where('camera_type', 'line_crossing'),
        ]);
        $resolution = $occurrences->resolveForRoomSystem($room);
        $session = $resolution['session'];
        $summary = $session ? $summaries->summarize($session, 10) : null;
        $comparison = $session ? $comparisons->compare($session) : null;

        if ($session) {
            $session->load([
                'offering.course', 'offering.section', 'offering.instructor', 'schedule',
                'attendanceRecords' => fn ($query) => $query->with(['user', 'status'])->latest('check_in_at')->limit(10),
            ]);
        }

        return view('admin.live-monitoring-show', [
            'room' => $room,
            'monitoringState' => app(AdminRoomState::class)->snapshot($room),
            'session' => $session,
            'schedule' => $resolution['schedule'],
            'classContext' => $resolution['status'],
            'summary' => $summary,
            'comparison' => $comparison,
            'entryIndicator' => $session ? $entryIndicators->indicate($session, $comparison) : null,
        ]);
    }

    public function state(Request $request, Room $room, AdminRoomState $state): JsonResponse
    {
        abort_unless($this->monitorableRooms()->whereKey($room->room_id)->exists(), 404);
        $data = $request->validate(['page' => ['nullable', 'integer', 'between:1,5']]);

        $snapshot = $state->snapshot($room, (int) ($data['page'] ?? 1));
        $version = $snapshot;
        unset($version['updated_at']);
        $etag = hash('sha256', json_encode([$request->user()->getKey(), $request->fullUrl(), $version], JSON_THROW_ON_ERROR));
        $response = response()->json($snapshot)->header('Cache-Control', 'private, no-store, max-age=0')->setEtag($etag);
        $response->isNotModified($request);

        return $response;
    }

    private function monitorableRooms(): Builder
    {
        return Room::query()
            ->where('status', 'Active')
            ->where(fn ($query) => $query->whereHas('devices', fn ($devices) => $devices->where('status', 'Active'))
                ->orWhereHas('cameras', fn ($cameras) => $cameras->where('status', 'Active')))
            ->with([
                'devices' => fn ($query) => $query->where('status', 'Active'),
                'cameras' => fn ($query) => $query->where('status', 'Active')->where('camera_type', 'line_crossing'),
            ])
            ->orderBy('room_name');
    }
}
