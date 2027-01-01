<?php

namespace App\Http\Controllers;

use App\Enums\EnrollmentStatus;
use App\Http\Requests\Instructor\CourseOfferingRequest;
use App\Http\Requests\Instructor\StoreAttendanceSessionRequest;
use App\Models\AcademicSection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\SystemLog;
use App\Models\User;
use App\Rules\InstitutionalEmail;
use App\Services\Academics\AcademicSectionResolver;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Attendance\ScheduledAttendanceOccurrenceService;
use App\Services\Occupancy\AttendanceOccupancyComparisonService;
use App\Services\Occupancy\EntryAnomalyIndicatorService;
use App\Services\Occupancy\OccupancySessionSummaryService;
use App\Services\Occupancy\OperationalAttentionService;
use App\Services\Security\RecordArchiveService;
use App\Services\Students\StudentDataSanitizer;
use App\Support\PageSize;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class InstructorController extends Controller
{
    public function schedule(Request $request)
    {
        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $schedules = Schedule::active()->whereHas('offering', fn ($q) => $q->where('instructor_id', $request->user()->user_id)->where('status', 'active'))
            ->with(['offering.course', 'offering.section', 'room'])->get()
            ->sortBy(fn ($meeting) => sprintf('%d-%s', array_search($meeting->day_of_week, $days), $meeting->start_time));

        return view('instructor.schedule', compact('schedules'));
    }

    public function dashboard(ScheduledAttendanceOccurrenceService $occurrences)
    {
        $instructor = Auth::user();
        $campusNow = $occurrences->campusTime();
        $today = $campusNow->toDateString();
        $offerings = $this->ownedOfferings($instructor->user_id)
            ->with([
                'course',
                'section',
                'schedules' => fn ($query) => $query->active()->with('room'),
                'attendanceSessions' => fn ($query) => $query->whereDate('session_date', $today),
            ])
            ->withCount(['enrollments', 'attendanceSessions'])
            ->get();
        $todayDay = $campusNow->format('l');
        $offerings->flatMap->schedules->where('day_of_week', $todayDay)
            ->each(fn (Schedule $schedule) => $occurrences->occurrenceForSchedule($schedule, $campusNow));
        $offerings->load(['attendanceSessions' => fn ($query) => $query->whereDate('session_date', $today)]);
        $todayClasses = $offerings->map(fn ($offering) => [
            'offering' => $offering,
            'schedules' => $offering->schedules->where('day_of_week', $todayDay),
            'sessions' => $offering->attendanceSessions,
        ])->filter(fn ($item) => $item['schedules']->isNotEmpty() || $item['sessions']->isNotEmpty());
        $totalCourses = $offerings->count();
        $totalStudents = Enrollment::whereIn('offering_id', $offerings->pluck('offering_id'))
            ->where('status', EnrollmentStatus::Active->value)
            ->distinct()
            ->count('student_id');
        $activeSessions = AttendanceSession::whereIn('course_offering_id', $offerings->pluck('offering_id'))->where('status', 'open')->count();
        $scheduledSessions = AttendanceSession::whereIn('course_offering_id', $offerings->pluck('offering_id'))->where('status', 'scheduled')->count();
        $attendanceCount = AttendanceRecord::whereHas('session.offering', fn ($query) => $query->where('instructor_id', $instructor->user_id))
            ->whereDate('check_in_at', $today)
            ->count();
        $analyticsRecords = AttendanceRecord::with(['status', 'session.offering.course'])
            ->whereHas('session.offering', fn ($query) => $query->where('instructor_id', $instructor->user_id))
            ->where('check_in_at', '>=', $campusNow->startOfDay()->subDays(6))
            ->get();
        $attendanceTrend = collect(range(6, 0))->map(function (int $daysAgo) use ($analyticsRecords, $campusNow): array {
            $date = $campusNow->startOfDay()->subDays($daysAgo);

            return [
                'label' => $date->format('D'),
                'date' => $date->format('M j'),
                'count' => $analyticsRecords->filter(fn (AttendanceRecord $record) => $record->check_in_at?->isSameDay($date))->count(),
            ];
        });
        $attendanceBreakdown = collect(['Present', 'Late', 'Absent'])->mapWithKeys(fn (string $status): array => [
            $status => $analyticsRecords->filter(fn (AttendanceRecord $record) => strcasecmp($record->status?->status_name ?? '', $status) === 0)->count(),
        ]);
        $offeringActivity = $offerings->map(function (CourseOffering $offering) use ($analyticsRecords): array {
            return [
                'label' => $offering->course->course_code,
                'title' => $offering->course->course_title,
                'count' => $analyticsRecords->filter(fn (AttendanceRecord $record) => $record->session?->course_offering_id === $offering->offering_id)->count(),
            ];
        })->sortByDesc('count')->take(6)->values();

        return view('instructor.dashboard', compact('offerings', 'todayClasses', 'totalCourses', 'totalStudents', 'activeSessions', 'scheduledSessions', 'attendanceCount', 'attendanceTrend', 'attendanceBreakdown', 'offeringActivity'));
    }

    public function courses(Request $request)
    {
        $search = $request->string('search')->toString();
        $query = $this->ownedOfferings(Auth::id())
            ->with(['course', 'section', 'schedules.room', 'instructor'])
            ->withCount('enrollments');
        if ($search !== '') {
            $query->whereHas('course', fn ($course) => $course->where('course_code', 'like', "%{$search}%")->orWhere('course_title', 'like', "%{$search}%"));
        }
        $offerings = $request->user()->isAdministrator() ? collect() : $query->latest()->get();
        $instructors = $request->user()->isAdministrator()
            ? User::where('status', 'Active')->whereHas('role', fn ($query) => $query->where('role_name', 'Instructor'))->orderBy('last_name')->get()
            : collect();
        $courses = Course::active()->orderBy('course_code')->get();
        $sections = RecordArchiveService::exclude(AcademicSection::query(), 'academic_sections', 'section_id')->orderBy('program')->orderBy('year_level')->orderBy('section')->get();
        $rooms = Room::where('status', 'Active')->orderBy('building_name')->orderBy('room_name')->get();

        if (! $request->user()->isAdministrator()) {
            $sectionSummaries = $offerings->groupBy(fn ($offering) => $offering->section_id ?? 'unassigned')->map(function ($items) {
                return [
                    'section' => $items->first()->section,
                    'key' => $items->first()->section_id ?? 'unassigned',
                    'courses' => $items->pluck('course_id')->unique()->count(),
                    'students' => Enrollment::whereIn('offering_id', $items->pluck('offering_id'))->where('status', 'active')->distinct()->count('student_id'),
                ];
            });
        }

        return view('instructor.courses', compact('offerings', 'search', 'courses', 'sections', 'rooms', 'instructors') + ['sectionSummaries' => $sectionSummaries ?? collect()]);
    }

    public function sectionCourses(Request $request, string $section)
    {
        abort_unless($section === 'unassigned' || ctype_digit($section), 404);
        $offerings = $this->ownedOfferings($request->user()->user_id)
            ->when($section === 'unassigned', fn ($q) => $q->whereNull('section_id'), fn ($q) => $q->where('section_id', $section))
            ->with(['course', 'section', 'schedules.room'])->withCount(['enrollments' => fn ($q) => $q->where('status', 'active')])->get();
        abort_if($offerings->isEmpty(), 404);

        return view('instructor.section-courses', ['offerings' => $offerings, 'section' => $offerings->first()->section]);
    }

    public function storeCourse(CourseOfferingRequest $request, AcademicSectionResolver $sections)
    {
        $created = $this->saveOffering($this->resolveSection($request->validated(), $sections));
        if ($request->user()->isAdministrator()) {
            return redirect()->route('admin.course-offerings', ['section' => $created->section_id ?? 'unassigned', 'offering' => $created->offering_id])->with('success', 'Course offering created successfully.');
        }

        return back()->with('success', 'Course offering created successfully.');
    }

    public function updateCourse(CourseOfferingRequest $request, $course, AcademicSectionResolver $sections)
    {
        $offering = $this->ownedOfferings(Auth::id())->findOrFail($course);
        $saved = $this->saveOffering($this->resolveSection($request->validated(), $sections), $offering);
        if ($request->user()->isAdministrator()) {
            return redirect()->route('admin.course-offerings', ['section' => $saved->section_id ?? 'unassigned', 'offering' => $saved->offering_id])->with('success', 'Course offering updated successfully.');
        }

        return redirect()->route('instructor.courses.section', $saved->section_id ?? 'unassigned')->with('success', 'Course offering updated successfully.');
    }

    public function deactivateCourse($course)
    {
        return DB::transaction(function () use ($course) {
            $offering = $this->ownedOfferings(Auth::id())->lockForUpdate()->findOrFail($course);
            if ($offering->status->value !== 'active' || $offering->attendanceSessions()->where('status', 'open')->exists()) {
                return back()->with('error', 'Only active offerings without an open attendance session can be deactivated.');
            }

            $offering->update(['status' => 'inactive']);

            return back()->with('success', 'Course offering deactivated.');
        });
    }

    public function reactivateCourse($course)
    {
        return DB::transaction(function () use ($course) {
            $offering = $this->ownedOfferings(Auth::id())->lockForUpdate()->findOrFail($course);
            if ($offering->status->value !== 'inactive') {
                return back()->with('error', 'Only inactive course offerings can be reactivated.');
            }

            foreach ($offering->schedules()->active()->with('room')->get() as $schedule) {
                $schedule->setRelation('offering', $offering);
                if ($schedule->room?->status !== 'Active' || $this->activeScheduleConflicts($schedule)->isNotEmpty()) {
                    return back()->with('error', 'Resolve inactive rooms or overlapping meetings before reactivating this offering.');
                }
            }

            $offering->update(['status' => 'active']);

            return back()->with('success', 'Course offering reactivated.');
        });
    }

    public function deleteCourse($course)
    {
        return DB::transaction(function () use ($course) {
            $offering = $this->ownedOfferings(Auth::id())->lockForUpdate()->findOrFail($course);
            $section = $offering->section_id;
            app(RecordArchiveService::class)->archive(request());
            $remaining = $this->ownedOfferings(Auth::id())->where('section_id', $section)->exists();

            return ($remaining
                ? redirect()->route('instructor.courses.section', $section ?? 'unassigned')
                : redirect()->route('instructor.courses'))->with('success', 'Course offering moved to Archive.');
        });
    }

    public function deleteSchedule(Schedule $schedule)
    {
        $this->assertOwnedSchedule($schedule);
        $schedule->delete();

        return back()->with('success', 'Unused meeting deleted.');
    }

    public function deactivateSchedule(Schedule $schedule)
    {
        $this->assertOwnedSchedule($schedule);
        if ($schedule->attendanceSessions()->where('status', 'open')->exists()) {
            return back()->with('error', 'This schedule has an open attendance session and cannot be deactivated yet.');
        }

        $schedule->update(['status' => Schedule::STATUS_INACTIVE]);

        return back()->with('success', 'Course schedule deactivated successfully.');
    }

    public function reactivateSchedule(Schedule $schedule)
    {
        $this->assertOwnedSchedule($schedule);
        $schedule->loadMissing(['offering', 'room']);
        if ($schedule->room->status !== 'Active' || $schedule->offering->status->value !== 'active') {
            return back()->with('error', 'Reactivate the room and course offering before reactivating this schedule.');
        }

        $conflict = $this->activeScheduleConflicts($schedule);
        if ($conflict->contains('room_id', $schedule->room_id)) {
            return back()->with('error', 'This room is already scheduled during the selected time.');
        }
        if ($conflict->isNotEmpty()) {
            return back()->with('error', 'This schedule overlaps another one of your course offerings.');
        }

        $schedule->update(['status' => Schedule::STATUS_ACTIVE]);

        return back()->with('success', 'Course schedule reactivated successfully.');
    }

    public function editCourse($course)
    {
        $offering = $this->ownedOfferings(Auth::id())->with(['course', 'schedules.room'])->findOrFail($course);
        $courses = Course::query()
            ->where(fn ($query) => $query->active()->orWhere('course_id', $offering->course_id))
            ->orderBy('course_code')
            ->get();
        $sections = RecordArchiveService::exclude(AcademicSection::query(), 'academic_sections', 'section_id')->orderBy('program')->orderBy('year_level')->orderBy('section')->get();
        $rooms = Room::where('status', 'Active')->orderBy('room_name')->get();

        if (! Auth::user()->isAdministrator()) {
            return $this->sectionCourses(request(), (string) ($offering->section_id ?? 'unassigned'))
                ->with(['editorOffering' => $offering, 'courses' => $courses, 'sections' => $sections, 'rooms' => $rooms]);
        }

        return view('instructor.course-offering-edit', compact('offering', 'courses', 'sections', 'rooms'));
    }

    public function classRoster(Request $request, $course)
    {
        $offering = $this->ownedOfferings(Auth::id())
            ->with(['course', 'section'])
            ->findOrFail($course);

        if (Auth::user()->isAdministrator()) {
            return redirect()->route('admin.course-offerings', ['section' => $offering->section_id ?? 'unassigned', 'offering' => $offering->offering_id]);
        }

        return $this->renderClassRoster($request, $offering);
    }

    private function renderClassRoster(Request $request, CourseOffering $offering)
    {
        $query = $offering->enrollments()->where('enrollments.status', EnrollmentStatus::Active->value);
        $activeCount = (clone $query)->count();
        $search = trim($request->string('search')->toString());
        $enrollments = $query->join('users', 'users.user_id', '=', 'enrollments.student_id')
            ->select('enrollments.*')->with('student.academicSection');
        foreach (preg_split('/[\s,]+/', $search, -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $enrollments->where(fn ($q) => $q->where('users.last_name', 'like', "%{$term}%")
                ->orWhere('users.first_name', 'like', "%{$term}%")->orWhere('users.middle_name', 'like', "%{$term}%")
                ->orWhere('users.university_id', 'like', "%{$term}%"));
        }

        return view('instructor.class-roster', [
            'offering' => $offering,
            'availableStudents' => $this->availableEnrollmentStudents($offering),
            'activeCount' => $activeCount,
            'enrollments' => $enrollments->orderBy('users.last_name')->orderBy('users.first_name')
                ->orderBy('enrollments.enrollment_id')->paginate(PageSize::resolve(25))->withQueryString(),
        ]);
    }

    private function availableEnrollmentStudents(CourseOffering $offering)
    {
        $enrolledIds = $offering->enrollments()->where('status', '<>', EnrollmentStatus::Dropped->value)->pluck('student_id');

        return RecordArchiveService::exclude(User::query(), 'users', 'user_id')->whereHas('role', fn ($query) => $query->where('role_name', 'Student'))
            ->where('status', 'Active')
            ->whereNotIn('user_id', $enrolledIds)
            ->orderBy('last_name')->orderBy('first_name')->orderBy('middle_name')
            ->with('academicSection')
            ->get();
    }

    public function enrollment(Request $request)
    {
        if (! $request->user()->isAdministrator()) {
            if (! $request->filled('offering_id')) {
                return redirect()->route('instructor.courses');
            }

            $offering = $this->ownedOfferings(Auth::id())->with(['course', 'section'])
                ->findOrFail($request->integer('offering_id'));

            return $this->renderClassRoster($request, $offering);
        }

        $offerings = $this->ownedOfferings(Auth::id())->with(['course', 'section'])->get();

        $selectedOffering = $request->filled('offering_id')
            ? $this->ownedOfferings(Auth::id())->with(['course', 'section', 'schedules.room'])->findOrFail($request->integer('offering_id'))
            : null;

        if ($selectedOffering) {
            return $this->renderClassRoster($request, $selectedOffering);
        }

        return view('instructor.enrollment', [
            'offerings' => $offerings,
            'selectedOffering' => $selectedOffering,
            'availableStudents' => $selectedOffering ? $this->availableEnrollmentStudents($selectedOffering) : collect(),
            'enrollments' => $selectedOffering
                ? $selectedOffering->enrollments()->where('status', EnrollmentStatus::Active->value)->with(['student.academicSection', 'schedule.room'])->orderByStudentName()->get()
                : collect(),
        ]);
    }

    public function enrollStudents(Request $request)
    {
        $validated = $request->validate([
            'offering_id' => ['required', 'exists:course_offerings,offering_id'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['exists:users,user_id'],
            'schedule_ids' => ['nullable', 'array'],
            'schedule_ids.*' => ['nullable', 'integer', 'exists:schedules,schedule_id'],
            'existing_schedule_ids' => ['nullable', 'array'],
            'existing_schedule_ids.*' => ['nullable', 'integer', 'exists:schedules,schedule_id'],
            'remove_ids' => ['nullable', 'array'],
            'remove_ids.*' => ['exists:enrollments,enrollment_id'],
        ]);
        $offering = $this->ownedOfferings(Auth::id())->with('schedules')->findOrFail($validated['offering_id']);

        return $this->enrollSectionStudents($request, $offering, $validated);
    }

    private function enrollSectionStudents(Request $request, CourseOffering $offering, array $validated)
    {
        $ids = collect($validated['student_ids'] ?? [])->map(fn ($id) => (int) $id)->unique();
        $added = DB::transaction(function () use ($offering, $ids, $validated) {
            $locked = $this->ownedOfferings(Auth::id())->lockForUpdate()->findOrFail($offering->offering_id);
            if ($ids->isNotEmpty() && $locked->status->value !== 'active') {
                throw ValidationException::withMessages(['offering_id' => 'Reactivate this course offering before enrolling students.']);
            }
            $students = RecordArchiveService::exclude(User::query(), 'users', 'user_id')->whereIn('user_id', $ids)->where('status', 'Active')
                ->whereHas('role', fn ($q) => $q->where('role_name', 'Student'))
                ->lockForUpdate()->get();
            if ($students->count() !== $ids->count()) {
                throw ValidationException::withMessages(['student_ids' => 'Select only active student accounts. No changes were saved.']);
            }
            $removals = Enrollment::whereIn('enrollment_id', $validated['remove_ids'] ?? [])->lockForUpdate()->get();
            if ($removals->contains(fn ($row) => $row->offering_id !== $locked->offering_id)) {
                throw ValidationException::withMessages(['remove_ids' => 'A selected enrollment does not belong to this offering.']);
            }
            if ($removals->count() !== count($validated['remove_ids'] ?? [])) {
                throw ValidationException::withMessages(['remove_ids' => 'A selected enrollment is no longer available. No changes were saved.']);
            }
            $added = 0;
            foreach ($students as $student) {
                // Null schedule means offering-wide membership in existing attendance services.
                $row = Enrollment::firstOrCreate(['offering_id' => $locked->offering_id, 'student_id' => $student->user_id],
                    ['schedule_id' => null, 'enrolled_at' => now(), 'status' => EnrollmentStatus::Active]);
                $added += (int) $row->wasRecentlyCreated;
                if ($row->status === EnrollmentStatus::Dropped) {
                    $row->update(['status' => EnrollmentStatus::Active]);
                    SystemLog::create([
                        'user_id' => Auth::id(),
                        'action' => Auth::user()->teachingRoutePrefix().'enrollment.restore',
                        'description' => json_encode(['entity' => 'enrollment', 'id' => $row->getKey(), 'affected_records' => 1]),
                        'timestamp' => now(),
                    ]);
                    $added++;
                }
            }
            foreach ($removals as $row) {
                $row->update(['status' => EnrollmentStatus::Dropped]);
            }

            return $added;
        });

        $message = $added.' student(s) enrolled. Existing memberships and meeting assignments were preserved.';
        if ($request->user()->isAdministrator() && $request->header('X-Refresh-Roster') === '1' && $request->expectsJson()) {
            $request->session()->flash('success', $message);

            return response()->json(['message' => $message, 'added' => $added]);
        }

        return back()->with('success', $message);
    }

    public function removeStudent($enrollmentId)
    {
        $enrollment = Enrollment::with('offering')->findOrFail($enrollmentId);
        abort_unless(Auth::user()->isAdministrator() || $enrollment->offering->instructor_id === Auth::id(), 403);
        $enrollment->update(['status' => EnrollmentStatus::Dropped]);

        return back()->with('success', 'Student removed successfully.');
    }

    public function attendanceSessions(Request $request, ScheduledAttendanceOccurrenceService $occurrences)
    {
        $filters = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
            'offering_id' => ['nullable', 'integer'],
            'section_id' => ['nullable', 'integer'],
            'schedule_id' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['present', 'late', 'absent'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);
        $campusNow = $occurrences->campusTime();
        $date = filled($filters['date'] ?? null)
            ? CarbonImmutable::parse($filters['date'], config('attendance.schedule_timezone'))
            : $campusNow;
        $offerings = $this->ownedOfferings(Auth::id())->with([
            'course',
            'section',
            'schedules' => fn ($query) => $query->active()->with('room'),
        ])->get();
        $offerings->flatMap->schedules->where('day_of_week', $date->format('l'))
            ->each(fn (Schedule $schedule) => $occurrences->occurrenceForSchedule($schedule, $date));
        $sessions = AttendanceSession::whereIn('course_offering_id', $offerings->pluck('offering_id'))
            ->whereDate('session_date', $date->toDateString())
            ->with([
                'offering.course',
                'offering.section',
                'offering.enrollments' => fn ($query) => $query
                    ->where('status', EnrollmentStatus::Active->value)
                    ->with('student.academicSection'),
                'schedule',
                'room',
                'attendanceRecords.status',
            ])
            ->orderBy('opens_at')->get();

        $availableSessions = $sessions
            ->when(filled($filters['offering_id'] ?? null), fn ($items) => $items->where('course_offering_id', (int) $filters['offering_id']))
            ->when(filled($filters['section_id'] ?? null), fn ($items) => $items->filter(
                fn (AttendanceSession $session) => $session->offering->section_id === (int) $filters['section_id']
            ));

        $selectedSession = null;
        if (! array_key_exists('schedule_id', $filters) || filled($filters['schedule_id'])) {
            $selectedSession = filled($filters['schedule_id'] ?? null)
                ? $availableSessions->firstWhere('schedule_id', (int) $filters['schedule_id'])
                : $availableSessions->firstWhere('status', 'open');
            $selectedSession ??= $availableSessions
                ->first(fn (AttendanceSession $session) => $session->opens_at->greaterThanOrEqualTo($campusNow))
                ?? $availableSessions->last();
        }

        $unfilteredRoster = collect();
        if ($selectedSession) {
            $records = $selectedSession->attendanceRecords->keyBy('user_id');
            $unfilteredRoster = $selectedSession->offering->enrollments
                ->filter(fn (Enrollment $enrollment): bool => $enrollment->schedule_id === null || $enrollment->schedule_id === $selectedSession->schedule_id)
                ->map(function (Enrollment $enrollment) use ($records) {
                    $record = $records->get($enrollment->student_id);

                    return [
                        'student' => $enrollment->student,
                        'record' => $record,
                        'attendance_status' => strtolower($record?->status?->status_name ?? 'Absent'),
                    ];
                })->sortBy(fn (array $row) => mb_strtolower($row['student']->last_name.' '.$row['student']->first_name))->values();
        }

        $attendanceSummary = collect(['present', 'late', 'absent'])->mapWithKeys(
            fn (string $status) => [$status => $unfilteredRoster->where('attendance_status', $status)->count()]
        );
        $enrolledCount = $unfilteredRoster->count();
        $search = mb_strtolower(trim((string) ($filters['search'] ?? '')));
        $roster = $unfilteredRoster
            ->when(filled($filters['status'] ?? null), fn ($items) => $items->where('attendance_status', $filters['status']))
            ->when($search !== '', fn ($items) => $items->filter(function (array $row) use ($search): bool {
                $student = $row['student'];
                $haystack = mb_strtolower(implode(' ', [
                    $student->university_id,
                    $student->first_name,
                    $student->middle_name,
                    $student->last_name,
                    $student->email,
                ]));

                return str_contains($haystack, $search);
            }))->values();
        $courseOptions = $sessions->unique('course_offering_id')->values();
        $sectionOptions = $sessions->filter(fn (AttendanceSession $session) => $session->offering->section)
            ->unique(fn (AttendanceSession $session) => $session->offering->section_id)->values();

        return view('instructor.attendance-sessions', compact(
            'sessions',
            'availableSessions',
            'selectedSession',
            'roster',
            'attendanceSummary',
            'enrolledCount',
            'courseOptions',
            'sectionOptions',
            'filters',
            'date',
        ));
    }

    public function storeAttendanceSession(StoreAttendanceSessionRequest $request, AttendanceSessionService $service)
    {
        $session = $service->createSession(Auth::user(), $request->validated());

        return redirect()->route(Auth::user()->teachingRoutePrefix().'attendance-sessions.show', $session)->with('success', 'Attendance session created.');
    }

    public function showAttendanceSession(
        AttendanceSession $attendanceSession,
        AttendanceSessionService $service,
        OccupancySessionSummaryService $occupancySummaries,
        AttendanceOccupancyComparisonService $occupancyComparisons,
        EntryAnomalyIndicatorService $entryIndicators,
        OperationalAttentionService $attention,
    ) {
        $service->assertOwnership(Auth::user(), $attendanceSession);
        $attendanceSession->load([
            'offering.course',
            'offering.section',
            'schedule',
            'room',
            'opener',
            'attendanceRecords' => fn ($query) => $query->with(['user', 'status'])->latest('check_in_at'),
            'verificationLogs' => fn ($query) => $query->with(['user', 'type'])->latest('verified_at'),
        ])->loadCount('attendanceRecords');

        $occupancySummary = $occupancySummaries->summarize($attendanceSession);
        $occupancyComparison = $occupancyComparisons->compare($attendanceSession);
        $entryIndicator = $entryIndicators->indicate($attendanceSession, $occupancyComparison);
        $operationalAttention = $attention->classify($attendanceSession, $occupancyComparison, $entryIndicator);

        return view('instructor.attendance-session-show', compact('attendanceSession', 'occupancySummary', 'occupancyComparison', 'entryIndicator', 'operationalAttention'));
    }

    public function openAttendanceSession(AttendanceSession $attendanceSession, AttendanceSessionService $service)
    {
        $service->openSession(Auth::user(), $attendanceSession);

        return back()->with('success', 'Attendance session opened.');
    }

    public function closeAttendanceSession(AttendanceSession $attendanceSession, AttendanceSessionService $service)
    {
        $service->closeSession(Auth::user(), $attendanceSession);

        return back()->with('success', 'Attendance session closed.');
    }

    public function cancelAttendanceSession(AttendanceSession $attendanceSession, AttendanceSessionService $service)
    {
        $service->cancelSession(Auth::user(), $attendanceSession);

        return back()->with('success', 'Attendance session cancelled.');
    }

    public function profile()
    {
        return view('instructor.profile', ['user' => Auth::user()]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $request->merge(['email' => StudentDataSanitizer::email((string) $request->input('email'))]);
        $validated = $request->validate([
            'email' => ['bail', 'required', 'string', 'email:filter', 'max:255', new InstitutionalEmail, Rule::unique('users', 'email')->ignore($user->user_id, 'user_id')],
        ]);
        $user->update($validated);

        return back()->with('success', 'Profile updated successfully.');
    }

    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        $request->user()->update(['password' => Hash::make($validated['password'])]);

        return back()->with('success', 'Password changed successfully.');
    }

    private function ownedOfferings(int $instructorId)
    {
        return RecordArchiveService::exclude(CourseOffering::query(), 'course_offerings', 'offering_id')->when(! Auth::user()->isAdministrator(), fn ($query) => $query->where('instructor_id', $instructorId));
    }

    private function assertOwnedSchedule(Schedule $schedule): void
    {
        abort_unless(
            Auth::user()->isAdministrator() || $schedule->offering()->where('instructor_id', Auth::id())->exists(),
            404
        );
    }

    private function activeScheduleConflicts(Schedule $schedule)
    {
        return RecordArchiveService::exclude(Schedule::query(), 'schedules', 'schedule_id')
            ->active()
            ->whereKeyNot($schedule->schedule_id)
            ->where('day_of_week', $schedule->day_of_week)
            ->where('start_time', '<', $schedule->end_time)
            ->where('end_time', '>', $schedule->start_time)
            ->whereHas('offering', fn ($query) => RecordArchiveService::exclude($query, 'course_offerings', 'offering_id')
                ->where('semester', $schedule->offering->semester)
                ->where('academic_year', $schedule->offering->academic_year))
            ->where(function ($query) use ($schedule): void {
                $query->where('room_id', $schedule->room_id)
                    ->orWhereHas('offering', fn ($offerings) => $offerings
                        ->where('instructor_id', $schedule->offering->instructor_id));
            })
            ->get();
    }

    private function saveOffering(array $attributes, ?CourseOffering $offering = null): CourseOffering
    {
        return DB::transaction(function () use ($attributes, $offering): CourseOffering {
            $instructorId = Auth::user()->isAdministrator() ? ($offering?->instructor_id ?? (int) $attributes['instructor_id']) : Auth::id();
            Course::whereKey($attributes['course_id'])->lockForUpdate()->firstOrFail();

            $duplicate = RecordArchiveService::exclude(CourseOffering::query(), 'course_offerings', 'offering_id')
                ->when($offering, fn ($query) => $query->whereKeyNot($offering->offering_id))
                ->where('course_id', $attributes['course_id'])
                ->where('instructor_id', $instructorId)
                ->where('section_id', $attributes['section_id'])
                ->where('semester', $attributes['semester'])
                ->where('academic_year', $attributes['academic_year'])
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages(['course_id' => 'You already have this course offering for the selected section and term.']);
            }

            $existingStatuses = $offering?->schedules()->pluck('status', 'schedule_id') ?? collect();
            $schedules = collect($attributes['schedules']);
            $schedules = $schedules->map(fn (array $schedule): array => [
                ...$schedule,
                'status' => $schedule['status'] ?? $existingStatuses->get($schedule['schedule_id'] ?? null, Schedule::STATUS_ACTIVE),
            ]);
            foreach ($schedules as $index => $schedule) {
                if ($schedule['status'] === Schedule::STATUS_ACTIVE
                    && $schedules->take($index)->contains(fn (array $other) => $other['status'] === Schedule::STATUS_ACTIVE
                    && $other['day_of_week'] === $schedule['day_of_week']
                    && $other['start_time'] < $schedule['end_time']
                    && $other['end_time'] > $schedule['start_time'])) {
                    throw ValidationException::withMessages(["schedules.{$index}.start_time" => 'Meeting schedules for one offering cannot overlap.']);
                }

                if (! empty($schedule['schedule_id']) && (! $offering || ! $offering->schedules()->whereKey($schedule['schedule_id'])->exists())) {
                    throw ValidationException::withMessages(["schedules.{$index}.schedule_id" => 'The selected meeting does not belong to this course offering.']);
                }

                $conflicts = RecordArchiveService::exclude(Schedule::query(), 'schedules', 'schedule_id')
                    ->active()
                    ->when($schedule['schedule_id'] ?? null, fn ($query, $id) => $query->whereKeyNot($id))
                    ->where('day_of_week', $schedule['day_of_week'])
                    ->where('start_time', '<', $schedule['end_time'])
                    ->where('end_time', '>', $schedule['start_time'])
                    ->whereHas('offering', fn ($query) => RecordArchiveService::exclude($query, 'course_offerings', 'offering_id')
                        ->where('semester', $attributes['semester'])
                        ->where('academic_year', $attributes['academic_year']))
                    ->where(function ($query) use ($schedule, $instructorId) {
                        $query->where('room_id', $schedule['room_id'])
                            ->orWhereHas('offering', fn ($offerings) => $offerings->where('instructor_id', $instructorId));
                    })
                    ->lockForUpdate()
                    ->get();

                if ($schedule['status'] === Schedule::STATUS_ACTIVE && $conflicts->contains('room_id', (int) $schedule['room_id'])) {
                    throw ValidationException::withMessages(["schedules.{$index}.room_id" => 'The selected room is already in use during this time.']);
                }
                if ($schedule['status'] === Schedule::STATUS_ACTIVE && $conflicts->isNotEmpty()) {
                    throw ValidationException::withMessages(["schedules.{$index}.start_time" => 'This schedule overlaps another one of your course offerings.']);
                }
            }

            $offeringAttributes = collect($attributes)->only(['course_id', 'section_id', 'semester', 'academic_year', 'status'])->all();
            $offeringAttributes['instructor_id'] = $instructorId;

            if ($offering) {
                $offering->update($offeringAttributes);
            } else {
                $offering = CourseOffering::create($offeringAttributes);
            }

            foreach ($schedules as $schedule) {
                $scheduleAttributes = collect($schedule)->only(['room_id', 'day_of_week', 'schedule_type', 'start_time', 'end_time', 'status'])->all();
                empty($schedule['schedule_id'])
                    ? $offering->schedules()->create($scheduleAttributes)
                    : $offering->schedules()->whereKey($schedule['schedule_id'])->firstOrFail()->update($scheduleAttributes);
            }

            return $offering->refresh();
        });
    }

    private function resolveSection(array $attributes, AcademicSectionResolver $sections): array
    {
        if (! empty($attributes['program'])) {
            $section = $sections->resolve($attributes['program'], (int) $attributes['year_level'], $attributes['section']);
            $attributes['section_id'] = $section->section_id;
        }
        unset($attributes['program'], $attributes['year_level'], $attributes['section']);

        return $attributes;
    }
}
