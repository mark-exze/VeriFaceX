<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OperationalAttentionRequest;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\Room;
use App\Models\User;
use App\Services\Occupancy\AttendanceOccupancyComparisonService;
use App\Services\Occupancy\EntryAnomalyIndicatorService;
use App\Services\Occupancy\OperationalAttentionService;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class OperationalAttentionController extends Controller
{
    public function index(
        OperationalAttentionRequest $request,
        AttendanceOccupancyComparisonService $comparisons,
        EntryAnomalyIndicatorService $entryIndicators,
        OperationalAttentionService $attention,
    ): View {
        $filters = $request->validated();
        $query = AttendanceSession::query()->with(['offering.course', 'offering.section', 'offering.instructor', 'room']);
        $query->when($filters['session_status'] ?? null, fn ($q, $status) => $q->where('status', $status));
        $query->when($filters['course_id'] ?? null, fn ($q, $id) => $q->whereHas('offering', fn ($offerings) => $offerings->where('course_id', $id)));
        $query->when($filters['instructor_id'] ?? null, fn ($q, $id) => $q->whereHas('offering', fn ($offerings) => $offerings->where('instructor_id', $id)));
        $query->when($filters['room_id'] ?? null, fn ($q, $id) => $q->where('room_id', $id));
        $query->when($filters['date_from'] ?? null, fn ($q, $date) => $q->whereDate('session_date', '>=', $date));
        $query->when($filters['date_to'] ?? null, fn ($q, $date) => $q->whereDate('session_date', '<=', $date));

        $allSessions = $query->latest('session_date')->latest('opens_at')->get();
        $sessionComparisons = $comparisons->compareManyFromLatestOccupancy($allSessions);
        $sessionEntryIndicators = $entryIndicators->indicateMany($allSessions, $sessionComparisons);
        $sessionAttention = $attention->classifyMany($allSessions, $sessionComparisons, $sessionEntryIndicators);
        $counts = collect(OperationalAttentionService::STATUSES)
            ->mapWithKeys(fn ($status) => [$status => $sessionAttention->where('status', $status)->count()]);

        $priority = ['needs_review' => 0, 'pending' => 1, 'no_data' => 2, 'clear' => 3];
        $filtered = $allSessions
            ->when($filters['attention_status'] ?? null, fn ($sessions, $status) => $sessions->filter(fn ($session) => $sessionAttention[$session->session_id]['status'] === $status))
            ->sortBy(fn ($session) => $priority[$sessionAttention[$session->session_id]['status']])
            ->values();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = \App\Support\PageSize::resolve(15);
        $sessions = new LengthAwarePaginator($filtered->forPage($page, $perPage), $filtered->count(), $perPage, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        return view('admin.operational-attention', compact('sessions', 'sessionAttention', 'counts') + [
            'courses' => Course::orderBy('course_code')->get(),
            'instructors' => User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Instructor'))->orderBy('last_name')->get(),
            'rooms' => Room::orderBy('room_name')->get(),
        ]);
    }
}
