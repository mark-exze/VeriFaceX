<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AttendanceMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminReportRequest;
use App\Models\AttendanceStatus;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\User;
use App\Services\Occupancy\AttendanceOccupancyComparisonService;
use App\Services\Occupancy\EntryAnomalyIndicatorService;
use App\Services\Occupancy\OccupancySessionSummaryService;
use App\Services\Reporting\AdminReportService;
use App\Services\Reporting\SystemAuditTrailService;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(
        AdminReportRequest $request,
        AdminReportService $reports,
        OccupancySessionSummaryService $occupancySummaries,
        AttendanceOccupancyComparisonService $comparisons,
        EntryAnomalyIndicatorService $entryIndicators,
        SystemAuditTrailService $auditTrail,
    ): View {
        $filters = $request->validated();
        $reportType = $filters['report'] ?? 'attendance';
        $viewData = [
            'reportType' => $reportType,
            'filters' => $filters,
            'generatedAt' => now(),
            'periodLabel' => ($filters['date_from'] ?? null) || ($filters['date_to'] ?? null)
                ? trim(($filters['date_from'] ?? 'Beginning').' to '.($filters['date_to'] ?? 'Latest'))
                : 'All Available Records',
            ...$this->filterOptions(),
        ];

        if ($reportType === 'audit') {
            $viewData += [
                'auditEvents' => $auditTrail->paginate($filters, \App\Support\PageSize::resolve(25)),
                'metrics' => $auditTrail->summary($filters),
            ];
        } elseif ($reportType === 'sessions') {
            $sessions = $reports->sessionQuery($filters)
                ->latest('session_date')
                ->latest('opens_at')
                ->paginate(\App\Support\PageSize::resolve(15))
                ->withQueryString();
            $summaries = $occupancySummaries->summarizeMany($sessions->getCollection());
            $sessionComparisons = $comparisons->compareMany($sessions->getCollection(), $summaries);
            $indicators = $entryIndicators->indicateMany($sessions->getCollection(), $sessionComparisons);

            $viewData += [
                'sessions' => $sessions,
                'sessionSummaries' => $summaries,
                'sessionComparisons' => $sessionComparisons,
                'sessionEntryIndicators' => $indicators,
                'metrics' => [
                    ...$reports->sessionBaseMetrics($filters),
                    ...$reports->pageSessionMetrics($sessionComparisons, $indicators),
                ],
            ];
        } else {
            $viewData += [
                'attendanceRecords' => $reports->attendanceQuery($filters)
                    ->latest('check_in_at')
                    ->paginate(\App\Support\PageSize::resolve(20))
                    ->withQueryString(),
                'metrics' => $reports->attendanceMetrics($filters),
            ];
        }

        return view('admin.reports', $viewData);
    }

    private function filterOptions(): array
    {
        return [
            'courses' => Course::orderBy('course_code')->get(),
            'offerings' => CourseOffering::with(['course', 'section'])->orderByDesc('academic_year')->get(),
            'instructors' => User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Instructor'))->orderBy('last_name')->get(),
            'students' => User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->orderBy('last_name')->get(),
            'attendanceStatuses' => AttendanceStatus::orderBy('status_name')->get(),
            'attendanceMethods' => AttendanceMethod::cases(),
            'auditUsers' => User::with('role')->orderBy('last_name')->orderBy('first_name')->get(),
            'auditCategories' => SystemAuditTrailService::CATEGORIES,
        ];
    }
}
