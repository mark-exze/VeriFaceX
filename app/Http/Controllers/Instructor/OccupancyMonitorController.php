<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Services\Occupancy\AttendanceOccupancyComparisonService;
use App\Services\Occupancy\EntryAnomalyIndicatorService;
use App\Services\Occupancy\OccupancySessionSummaryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OccupancyMonitorController extends Controller
{
    public function redirectInstructorIndex(): RedirectResponse
    {
        return redirect()->route('instructor.live-monitoring.index');
    }

    public function redirectInstructorSession(Request $request, AttendanceSession $attendanceSession, OccupancySessionSummaryService $summaries): RedirectResponse
    {
        $summaries->assertInstructorOwns($request->user(), $attendanceSession);

        return redirect()->to(route('instructor.attendance-sessions.show', $attendanceSession).'#occupancy-history');
    }

    public function index(Request $request): View|RedirectResponse
    {
        $session = AttendanceSession::query()
            ->where('status', 'open')
            ->whereHas('offering', fn ($query) => $query->when(! $request->user()->isAdministrator(), fn ($owned) => $owned->where('instructor_id', $request->user()->user_id)))
            ->orderByDesc('opens_at')
            ->first();

        if ($session) {
            return redirect()->route($request->user()->teachingRoutePrefix().'attendance-sessions.occupancy', $session);
        }

        return view('instructor.occupancy-monitor', ['summary' => null]);
    }

    public function show(
        Request $request,
        AttendanceSession $attendanceSession,
        OccupancySessionSummaryService $summaries,
        AttendanceOccupancyComparisonService $comparisons,
        EntryAnomalyIndicatorService $entryIndicators,
    ): View {
        $summaries->assertInstructorOwns($request->user(), $attendanceSession);
        $summary = $summaries->summarize($attendanceSession);
        $comparison = $comparisons->compare($attendanceSession);
        $entryIndicator = $entryIndicators->indicate($attendanceSession, $comparison);

        if (config('deployment.mode') === 'cloud' && ! config('deployment.browser_monitoring')) {
            return view('instructor.cloud-monitor', ['session' => $attendanceSession]);
        }

        return view('instructor.occupancy-monitor', [
            'summary' => $summary,
            'initialState' => [...$summaries->safeState($summary), 'comparison' => $comparison, 'entry_indicator' => $entryIndicator],
            'comparison' => $comparison,
            'entryIndicator' => $entryIndicator,
        ]);
    }

    public function state(
        Request $request,
        AttendanceSession $attendanceSession,
        OccupancySessionSummaryService $summaries,
        AttendanceOccupancyComparisonService $comparisons,
        EntryAnomalyIndicatorService $entryIndicators,
    ): JsonResponse {
        $summaries->assertInstructorOwns($request->user(), $attendanceSession);

        $comparison = $comparisons->compare($attendanceSession);

        return response()->json([
            ...$summaries->safeState($summaries->summarize($attendanceSession)),
            'comparison' => $comparison,
            'entry_indicator' => $entryIndicators->indicate($attendanceSession, $comparison),
            'last_synchronized_at' => config('deployment.mode') === 'cloud' && config('hybrid.enabled')
                ? DB::table('hybrid_event_receipts')->where('session_id', $attendanceSession->session_id)->max('received_at') : null,
        ]);
    }
}
