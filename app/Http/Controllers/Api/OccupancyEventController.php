<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Occupancy\StoreOccupancyEventRequest;
use App\Models\AttendanceSession;
use App\Models\Camera;
use App\Services\Occupancy\AttendanceOccupancyComparisonService;
use App\Services\Occupancy\EntryAnomalyIndicatorService;
use App\Services\Occupancy\OccupancyEventService;
use App\Services\Occupancy\OccupancySessionSummaryService;
use Illuminate\Http\JsonResponse;

class OccupancyEventController extends Controller
{
    public function store(
        StoreOccupancyEventRequest $request,
        OccupancyEventService $service,
        OccupancySessionSummaryService $summaries,
        AttendanceOccupancyComparisonService $comparisons,
        EntryAnomalyIndicatorService $entryIndicators,
    ): JsonResponse {
        $validated = $request->validated();
        $event = isset($validated['attendance_session_id'])
            ? $service->record($request->user(), AttendanceSession::findOrFail($validated['attendance_session_id']), Camera::findOrFail($validated['camera_id']), $validated['direction'])
            : $service->recordAtStation($request->user(), Camera::findOrFail($validated['camera_id']), $validated['direction']);

        if (! $event->session_id) {
            return response()->json([
                'success' => true,
                'direction' => $event->direction,
                'current_occupancy' => $event->resulting_occupancy,
                'occupancy_log_id' => $event->getKey(),
                'observed_at' => $event->observed_at->toIso8601String(),
                'class_context' => 'no_eligible_class',
            ], 201);
        }

        $summary = $summaries->safeState($summaries->summarize($event->session));
        $comparison = $comparisons->compareWithOccupancy($event->session, $event->resulting_occupancy);

        return response()->json([
            'success' => true,
            'direction' => $event->direction,
            'current_occupancy' => $event->resulting_occupancy,
            'occupancy_log_id' => $event->getKey(),
            'total_entries' => $summary['total_entries'],
            'total_exits' => $summary['total_exits'],
            'observed_at' => $event->observed_at->toIso8601String(),
            'comparison' => $comparison,
            'entry_indicator' => $entryIndicators->indicate($event->session, $comparison),
        ], 201);
    }
}
