<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\FaceReenrollmentRequest;
use App\Models\OccupancyLog;
use App\Models\PasswordChangeRequest;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Models\VerificationLog;
use App\Services\Security\RecordArchiveService;
use Illuminate\View\View;

class WorkspaceController extends Controller
{
    public function users(): View
    {
        $sections = [];
        foreach (['Student' => ['Students', 'admin.students'], 'Instructor' => ['Instructors', 'admin.faculty']] as $role => [$title, $route]) {
            $sections[] = [
                'title' => $title, 'route' => $route, 'icon' => 'ri-group-line',
                'total' => RecordArchiveService::exclude(User::query(), 'users', 'user_id')->whereHas('role', fn ($q) => $q->where('role_name', $role))->count(),
                'description' => 'Manage '.strtolower($title).' accounts and portal access.',
            ];
        }

        return view('admin.users', compact('sections'));
    }

    public function academics(): View
    {
        $sections = [
            ['title' => 'Course Catalog', 'route' => 'admin.courses', 'icon' => 'ri-book-open-line', 'total' => Course::count(), 'description' => 'Browse and manage courses.'],
            ['title' => 'Year & Sections', 'route' => 'admin.course-offerings', 'icon' => 'ri-presentation-line', 'total' => CourseOffering::count(), 'action' => 'Browse sections', 'description' => 'Choose a section and course to review enrolled students.'],
            ['title' => 'Rooms', 'route' => 'admin.rooms', 'icon' => 'ri-building-line', 'total' => Room::count(), 'description' => 'Browse and manage teaching spaces.'],
        ];
        $sections[] = ['title' => 'Schedules', 'route' => 'admin.schedules', 'icon' => 'ri-calendar-line', 'total' => Schedule::count(), 'description' => 'View lecture and laboratory meeting schedules.'];
        $sections[] = ['title' => 'Enrollments', 'route' => 'admin.teaching.enrollment', 'icon' => 'ri-team-line', 'description' => 'Manage student membership in course offerings.'];

        return view('admin.academics', compact('sections'));
    }

    public function operations(): View
    {
        $sections = [
            ['title' => 'Facial Enrollment', 'route' => 'admin.face-enrollment', 'icon' => 'ri-user-smile-line', 'total' => User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->count(), 'unit' => 'students', 'description' => 'Manage student facial enrollment.'],
            ['title' => 'Face Approvals', 'route' => 'admin.face-reenrollment-requests.index', 'icon' => 'ri-user-follow-line', 'total' => FaceReenrollmentRequest::count(), 'description' => 'Review facial re-enrollment requests.'],
            ['title' => 'Password Approvals', 'route' => 'admin.password-change-approvals.index', 'icon' => 'ri-key-2-line', 'total' => PasswordChangeRequest::where('status', 'pending')->whereHas('student', fn ($student) => $student->whereHas('role', fn ($role) => $role->where('role_name', 'Student')))->count(), 'unit' => 'pending requests', 'action' => 'Review requests', 'description' => 'Approve student password changes and review request history.'],
            ['title' => 'Live Monitoring', 'route' => 'admin.live-monitoring.index', 'icon' => 'ri-live-line', 'total' => AttendanceSession::where('status', 'open')->count(), 'unit' => 'open sessions', 'action' => 'Open monitoring', 'description' => 'Open room monitoring and active sessions.'],
            ['title' => 'Attendance Logs', 'route' => 'admin.attendance-logs', 'icon' => 'ri-calendar-check-line', 'total' => AttendanceRecord::count(), 'description' => 'Review attendance records and outcomes.'],
            ['title' => 'Verification Activity', 'route' => 'admin.verification-activity', 'icon' => 'ri-shield-check-line', 'total' => VerificationLog::count(), 'description' => 'Review identity verification results.'],
            ['title' => 'Occupancy Logs', 'route' => 'admin.occupancy-logs', 'icon' => 'ri-group-line', 'total' => OccupancyLog::count(), 'description' => 'Review room entry, exit and occupancy records.'],
        ];

        return view('admin.operations', compact('sections'));
    }
}
