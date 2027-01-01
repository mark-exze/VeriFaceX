<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Attendance\RecordBarcodeAttendanceRequest;
use App\Models\AttendanceSession;
use App\Models\Device;
use App\Models\Room;
use App\Services\Attendance\BarcodeAttendanceService;

class AttendanceController extends Controller
{
    public function recordBarcode(RecordBarcodeAttendanceRequest $request, BarcodeAttendanceService $service)
    {
        $validated = $request->validated();
        if (isset($validated['session_id'])) {
            $result = $service->record($request->user(), AttendanceSession::findOrFail($validated['session_id']), $validated['barcode'], $validated['device_id'] ?? null);
        } elseif (isset($validated['device_id'])) {
            $result = $service->recordAtStation($request->user(), Device::with('room')->findOrFail($validated['device_id']), $validated['barcode']);
        } else {
            $result = $service->recordAtRoom($request->user(), Room::findOrFail($validated['room_id']), $validated['barcode']);
        }

        return response()->json($result->toArray(), $result->httpStatus);
    }
}
