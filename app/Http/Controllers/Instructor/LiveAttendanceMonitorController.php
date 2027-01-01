<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Services\Attendance\ScheduledAttendanceOccurrenceService;
use App\Services\Occupancy\AttendanceOccupancyComparisonService;
use App\Services\Occupancy\EntryAnomalyIndicatorService;
use App\Services\Occupancy\OccupancySessionSummaryService;
use App\Services\Occupancy\OperationalAttentionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LiveAttendanceMonitorController extends Controller
{
    public function redirectInstructor(
        Request $request,
        AttendanceSession $attendanceSession,
        OccupancySessionSummaryService $summaries,
        ScheduledAttendanceOccurrenceService $occurrences,
    ): RedirectResponse {
        $summaries->assertInstructorOwns($request->user(), $attendanceSession);

        if ($attendanceSession->status === 'open'
            && (config('deployment.mode') !== 'cloud' || config('deployment.browser_monitoring'))
            && $occurrences->resolveForRoomSystem($attendanceSession->room)['session']?->is($attendanceSession)) {
            return redirect()->route('instructor.monitoring-station.show', $attendanceSession->room);
        }

        return redirect()->route('instructor.attendance-sessions.show', $attendanceSession)
            ->with('error', 'This meeting is not the active session for its room. Use Live Monitoring for the current class.');
    }

    public function show(
        Request $request,
        AttendanceSession $attendanceSession,
        OccupancySessionSummaryService $summaries,
        AttendanceOccupancyComparisonService $comparisons,
        EntryAnomalyIndicatorService $entryIndicators,
        OperationalAttentionService $attention,
    ): View {
        $summaries->assertInstructorOwns($request->user(), $attendanceSession);
        $attendanceSession->load([
            'offering.course',
            'offering.section',
            'offering.instructor',
            'schedule',
            'room',
            'attendanceRecords' => fn ($query) => $query->with(['user', 'status'])->latest('check_in_at'),
            'verificationLogs' => fn ($query) => $query->with('user')->latest('verified_at'),
        ])->loadCount('attendanceRecords');

        $occupancySummary = $summaries->summarize($attendanceSession, 10);
        $comparison = $comparisons->compare($attendanceSession);
        $entryIndicator = $entryIndicators->indicate($attendanceSession, $comparison);

        if (config('deployment.mode') === 'cloud' && ! config('deployment.browser_monitoring')) {
            return view('instructor.cloud-monitor', ['session' => $attendanceSession]);
        }

        return view('instructor.live-attendance-monitor', [
            'session' => $attendanceSession,
            'occupancySummary' => $occupancySummary,
            'initialState' => [...$summaries->safeState($occupancySummary), 'comparison' => $comparison, 'entry_indicator' => $entryIndicator],
            'comparison' => $comparison,
            'entryIndicator' => $entryIndicator,
            'operationalAttention' => $attention->classify($attendanceSession, $comparison, $entryIndicator),
        ]);
    }
}
