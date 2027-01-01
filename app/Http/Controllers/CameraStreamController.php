<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\Occupancy\OccupancySessionSummaryService;
use App\Services\Security\RecordArchiveService;
use App\Services\Streaming\CameraSignaling;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CameraStreamController extends Controller
{
    private function authorizeSession(Request $request, AttendanceSession $attendanceSession): void
    {
        abort_unless(config('streaming.enabled'), 404);
        abort_unless($request->isSecure() || in_array($request->getHost(), ['localhost', '127.0.0.1', '[::1]'], true), 403, 'Camera sharing requires HTTPS.');
        abort_unless(strcasecmp($request->user()->status, 'Active') === 0, 403);
        abort_unless(RecordArchiveService::exclude(User::query(), 'users', 'user_id')->whereKey($request->user()->getKey())->exists(), 403);
        app(OccupancySessionSummaryService::class)->assertInstructorOwns($request->user(), $attendanceSession);
        abort_unless($attendanceSession->status === 'open' && (! $attendanceSession->closes_at || $attendanceSession->closes_at->isFuture()), 409, 'Camera sharing requires an open attendance session.');
        abort_unless(RecordArchiveService::exclude($attendanceSession->offering()->getQuery(), 'course_offerings', 'offering_id')->where('status', 'active')->exists(), 403);
        abort_unless(RecordArchiveService::exclude($attendanceSession->room()->getQuery(), 'rooms', 'room_id')->where('status', 'Active')->exists(), 403);
        if ($attendanceSession->schedule_id) {
            abort_unless(RecordArchiveService::exclude($attendanceSession->schedule()->getQuery(), 'schedules', 'schedule_id')->active()->exists(), 403);
        }
        if (app()->isProduction()) {
            abort_unless(in_array(config('cache.default'), ['database', 'redis'], true), 503, 'Camera sharing requires shared database or Redis cache.');
        }
    }

    public function show(Request $request, AttendanceSession $attendanceSession): View
    {
        $this->authorizeSession($request, $attendanceSession);
        $attendanceSession->load('room', 'offering.course', 'offering.instructor');

        return view('streaming.viewer', ['session' => $attendanceSession]);
    }

    public function exchange(Request $request, AttendanceSession $attendanceSession, CameraSignaling $signaling): JsonResponse
    {
        $this->authorizeSession($request, $attendanceSession);
        $data = $request->validate([
            'client' => ['required', 'uuid'],
            'action' => ['required', Rule::in(['config', 'start', 'publish', 'join', 'watch', 'answer', 'leave', 'stop'])],
            'viewer' => ['required_if:action,answer', 'nullable', 'uuid'],
            'sdp' => ['required_if:action,join,answer', 'nullable', 'string', 'max:65536'],
        ]);
        if (isset($data['sdp'])) {
            abort_unless(str_starts_with($data['sdp'], 'v=0') && preg_match_all('/^m=/m', $data['sdp']) === 2 && substr_count($data['sdp'], 'm=video ') === 2
                && ! str_contains($data['sdp'], 'm=audio ') && ! str_contains($data['sdp'], 'm=application '), 422, 'Only two video-only camera tracks are supported.');
            // Laravel trims input strings; WebRTC SDP requires its final CRLF.
            $data['sdp'] = rtrim($data['sdp'])."\r\n";
        }
        $result = $data['action'] === 'config'
            ? ['iceServers' => $signaling->iceServers()]
            : $signaling->exchange($request, $attendanceSession, $data);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
