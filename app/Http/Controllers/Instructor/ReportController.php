<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\CourseOffering;
use App\Services\Reporting\InstructorScheduleActivityReportService;
use App\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request, InstructorScheduleActivityReportService $activityReports)
    {
        $filters = $this->filters($request);
        $events = $activityReports->events(Auth::user()->isAdministrator() ? null : Auth::id(), $filters);
        $perPage = PageSize::resolve(25);

        $page = min(max(1, (int) $request->query('page', 1)), max(1, (int) ceil($events->count() / $perPage)));
        $timeline = new LengthAwarePaginator($events->forPage($page, $perPage)->values(), $events->count(), $perPage, $page, [
            'path' => $request->url(),
            'query' => $filters,
        ]);

        return view('instructor.reports', [
            'timeline' => $timeline,
            'attendanceOutcomes' => $events->where('kind', 'attendance')->countBy('result'),
            'offerings' => $this->offerings(),
            'filters' => $filters,
            'chartData' => $this->chartData($events),
            'summary' => $this->summary($events),
            'events' => $timeline->getCollection(),
            'matchingEventCount' => $events->count(),
            'retentionMonths' => (int) config('attendance.report_retention_months', 6),
        ]);
    }

    public function semesterSummary(Request $request, InstructorScheduleActivityReportService $activityReports)
    {
        $filters = $this->filters($request);
        $rows = $activityReports->attendanceSummary($request->user()->isAdministrator() ? null : $request->user()->getKey(), $filters);
        $perPage = PageSize::resolve(25);
        $page = min(max(1, $request->integer('page', 1)), max(1, (int) ceil($rows->count() / $perPage)));

        return view('instructor.semester-summary', [
            'filters' => $filters,
            'offerings' => $this->offerings(),
            'retentionMonths' => (int) config('attendance.report_retention_months', 6),
            'semesterRows' => new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page, ['path' => $request->url(), 'query' => $filters]),
        ]);
    }

    public function semesterDetails(Request $request, CourseOffering $offering, int $student, InstructorScheduleActivityReportService $activityReports)
    {
        abort_unless($request->user()->isAdministrator() || $offering->instructor_id === $request->user()->getKey(), 403);
        abort_unless($request->user()->isAdministrator() || $offering->instructor_id === $request->user()->getKey(), 403);
        $filters = $this->filters($request);
        $records = $activityReports->attendanceDetails($request->user()->isAdministrator() ? null : $request->user()->getKey(), $offering->getKey(), $student, $filters);
        abort_if($records->total() === 0, 404, 'No attendance records match the selected student and report period.');
        $timezone = config('attendance.schedule_timezone');

        return response()->json([
            'records' => $records->getCollection()->map(fn (AttendanceRecord $record) => [
                'date' => $record->session->session_date->format('Y-m-d'),
                'time' => $record->check_in_at?->timezone($timezone)->format('g:i:s A') ?? 'Not recorded',
                'status' => $record->status?->status_name ?? 'Unknown',
                'course' => $offering->course->course_code,
                'section' => $offering->section?->display_name ?? 'No section',
                'session' => $record->session_id,
                'room' => $record->session->room?->room_name ?? 'No room',
            ])->values(),
            'page' => $records->currentPage(), 'last_page' => $records->lastPage(), 'total' => $records->total(), 'timezone' => $timezone,
        ]);
    }

    public function csv(Request $request, InstructorScheduleActivityReportService $activityReports): StreamedResponse
    {
        $filters = $this->filters($request);
        if ($request->query('format') === 'semester') {
            $rows = $activityReports->attendanceSummary(Auth::user()->isAdministrator() ? null : Auth::id(), $filters);

            return response()->streamDownload(function () use ($rows): void {
                $output = fopen('php://output', 'wb');
                fputcsv($output, ['Student ID', 'Student', 'Academic year', 'Semester', 'Course', 'Section', 'Present', 'Late', 'Recorded absences', 'Recorded sessions']);
                foreach ($rows as $row) {
                    $this->writeCsvRow($output, array_map(fn ($key) => $row[$key], ['student_id', 'student', 'academic_year', 'semester', 'course', 'section', 'present', 'late', 'absent', 'recorded']));
                }
                fclose($output);
            }, 'semester-attendance-summary-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }
        $events = $activityReports->events(Auth::user()->isAdministrator() ? null : Auth::id(), $filters);

        if ($request->query('format') === 'summary') {
            return $this->studentSummaryCsv($events);
        }

        return response()->streamDownload(function () use ($events): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['Date', 'Time', 'Course', 'Section', 'Room', 'Activity', 'Result', 'Student ID', 'Student', 'Details', 'Session ID', 'Timezone']);
            foreach ($events as $event) {
                $row = [
                    $event['occurred_at']?->timezone(config('attendance.schedule_timezone'))->format('Y-m-d') ?? '',
                    $event['occurred_at']?->timezone(config('attendance.schedule_timezone'))->format('H:i:s') ?? '',
                    $event['course_code'],
                    $event['section'],
                    $event['room'],
                    $event['kind_label'],
                    $event['result'],
                    $event['student_id'] ?? '',
                    $event['student_name'] ?? '',
                    $event['detail'],
                    $event['session_id'],
                    config('attendance.schedule_timezone'),
                ];
                $this->writeCsvRow($output, $row);
            }
            fclose($output);
        }, 'instructor-schedule-activity-report-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function studentSummaryCsv(Collection $events): StreamedResponse
    {
        $students = $events->filter(fn ($event) => filled($event['student_id']))
            ->groupBy('student_id')
            ->sortBy(fn (Collection $rows) => $rows->first()['student_name']);

        return response()->streamDownload(function () use ($students): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, ['Student ID', 'Student', 'Courses / Sections', 'Present', 'Late', 'Recorded absences', 'Barcode accepted', 'Barcode attempts', 'Face matched', 'Face attempts', 'Face mismatches', 'Not enrolled checks', 'Linked entries', 'Linked exits']);
            foreach ($students as $id => $rows) {
                $attendance = $rows->where('kind', 'attendance')->unique('session_id')->countBy('result');
                $barcode = $rows->where('kind', 'barcode');
                $face = $rows->where('kind', 'face');
                $this->writeCsvRow($output, [
                    $id,
                    $rows->first()['student_name'],
                    $rows->map(fn ($event) => $event['course_code'].' / '.$event['section'])->unique()->sort()->implode('; '),
                    $attendance->get('Present', 0),
                    $attendance->get('Late', 0),
                    $attendance->get('Absent', 0),
                    $barcode->whereIn('result', ['Barcode accepted', 'Not enrolled'])->count(),
                    $barcode->count(),
                    $face->whereIn('result', ['Face matched', 'Not enrolled'])->count(),
                    $face->count(),
                    $face->where('result', 'Face mismatch')->count(),
                    $rows->where('result', 'Not enrolled')->count(),
                    $rows->where('kind', 'entry')->count(),
                    $rows->where('kind', 'exit')->count(),
                ]);
            }
            fclose($output);
        }, 'instructor-student-summary-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function writeCsvRow($output, array $row): void
    {
        fputcsv($output, array_map(
            fn ($value) => is_string($value) && preg_match('/^(?:\s*[=+@-]|[\t\r\n])/', $value) ? "'".$value : $value,
            $row
        ));
    }

    private function filters(Request $request): array
    {
        $offerings = $this->offerings();
        foreach (['activity', 'level'] as $field) {
            $value = $request->query($field);
            if (is_string($value)) {
                $request->merge([$field => $value === '' ? [] : [$value]]);
            }
        }

        return $request->validate([
            'offering_ids' => ['nullable', 'array'],
            'offering_ids.*' => [
                'integer',
                Rule::exists('course_offerings', 'offering_id')->when(! Auth::user()->isAdministrator(), fn ($rule) => $rule->where('instructor_id', Auth::id())),
            ],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'activity' => ['nullable', 'array'],
            'activity.*' => ['required', Rule::in(['barcode', 'face', 'attendance', 'entry', 'exit', 'alert'])],
            'level' => ['nullable', 'array'],
            'level.*' => ['required', Rule::in(['success', 'info', 'warning', 'alert'])],
            'search' => ['nullable', 'string', 'max:100'],
            'academic_year' => ['nullable', 'string', Rule::in($offerings->pluck('academic_year')->unique()->all())],
            'semester' => ['nullable', 'string', Rule::in($offerings->pluck('semester')->unique()->all())],
            'course_id' => ['nullable', 'integer', Rule::in($offerings->pluck('course_id')->unique()->all())],
            'section_id' => ['nullable', 'integer', Rule::in($offerings->pluck('section_id')->filter()->unique()->all())],
            'retention' => ['nullable', Rule::in(['recent', 'archive', 'all'])],
            'sort' => ['nullable', Rule::in(['student', 'term', 'course'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
    }

    private function offerings(): Collection
    {
        return CourseOffering::query()
            ->when(! Auth::user()->isAdministrator(), fn ($query) => $query->where('instructor_id', Auth::id()))
            ->with(['course', 'section'])
            ->orderByDesc('academic_year')
            ->get();
    }

    private function summary(Collection $events): array
    {
        return [
            'All Activity' => $events->count(),
            'Barcode Scans' => $events->where('kind', 'barcode')->count(),
            'Face Checks' => $events->where('kind', 'face')->count(),
            'Attendance' => $events->where('kind', 'attendance')->count(),
            'Entries / Exits' => $events->where('kind', 'entry')->count().' / '.$events->where('kind', 'exit')->count(),
            'Alerts' => $events->where('level', 'alert')->count(),
        ];
    }

    private function chartData(Collection $events): array
    {
        $groups = $events->sortBy('occurred_at')->groupBy(
            fn (array $event) => $event['occurred_at']->timezone(config('attendance.schedule_timezone'))->toDateString()
        );
        $series = [
            'Barcode' => fn (Collection $items) => $items->where('kind', 'barcode')->count(),
            'Face' => fn (Collection $items) => $items->where('kind', 'face')->count(),
            'Attendance' => fn (Collection $items) => $items->where('kind', 'attendance')->count(),
            'Entries' => fn (Collection $items) => $items->where('kind', 'entry')->count(),
            'Exits' => fn (Collection $items) => $items->where('kind', 'exit')->count(),
            'System Alerts' => fn (Collection $items) => $items->where('kind', 'alert')->count(),
        ];

        return [
            'labels' => $groups->keys()->values(),
            'datasets' => collect($series)->map(fn (callable $count, string $label) => [
                'label' => $label,
                'data' => $groups->map($count)->values(),
            ])->values(),
        ];
    }
}
