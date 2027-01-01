<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\ConfirmFaceAttendanceRequest;
use App\Services\Attendance\MultiFactorAttendanceService;
use App\Services\Occupancy\AttendanceOccupancyComparisonService;
use App\Services\Occupancy\EntryAnomalyIndicatorService;
use Illuminate\Http\JsonResponse;

class FaceConfirmationController extends Controller
{
    public function store(
        ConfirmFaceAttendanceRequest $request,
        MultiFactorAttendanceService $service,
        AttendanceOccupancyComparisonService $comparisons,
        EntryAnomalyIndicatorService $entryIndicators,
    ): JsonResponse {
        $result = $service->confirm(
            $request->user(),
            $request->validated('pending_token'),
            $request->validated('descriptors') ?? [$request->validated('descriptor')],
            $request->validated('face_snapshots') ?? [],
            $request->validated('liveness') ?? [],
        );

        $payload = $result->toArray();
        if ($result->attendance) {
            $comparison = $comparisons->compare($result->attendance->session);
            $payload['comparison'] = $comparison;
            $payload['entry_indicator'] = $entryIndicators->indicate($result->attendance->session, $comparison);
        }

        return response()->json($payload, $result->httpStatus);
    }
}
