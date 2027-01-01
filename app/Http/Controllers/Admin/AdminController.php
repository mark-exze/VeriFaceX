<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AttendanceLogRequest;
use App\Http\Requests\Admin\BulkDeactivateStudentsRequest;
use App\Http\Requests\Admin\BulkReactivateStudentsRequest;
use App\Http\Requests\Admin\BulkUpdateStudentsRequest;
use App\Http\Requests\Admin\CourseOfferingRequest;
use App\Http\Requests\Admin\CourseRequest;
use App\Http\Requests\Admin\EnrollmentRequest;
use App\Http\Requests\Admin\ManagedUserRequest;
use App\Http\Requests\Admin\ResetManagedUserPasswordRequest;
use App\Http\Requests\Admin\RoomRequest;
use App\Http\Requests\Admin\ScheduleRequest;
use App\Models\AcademicSection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\Role;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\SystemLog;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use App\Services\Academics\AcademicSectionResolver;
use App\Services\Accounts\TemporaryPasswordDelivery;
use App\Services\Monitoring\VerificationStagePresenter;
use App\Services\Reporting\AdminDashboardAnalyticsService;
use App\Services\Reporting\SystemAuditTrailService;
use App\Services\Security\RecordArchiveService;
use App\Services\Students\StudentAccountCreator;
use App\Services\Students\TemporaryPasswordGenerator;
use App\Support\PageSize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class AdminController extends Controller
{
    public function dashboard(Request $request, SystemAuditTrailService $auditTrail, AdminDashboardAnalyticsService $analytics)
    {
        $today = now()->toDateString();
        $range = $request->integer('range', AdminDashboardAnalyticsService::DEFAULT_RANGE);
        $summary = $analytics->summarize($range);

        $totalStudents = User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->count();
        $totalFaculty = User::whereHas('role', fn ($query) => $query->where('role_name', 'Instructor'))->count();
        $totalCourses = Course::count();
        $totalRooms = Room::count();
        $activeMonitoring = AttendanceSession::where('status', 'open')->count();
        $todayAttendanceLogs = AttendanceRecord::whereHas('session', fn ($sessions) => $sessions->whereDate('session_date', $today))->count();
        $recentCourses = Course::orderBy('course_code')->limit(8)->get();
        $recentAttendance = AttendanceRecord::with([
            'user',
            'status',
            'session.offering.course',
        ])->latest()->limit(8)->get();

        // The analytics partial and the chart series read from these same
        // aggregates, so the dashboard aggregates each source exactly once.
        $attendanceTrend = $summary['attendance']['trend'];
        $attendanceBreakdown = $summary['attendance']['breakdown'];
        $attendanceMethods = $summary['attendance']['methods'];
        $accountComposition = $summary['operations']['accountComposition'];
        $sessionLifecycle = $summary['operations']['sessionLifecycle'];
        $verificationOutcomes = $summary['verification']['outcomes'];
        $verificationChannels = $summary['verification']['channels'];
        $occupancyFlow = $summary['occupancy']['flow'];
        $entryEvidenceOutcomes = $summary['occupancy']['evidence'];
        $operationalSignals = $summary['operations']['signals']->put('Net room count', max(0, $summary['occupancy']['net']));

        $recentAudit = $auditTrail->recent(10);
        $auditSummary = $auditTrail->summary();

        return view('admin.dashboard', compact(
            'totalStudents', 'totalFaculty', 'totalCourses', 'totalRooms', 'activeMonitoring',
            'todayAttendanceLogs', 'recentCourses', 'recentAttendance', 'attendanceTrend', 'attendanceBreakdown',
            'accountComposition', 'sessionLifecycle', 'verificationOutcomes', 'verificationChannels',
            'attendanceMethods', 'occupancyFlow', 'entryEvidenceOutcomes', 'operationalSignals',
            'recentAudit', 'auditSummary', 'summary'
        ));
    }

    public function students(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'program' => ['nullable', 'string', 'max:50'],
            'year_level' => ['nullable', 'integer', 'between:1,6'],
            'section' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'in:Active,Inactive'],

            'sort' => ['nullable', 'in:university_id,name,email,program,year_level,section,status'],
            'direction' => ['nullable', 'in:asc,desc'],
        ]);
        $search = $filters['search'] ?? null;
        $studentAccounts = User::query()
            ->whereHas('role', fn ($query) => $query->where('role_name', 'Student'));
        RecordArchiveService::exclude($studentAccounts, 'users', 'user_id');
        $studentSummary = [
            'total' => (clone $studentAccounts)->count(),
            'active' => (clone $studentAccounts)->where('status', 'Active')->count(),
            'inactive' => (clone $studentAccounts)->where('status', 'Inactive')->count(),
            'bsit' => (clone $studentAccounts)->whereHas('academicSection', fn ($academic) => $academic->where('program', 'BSIT'))->count(),
        ];
        $query = (clone $studentAccounts)->with(['academicSection', 'passwordChangeRequests' => fn ($requests) => $requests->latest('requested_at')])
            ->withCount(['enrollments as active_enrollments_count' => fn ($enrollments) => $enrollments->where('status', 'active')])
            ->withExists('embeddings');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('middle_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('university_id', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        foreach (['program', 'year_level', 'section'] as $field) {
            if (! empty($filters[$field])) {
                $query->whereHas('academicSection', fn ($academic) => $academic->where($field, $filters[$field]));
            }
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $sort = $filters['sort'] ?? 'name';
        $direction = $filters['direction'] ?? 'asc';

        if (in_array($sort, ['program', 'year_level', 'section'], true)) {
            $query->orderBy(
                AcademicSection::select($sort)
                    ->whereColumn('academic_sections.section_id', 'users.academic_section_id'),
                $direction
            );
        } elseif ($sort === 'name') {
            $query->orderBy('last_name', $direction)->orderBy('first_name', $direction);
        } else {
            $query->orderBy($sort, $direction);
        }

        $students = $query->paginate(PageSize::resolve(25))->withQueryString();
        $academicOptions = AcademicSection::query()
            ->orderBy('program')
            ->orderBy('year_level')
            ->orderBy('section')
            ->get();

        return view('admin.students', compact('students', 'academicOptions', 'studentSummary'));
    }

    public function bulkUpdateStudents(BulkUpdateStudentsRequest $request, AcademicSectionResolver $sections)
    {
        $attributes = $request->validated();
        $studentIds = $attributes['student_ids'];
        $studentQuery = User::query()
            ->whereIn('user_id', $studentIds)
            ->whereHas('role', fn ($query) => $query->where('role_name', 'Student'));

        if ((clone $studentQuery)->count() !== count($studentIds)) {
            throw ValidationException::withMessages([
                'student_ids' => 'One or more selected accounts are not Students.',
            ]);
        }

        $academicSection = $sections->resolve(
            $attributes['program'],
            (int) $attributes['year_level'],
            $attributes['section']
        );
        DB::transaction(fn () => $studentQuery->update([
            'academic_section_id' => $academicSection->section_id,
        ]));

        return back()->with('success', count($studentIds).' student academic assignments updated successfully.');
    }

    public function bulkDeactivateStudents(BulkDeactivateStudentsRequest $request)
    {
        $studentIds = $request->validated('student_ids');
        $studentQuery = User::query()
            ->whereIn('user_id', $studentIds)
            ->whereHas('role', fn ($query) => $query->where('role_name', 'Student'));

        if ((clone $studentQuery)->count() !== count($studentIds)) {
            throw ValidationException::withMessages([
                'student_ids' => 'One or more selected accounts are not Students.',
            ]);
        }

        DB::transaction(fn () => $studentQuery->update(['status' => 'Inactive']));

        return back()->with('success', count($studentIds).' student accounts deactivated. Historical records were preserved.');
    }

    public function bulkReactivateStudents(BulkReactivateStudentsRequest $request)
    {
        $studentIds = $request->validated('student_ids');
        $studentQuery = User::query()
            ->whereIn('user_id', $studentIds)
            ->whereHas('role', fn ($query) => $query->where('role_name', 'Student'));

        if ((clone $studentQuery)->count() !== count($studentIds)) {
            throw ValidationException::withMessages([
                'student_ids' => 'One or more selected accounts are not Students.',
            ]);
        }

        DB::transaction(fn () => $studentQuery->update(['status' => 'Active']));

        return back()->with('success', count($studentIds).' student accounts reactivated.');
    }

    public function storeStudent(
        ManagedUserRequest $request,
        StudentAccountCreator $accounts,
        TemporaryPasswordDelivery $passwordDelivery,
    ) {
        $result = $accounts->create($request->validated());
        $student = $result['student'];
        $emailSent = $passwordDelivery->send($student, $result['temporary_password']);

        return redirect()->route('admin.students')
            ->with('success', $emailSent
                ? 'Student added successfully. The account email was accepted by the transport; recipient delivery is unconfirmed.'
                : 'Student added, but the credential email could not be sent. Save the temporary password shown below.')
            ->with('created_student_credentials', [[
                'user_id' => $student->user_id,
                'university_id' => $student->university_id,
                'name' => $student->full_name,
                'temporary_password' => $result['temporary_password'],
                'email_sent' => $emailSent,
            ]]);
    }

    public function updateStudent(ManagedUserRequest $request, $id, AcademicSectionResolver $sections)
    {
        $student = $this->managedUser($id, 'Student');
        $student->update($this->withAcademicSection($request->validated(), $sections));

        return back()->with('success', 'Student updated successfully.');
    }

    public function destroyStudent($id)
    {
        $student = $this->managedUser($id, 'Student');
        $student->update(['status' => 'Inactive']);

        return back()->with('success', 'Student account deactivated.');
    }

    public function reactivateStudent($id)
    {
        $student = $this->managedUser($id, 'Student');
        $student->update(['status' => 'Active']);

        return back()->with('success', 'Student account reactivated.');
    }

    public function resetStudentPassword(ResetManagedUserPasswordRequest $request, $id)
    {
        $student = $this->managedUser($id, 'Student');
        $student->update(['password' => $request->validated('temporary_password'), 'must_change_password' => true]);
        $student->passwordChangeRequests()->whereIn('status', ['pending', 'approved'])->update([
            'status' => 'rejected',
            'reviewed_by' => $request->user()->user_id,
            'reviewed_at' => now(),
        ]);

        return back()->with('success', 'Student temporary password reset successfully.');
    }

    public function approveStudentPasswordRequest(Request $request, $id)
    {
        $student = $this->managedUser($id, 'Student');
        $changeRequest = $student->passwordChangeRequests()->where('status', 'pending')->latest('requested_at')->firstOrFail();
        $changeRequest->update(['status' => 'approved', 'reviewed_by' => $request->user()->user_id, 'reviewed_at' => now()]);

        return back()->with('success', 'Student password change request approved.');
    }

    public function rejectStudentPasswordRequest(Request $request, $id)
    {
        $student = $this->managedUser($id, 'Student');
        $changeRequest = $student->passwordChangeRequests()->where('status', 'pending')->latest('requested_at')->firstOrFail();
        $changeRequest->update(['status' => 'rejected', 'reviewed_by' => $request->user()->user_id, 'reviewed_at' => now()]);

        return back()->with('success', 'Student password change request rejected.');
    }

    public function faculty(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:Active,Inactive'],
            'sort' => ['nullable', 'in:university_id,name,email,status'],
            'direction' => ['nullable', 'in:asc,desc'],

        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $instructorAccounts = User::whereHas('role', fn ($query) => $query->where('role_name', 'Instructor'));
        RecordArchiveService::exclude($instructorAccounts, 'users', 'user_id');
        $query = clone $instructorAccounts;

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('university_id', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $direction = $filters['direction'] ?? 'asc';
        match ($filters['sort'] ?? 'name') {
            'university_id' => $query->orderBy('university_id', $direction),
            'email' => $query->orderBy('email', $direction),
            'status' => $query->orderBy('status', $direction),
            default => $query->orderBy('last_name', $direction)->orderBy('first_name', $direction),
        };

        $faculty = $query->paginate(PageSize::resolve(25))->withQueryString();
        $facultySummary = [
            'total' => (clone $instructorAccounts)->count(),
            'active' => (clone $instructorAccounts)->where('status', 'Active')->count(),
            'inactive' => (clone $instructorAccounts)->where('status', 'Inactive')->count(),
        ];

        return view('admin.faculty', compact('faculty', 'facultySummary'));
    }

    public function storeFaculty(
        ManagedUserRequest $request,
        TemporaryPasswordGenerator $passwords,
        TemporaryPasswordDelivery $passwordDelivery,
    ) {
        $temporaryPassword = $passwords->generate();
        $instructor = $this->createManagedUser([
            ...$request->validated(),
            'temporary_password' => $temporaryPassword,
        ], 'Instructor');
        $emailSent = $passwordDelivery->send($instructor, $temporaryPassword);

        return redirect()->route('admin.faculty')
            ->with('success', $emailSent
                ? 'Instructor added successfully. The account email was accepted by the transport; recipient delivery is unconfirmed.'
                : 'Instructor added, but the credential email could not be sent. Save the temporary password shown below.')
            ->with('created_instructor_credentials', [
                'user_id' => $instructor->user_id,
                'university_id' => $instructor->university_id,
                'name' => $instructor->name_with_middle_initial,
                'temporary_password' => $temporaryPassword,
                'email_sent' => $emailSent,
            ]);
    }

    public function updateFaculty(ManagedUserRequest $request, $id)
    {
        $faculty = $this->managedUser($id, 'Instructor');
        $faculty->update($request->validated());

        return back()->with('success', 'Faculty updated successfully.');
    }

    public function destroyFaculty($id)
    {
        $faculty = $this->managedUser($id, 'Instructor');
        $faculty->update(['status' => 'Inactive']);

        return back()->with('success', 'Instructor account deactivated.');
    }

    public function reactivateFaculty($id)
    {
        $faculty = $this->managedUser($id, 'Instructor');
        $faculty->update(['status' => 'Active']);

        return back()->with('success', 'Instructor account reactivated.');
    }

    public function resetFacultyPassword(ResetManagedUserPasswordRequest $request, $id)
    {
        $faculty = $this->managedUser($id, 'Instructor');
        $faculty->update(['password' => $request->validated('temporary_password')]);

        return back()->with('success', 'Instructor temporary password reset successfully.');
    }

    public function courses(Request $request)
    {
        $search = $request->get('search');
        $query = RecordArchiveService::exclude(Course::query(), 'courses', 'course_id')->withCount('offerings');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('course_code', 'like', "%{$search}%")
                    ->orWhere('course_title', 'like', "%{$search}%");
            });
        }

        $courses = $query->orderBy('course_code')->paginate(PageSize::resolve(10));

        return view('admin.courses', compact('courses'));
    }

    public function storeCourse(CourseRequest $request)
    {
        Course::create($request->validated());

        return back()->with('success', 'Course added successfully.');
    }

    public function updateCourse(CourseRequest $request, $id)
    {
        $course = Course::findOrFail($id);
        $course->update($request->validated());

        return back()->with('success', 'Course updated successfully.');
    }

    public function deactivateCourse($id)
    {
        $course = Course::findOrFail($id);
        if ($course->offerings()->exists()) {
            return back()->with('error', 'This course is used by course offerings and cannot be deactivated.');
        }
        $course->update(['status' => Course::STATUS_INACTIVE]);

        return back()->with('success', 'Course deactivated successfully.');
    }

    public function reactivateCourse($id)
    {
        $course = Course::findOrFail($id);
        $course->update(['status' => Course::STATUS_ACTIVE]);

        return back()->with('success', 'Course reactivated successfully.');
    }

    private function createManagedUser(array $attributes, string $roleName): User
    {
        $attributes['password'] = $attributes['temporary_password'];
        unset($attributes['temporary_password'], $attributes['temporary_password_confirmation']);
        $attributes['role_id'] = Role::firstOrCreate(['role_name' => $roleName])->role_id;
        $attributes['status'] ??= 'Active';
        if ($roleName === 'Student') {
            $attributes['must_change_password'] = true;
        }

        return User::create($attributes);
    }

    private function managedUser(int|string $id, string $roleName): User
    {
        return User::whereKey($id)
            ->whereHas('role', fn ($query) => $query->where('role_name', $roleName))
            ->firstOrFail();
    }

    public function courseOfferings(Request $request)
    {
        $request->validate(['section' => ['nullable', 'regex:/^(unassigned|[0-9]+)$/'], 'offering' => ['nullable', 'integer']]);
        $sectionKey = $request->query('section');
        $selectedSection = $sectionKey && $sectionKey !== 'unassigned' ? AcademicSection::findOrFail($sectionKey) : null;
        $sectionCounts = RecordArchiveService::exclude(CourseOffering::query(), 'course_offerings', 'offering_id')->selectRaw('section_id, COUNT(*) as offering_count')->groupBy('section_id')->pluck('offering_count', 'section_id');
        $sections = RecordArchiveService::exclude(AcademicSection::query(), 'academic_sections', 'section_id')->whereHas('courseOfferings', fn ($q) => RecordArchiveService::exclude($q, 'course_offerings', 'offering_id'))->orderBy('program')->orderBy('year_level')->orderBy('section')->get();
        $offerings = null;
        $selectedOffering = null;
        $enrollments = null;
        if ($sectionKey !== null) {
            $query = RecordArchiveService::exclude(CourseOffering::query(), 'course_offerings', 'offering_id')->with(['course', 'instructor', 'section', 'schedules.room'])
                ->withCount(['enrollments' => fn ($query) => $query->where('status', EnrollmentStatus::Active->value)])
                ->when($sectionKey === 'unassigned', fn ($query) => $query->whereNull('section_id'), fn ($query) => $query->where('section_id', $sectionKey));
            if ($request->filled('offering')) {
                $selectedOffering = (clone $query)->whereKey($request->integer('offering'))->firstOrFail();
                $enrollments = $selectedOffering->enrollments()->with('student.academicSection')->where('status', EnrollmentStatus::Active->value)->orderByStudentName()->paginate(PageSize::resolve(25))->withQueryString();
            } else {
                $offerings = $query->orderByDesc('academic_year')->orderBy('semester')->orderBy('course_id')->paginate(PageSize::resolve(12))->withQueryString();
            }
        } else {
            abort_if($request->filled('offering'), 404);
        }

        return view('admin.course-offerings', compact('sections', 'sectionCounts', 'sectionKey', 'selectedSection', 'offerings', 'selectedOffering', 'enrollments'));
    }

    public function storeCourseOffering(CourseOfferingRequest $request)
    {
        $this->ensureInstructor($request->integer('instructor_id'));
        try {
            CourseOffering::createUnique($request->validated());
        } catch (LogicException $exception) {
            throw ValidationException::withMessages(['course_id' => $exception->getMessage()]);
        }

        return back()->with('success', 'Course offering added successfully.');
    }

    public function updateCourseOffering(CourseOfferingRequest $request, $id)
    {
        $offering = CourseOffering::findOrFail($id);
        $attributes = $request->validated();
        $this->ensureInstructor((int) $attributes['instructor_id']);
        $duplicate = CourseOffering::query()
            ->whereKeyNot($offering->getKey())
            ->where('course_id', $attributes['course_id'])
            ->where('instructor_id', $attributes['instructor_id'])
            ->where('semester', $attributes['semester'])
            ->where('academic_year', $attributes['academic_year'])
            ->when($attributes['section_id'] ?? null, fn ($query, $sectionId) => $query->where('section_id', $sectionId), fn ($query) => $query->whereNull('section_id'))
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['course_id' => 'An identical course offering already exists.']);
        }
        $offering->update($attributes);

        return back()->with('success', 'Course offering updated successfully.');
    }

    public function destroyCourseOffering($id)
    {
        app(RecordArchiveService::class)->archive(request());

        return back()->with('success', 'Course offering archived. Schedules, enrollments and attendance history were preserved.');
    }

    public function enrollments(Request $request)
    {
        $courses = Course::query()
            ->whereHas('offerings')
            ->orderBy('course_code')
            ->get();
        $sections = RecordArchiveService::exclude(AcademicSection::query(), 'academic_sections', 'section_id')
            ->whereIn('section_id', CourseOffering::query()->whereNotNull('section_id')->select('section_id'))
            ->orderBy('program')->orderBy('year_level')->orderBy('section')->get();
        $query = Enrollment::with(['offering.course', 'offering.section', 'offering.instructor', 'student']);

        $searchTerms = preg_split('/\s+/', trim((string) $request->input('search', '')), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($searchTerms ?: [] as $term) {
            $query->where(function ($matches) use ($term): void {
                $like = '%'.$term.'%';
                $matches->whereHas('student', fn ($students) => $students
                    ->where('university_id', 'like', $like)
                    ->orWhere('first_name', 'like', $like)
                    ->orWhere('middle_name', 'like', $like)
                    ->orWhere('last_name', 'like', $like)
                    ->orWhere('email', 'like', $like))
                    ->orWhereHas('offering.course', fn ($courses) => $courses
                        ->where('course_code', 'like', $like)
                        ->orWhere('course_title', 'like', $like))
                    ->orWhereHas('offering.instructor', fn ($instructors) => $instructors
                        ->where('university_id', 'like', $like)
                        ->orWhere('first_name', 'like', $like)
                        ->orWhere('middle_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like));
            });
        }

        $query->when($request->filled('course_id'), fn ($enrollments) => $enrollments->whereHas('offering', fn ($offerings) => $offerings->where('course_id', $request->integer('course_id'))))
            ->when($request->filled('section_id'), fn ($enrollments) => $enrollments->whereHas('offering', fn ($offerings) => $offerings->where('section_id', $request->integer('section_id'))));

        $status = strtolower((string) $request->input('status', ''));
        if (in_array($status, array_column(EnrollmentStatus::cases(), 'value'), true)) {
            $query->where('status', $status);
        }

        $perPage = PageSize::resolve(15);
        $enrollments = $query->latest()->paginate($perPage)->withQueryString();

        return view('admin.enrollments', compact('enrollments', 'courses', 'sections'));
    }

    public function storeEnrollment(EnrollmentRequest $request)
    {
        $this->ensureStudent($request->integer('student_id'));
        DB::transaction(function () use ($request): void {
            $offering = CourseOffering::whereKey($request->integer('offering_id'))->lockForUpdate()->firstOrFail();
            if ($offering->status->value !== 'active') {
                throw ValidationException::withMessages(['offering_id' => 'Reactivate this course offering before enrolling students.']);
            }
            $enrollment = Enrollment::firstOrCreate(
                $request->safe()->only(['offering_id', 'student_id']),
                ['enrolled_at' => now(), 'status' => EnrollmentStatus::Active]
            );
            if ($enrollment->status === EnrollmentStatus::Dropped) {
                $enrollment->update(['status' => EnrollmentStatus::Active]);
                SystemLog::create([
                    'user_id' => $request->user()->getKey(),
                    'action' => 'admin.enrollments.restore',
                    'description' => json_encode(['entity' => 'enrollment', 'id' => $enrollment->getKey(), 'affected_records' => 1]),
                    'timestamp' => now(),
                ]);
            }
        });

        return back()->with('success', 'Student enrolled successfully.');
    }

    public function destroyEnrollment($id)
    {
        Enrollment::findOrFail($id)->update(['status' => EnrollmentStatus::Dropped]);

        return back()->with('success', 'Enrollment removed successfully.');
    }

    public function rooms()
    {
        $rooms = RecordArchiveService::exclude(Room::query(), 'rooms', 'room_id')->withCount([
            'schedules',
            'devices as active_devices_count' => fn ($query) => $query->where('status', 'Active'),
            'cameras as active_cameras_count' => fn ($query) => $query->where('status', 'Active'),
            'sessions as active_sessions_count' => fn ($query) => $query->whereIn('status', ['scheduled', 'open']),
        ])->orderBy('building_name')->orderBy('room_name')->paginate(PageSize::resolve(15));

        return view('admin.rooms', compact('rooms'));
    }

    public function storeRoom(RoomRequest $request)
    {
        Room::create($request->validated());

        return back()->with('success', 'Room added successfully.');
    }

    public function updateRoom(RoomRequest $request, $id)
    {
        $room = Room::findOrFail($id);
        if ($room->status === 'Active' && $request->validated('status') === 'Inactive' && $room->isInUse()) {
            return back()->with('error', 'This room has schedules or active operations and cannot be deactivated.');
        }

        $room->update($request->validated());

        return back()->with('success', 'Room updated successfully.');
    }

    public function destroyRoom($id)
    {
        $room = Room::findOrFail($id);
        if ($room->isInUse()) {
            return back()->with('error', 'This room has schedules or active operations and cannot be deactivated.');
        }

        $room->update(['status' => 'Inactive']);

        return back()->with('success', 'Room deactivated successfully.');
    }

    public function reactivateRoom($id)
    {
        Room::findOrFail($id)->update(['status' => 'Active']);

        return back()->with('success', 'Room reactivated successfully.');
    }

    public function schedules(Request $request)
    {
        $courses = Course::query()->whereHas('schedules')->orderBy('course_code')->get();
        $instructors = User::query()
            ->whereHas('courseOfferings.schedules')
            ->orderBy('last_name')->orderBy('first_name')->get();
        $rooms = Room::query()->whereHas('schedules')->orderBy('building_name')->orderBy('room_name')->get();
        $days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $query = RecordArchiveService::exclude(Schedule::query(), 'schedules', 'schedule_id')->with(['offering.course', 'offering.instructor', 'offering.section', 'room']);

        $searchTerms = preg_split('/\s+/', trim((string) $request->input('search', '')), -1, PREG_SPLIT_NO_EMPTY);
        foreach ($searchTerms ?: [] as $term) {
            $query->where(function ($matches) use ($term): void {
                $like = '%'.$term.'%';
                $matches->where('day_of_week', 'like', $like)
                    ->orWhereHas('room', fn ($rooms) => $rooms
                        ->where('room_name', 'like', $like)
                        ->orWhere('building_name', 'like', $like))
                    ->orWhereHas('offering.course', fn ($courses) => $courses
                        ->where('course_code', 'like', $like)
                        ->orWhere('course_title', 'like', $like))
                    ->orWhereHas('offering.instructor', fn ($instructors) => $instructors
                        ->where('university_id', 'like', $like)
                        ->orWhere('first_name', 'like', $like)
                        ->orWhere('middle_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like));
            });
        }

        $query->when($request->filled('course_id'), fn ($schedules) => $schedules->whereHas('offering', fn ($offerings) => $offerings->where('course_id', $request->integer('course_id'))))
            ->when($request->filled('instructor_id'), fn ($schedules) => $schedules->whereHas('offering', fn ($offerings) => $offerings->where('instructor_id', $request->integer('instructor_id'))))
            ->when($request->filled('room_id'), fn ($schedules) => $schedules->where('room_id', $request->integer('room_id')))
            ->when(in_array($request->input('schedule_type'), ['Lecture', 'Laboratory'], true), fn ($schedules) => $schedules->where('schedule_type', $request->input('schedule_type')))
            ->when(in_array($request->input('status'), [Schedule::STATUS_ACTIVE, Schedule::STATUS_INACTIVE], true), fn ($schedules) => $schedules->where('status', $request->input('status')))
            ->when(in_array($request->input('day'), $days, true), fn ($schedules) => $schedules->where('day_of_week', $request->input('day')));

        $perPage = PageSize::resolve(15);
        $dayOrder = "CASE day_of_week WHEN 'Monday' THEN 1 WHEN 'Tuesday' THEN 2 WHEN 'Wednesday' THEN 3 WHEN 'Thursday' THEN 4 WHEN 'Friday' THEN 5 WHEN 'Saturday' THEN 6 WHEN 'Sunday' THEN 7 ELSE 8 END";
        $schedules = $query->orderByRaw($dayOrder)->orderBy('start_time')->paginate($perPage)->withQueryString();

        return view('admin.schedules', compact('schedules', 'courses', 'instructors', 'rooms', 'days'));
    }

    public function storeSchedule(ScheduleRequest $request)
    {
        $this->ensureUniqueSchedule($request->validated());
        Schedule::create($request->validated());

        return back()->with('success', 'Schedule added successfully.');
    }

    public function updateSchedule(ScheduleRequest $request, $id)
    {
        $schedule = Schedule::findOrFail($id);
        $this->ensureUniqueSchedule($request->validated(), $schedule->schedule_id);
        $schedule->update($request->validated());

        return back()->with('success', 'Schedule updated successfully.');
    }

    public function destroySchedule($id)
    {
        app(RecordArchiveService::class)->archive(request());

        return back()->with('success', 'Schedule moved to Archive.');
    }

    public function deactivateSchedule($id)
    {
        $schedule = Schedule::findOrFail($id);
        if ($schedule->attendanceSessions()->where('status', 'open')->exists()) {
            return back()->with('error', 'This schedule has an open attendance session and cannot be deactivated yet.');
        }

        $schedule->update(['status' => Schedule::STATUS_INACTIVE]);

        return back()->with('success', 'Course schedule deactivated successfully.');
    }

    public function reactivateSchedule($id)
    {
        $schedule = Schedule::with(['offering', 'room'])->findOrFail($id);
        if ($schedule->room->status !== 'Active' || $schedule->offering->status->value !== 'active') {
            return back()->with('error', 'Reactivate the room and course offering before reactivating this schedule.');
        }

        $attributes = [
            'offering_id' => $schedule->offering_id,
            'room_id' => $schedule->room_id,
            'day_of_week' => $schedule->day_of_week,
            'schedule_type' => $schedule->schedule_type,
            'start_time' => $schedule->start_time,
            'end_time' => $schedule->end_time,
        ];
        $this->ensureUniqueSchedule($attributes, $schedule->schedule_id);
        $schedule->update(['status' => Schedule::STATUS_ACTIVE]);

        return back()->with('success', 'Course schedule reactivated successfully.');
    }

    private function ensureInstructor(int $userId): void
    {
        if (! User::whereKey($userId)->whereHas('role', fn ($query) => $query->where('role_name', 'Instructor'))->exists()) {
            throw ValidationException::withMessages(['instructor_id' => 'The selected user is not an instructor.']);
        }
    }

    private function ensureStudent(int $userId): void
    {
        if (! User::whereKey($userId)->whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->exists()) {
            throw ValidationException::withMessages(['student_id' => 'The selected user is not a student.']);
        }
    }

    private function ensureUniqueSchedule(array $attributes, ?int $exceptId = null): void
    {
        $offering = CourseOffering::findOrFail($attributes['offering_id']);
        $conflict = RecordArchiveService::exclude(Schedule::query(), 'schedules', 'schedule_id')
            ->active()
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->where('room_id', $attributes['room_id'])
            ->where('day_of_week', $attributes['day_of_week'])
            ->where('start_time', '<', $attributes['end_time'])
            ->where('end_time', '>', $attributes['start_time'])
            ->whereHas('offering', fn ($query) => RecordArchiveService::exclude($query, 'course_offerings', 'offering_id')
                ->where('semester', $offering->semester)
                ->where('academic_year', $offering->academic_year))
            ->exists();
        if ($conflict) {
            throw ValidationException::withMessages(['start_time' => 'This room is already scheduled during the selected time.']);
        }
    }

    public function attendanceLogs(AttendanceLogRequest $request)
    {
        $filters = $request->validated();
        $query = AttendanceRecord::query()
            ->with([
                'user',
                'status',
                'session.room',
                'session.opener',
                'session.offering.course',
                'session.offering.section',
                'session.verificationLogs' => fn ($logs) => $logs->with('type')->latest('verified_at'),
            ]);

        $query->when($filters['offering_id'] ?? null, fn ($records, $offeringId) => $records->whereHas(
            'session', fn ($sessions) => $sessions->where('course_offering_id', $offeringId)
        ));
        $query->when($filters['student_id'] ?? null, fn ($records, $studentId) => $records->where('user_id', $studentId));
        $query->when($filters['status'] ?? null, fn ($records, $status) => $records->whereHas(
            'status', fn ($statuses) => $statuses->whereRaw('LOWER(status_name) = ?', [strtolower($status)])
        ));
        $query->when($filters['date_from'] ?? null, fn ($records, $date) => $records->whereHas(
            'session', fn ($sessions) => $sessions->whereDate('session_date', '>=', $date)
        ));
        $query->when($filters['date_to'] ?? null, fn ($records, $date) => $records->whereHas(
            'session', fn ($sessions) => $sessions->whereDate('session_date', '<=', $date)
        ));

        $summary = collect(['Present', 'Late', 'Absent'])->mapWithKeys(fn ($status) => [
            $status => (clone $query)->whereHas('status', fn ($statuses) => $statuses->whereRaw('LOWER(status_name) = ?', [strtolower($status)]))->count(),
        ]);
        $logs = $query->latest('check_in_at')->paginate(PageSize::resolve(20))->withQueryString();
        $offerings = CourseOffering::with(['course', 'section'])->orderByDesc('academic_year')->get();
        $students = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->orderBy('last_name')->get();

        return view('admin.attendance-logs', compact('logs', 'offerings', 'students', 'summary'));
    }

    public function verificationActivity(Request $request)
    {
        $filters = $request->validate([
            'type' => ['nullable', 'in:Barcode,Face'],
            'result' => ['nullable', 'in:accepted,rejected'],
            'context' => ['nullable', 'in:scheduled,off_schedule'],
            'student_id' => ['nullable', 'integer', 'exists:users,user_id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $query = VerificationLog::query()->with([
            'user',
            'type',
            'device.room',
            'session.room',
            'session.opener',
            'session.offering.course',
            'session.offering.section',
            'evidence',
        ]);
        $query->when($filters['type'] ?? null, fn ($logs, $type) => $logs->whereHas('type', fn ($types) => $types->where('type_name', $type)));
        $query->when($filters['result'] ?? null, fn ($logs, $result) => $logs->where('result', $result));
        $query->when($filters['context'] ?? null, fn ($logs, $context) => $context === 'scheduled' ? $logs->whereNotNull('session_id') : $logs->whereNull('session_id'));
        $query->when($filters['student_id'] ?? null, fn ($logs, $studentId) => $logs->where('user_id', $studentId));
        $query->when($filters['date_from'] ?? null, fn ($logs, $date) => $logs->whereDate('verified_at', '>=', $date));
        $query->when($filters['date_to'] ?? null, fn ($logs, $date) => $logs->whereDate('verified_at', '<=', $date));

        $summary = [
            'total' => (clone $query)->count(),
            'accepted' => (clone $query)->where('result', 'accepted')->count(),
            'rejected' => (clone $query)->where('result', 'rejected')->count(),
            'off_schedule' => (clone $query)->whereNull('session_id')->count(),
            'mismatches' => (clone $query)->where('failure_reason', 'face_mismatch')->count(),
        ];
        $logs = $query->latest('verified_at')->latest('verification_id')->paginate(PageSize::resolve(30))->withQueryString();
        $stages = app(VerificationStagePresenter::class)->forLogs($logs->getCollection());
        $students = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->orderBy('last_name')->get();
        $rooms = Room::query()->get()->keyBy('room_id');
        $instructors = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Instructor'))->get()->keyBy('user_id');
        $types = VerificationType::whereIn('type_name', ['Barcode', 'Face'])->orderBy('type_name')->get();

        return view('admin.verification-activity', compact('logs', 'students', 'rooms', 'instructors', 'types', 'summary', 'stages'));
    }

    private function withAcademicSection(array $attributes, AcademicSectionResolver $sections): array
    {
        $academicSection = $sections->resolve($attributes['program'], (int) $attributes['year_level'], $attributes['section']);
        unset($attributes['program'], $attributes['year_level'], $attributes['section']);
        $attributes['academic_section_id'] = $academicSection->section_id;

        return $attributes;
    }
}
