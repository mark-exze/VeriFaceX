<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AttendanceSession;
use App\Services\Occupancy\OccupancySessionSummaryService;
use App\Services\Occupancy\PresenceReconciliationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class OccupancyIdentityLinkController extends Controller
{
    public function state(
        Request $request,
        AttendanceSession $attendanceSession,
        OccupancySessionSummaryService $summaries,
        PresenceReconciliationService $presence,
    ): JsonResponse {
        $summaries->assertInstructorOwns($request->user(), $attendanceSession);

        return response()->json($presence->state($attendanceSession));
    }

    public function confirm(Request $request, PresenceReconciliationService $presence): JsonResponse
    {
        $validated = $request->validate([
            'attendance_session_id' => ['required', 'integer', 'exists:attendance_sessions,session_id'],
            'occupancy_log_id' => ['required', 'integer', 'exists:occupancy_logs,id'],
            'user_id' => ['required', 'integer', 'exists:users,user_id'],
        ]);
        $link = $presence->confirm(
            $request->user(),
            (int) $validated['attendance_session_id'],
            (int) $validated['occupancy_log_id'],
            (int) $validated['user_id'],
        );

        return response()->json([
            'link_id' => $link->id,
            'occupancy_log_id' => $link->occupancy_log_id,
            'status' => 'confirmed_by_instructor',
        ], 201);
    }
}
