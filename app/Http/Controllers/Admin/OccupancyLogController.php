<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\OccupancyLog;
use App\Models\Room;
use App\Services\Occupancy\AttendanceOccupancyComparisonService;
use App\Services\Occupancy\EntryAnomalyIndicatorService;
use App\Services\Occupancy\OccupancySessionSummaryService;
use App\Services\Occupancy\OperationalAttentionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OccupancyLogController extends Controller
{
    public function index(
        Request $request,
        OccupancySessionSummaryService $summaries,
        AttendanceOccupancyComparisonService $comparisons,
        EntryAnomalyIndicatorService $entryIndicators,
        OperationalAttentionService $attention,
    ): View {
        $query = AttendanceSession::query()
            ->whereHas('occupancyLogs', fn ($events) => $events->whereNotNull('resulting_occupancy'))
            ->with(['offering.course', 'offering.section', 'offering.instructor', 'room']);

        $query->when($request->integer('session_id'), fn ($sessions, $id) => $sessions->whereKey($id));
        $query->when($request->integer('course_id'), fn ($sessions, $id) => $sessions->whereHas('offering', fn ($offerings) => $offerings->where('course_id', $id)));
        $query->when($request->integer('room_id'), fn ($sessions, $id) => $sessions->where('room_id', $id));
        $query->when($request->input('date'), fn ($sessions, $date) => $sessions->whereDate('session_date', $date));

        $sessions = $query->latest('session_date')->latest('opens_at')->paginate(\App\Support\PageSize::resolve(15))->withQueryString();
        $sessionSummaries = $summaries->summarizeMany($sessions->getCollection());
        $sessionComparisons = $comparisons->compareMany($sessions->getCollection(), $sessionSummaries);
        $sessionEntryIndicators = $entryIndicators->indicateMany($sessions->getCollection(), $sessionComparisons);
        $sessionAttention = $attention->classifyMany($sessions->getCollection(), $sessionComparisons, $sessionEntryIndicators);

        $directLogs = collect();
        if (! $request->filled('session_id') && ! $request->filled('course_id')) {
            $directLogs = OccupancyLog::query()
                ->whereNull('session_id')
                ->whereNotNull('resulting_occupancy')
                ->with(['camera.room', 'entryEvidence'])
                ->when($request->integer('room_id'), fn ($events, $id) => $events->whereHas('camera', fn ($cameras) => $cameras->where('room_id', $id)))
                ->when($request->input('date'), fn ($events, $date) => $events->whereDate('observed_at', $date))
                ->latest('observed_at')
                ->limit(100)
                ->get();
        }

        return view('admin.occupancy-logs', [
            'sessions' => $sessions,
            'sessionSummaries' => $sessionSummaries,
            'sessionComparisons' => $sessionComparisons,
            'sessionEntryIndicators' => $sessionEntryIndicators,
            'sessionAttention' => $sessionAttention,
            'directLogs' => $directLogs,
            'courses' => Course::whereHas('offerings.attendanceSessions.occupancyLogs')->orderBy('course_code')->get(),
            'rooms' => Room::where(fn ($query) => $query
                ->whereHas('sessions.occupancyLogs')
                ->orWhereHas('cameras.occupancyLogs', fn ($events) => $events->whereNull('session_id')))
                ->orderBy('room_name')
                ->get(),
        ]);
    }
}
