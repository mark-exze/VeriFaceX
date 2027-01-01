<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\Admin\ActivityAdminController;
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\BulkInstructorController;
use App\Http\Controllers\Admin\DataManagementController;
use App\Http\Controllers\Admin\EvaluationController;
use App\Http\Controllers\Admin\EvidenceImageController;
use App\Http\Controllers\Admin\FaceReenrollmentRequestController;
use App\Http\Controllers\Admin\FacialEnrollmentController;
use App\Http\Controllers\Admin\LiveMonitoringController as AdminLiveMonitoringController;
use App\Http\Controllers\Admin\OccupancyLogController;
use App\Http\Controllers\Admin\OperationalAttentionController;
use App\Http\Controllers\Admin\PasswordChangeApprovalController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\StudentCredentialController;
use App\Http\Controllers\Admin\StudentImportController;
use App\Http\Controllers\Admin\WorkspaceController;
use App\Http\Controllers\Api\AttendanceController;
use App\Http\Controllers\Api\EntryEvidenceController;
use App\Http\Controllers\Api\FaceConfirmationController;
use App\Http\Controllers\Api\FacialIdentificationController;
use App\Http\Controllers\Api\FacialVerificationController;
use App\Http\Controllers\Api\OccupancyEventController;
use App\Http\Controllers\Api\OccupancyIdentityLinkController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CameraEvaluationController;
use App\Http\Controllers\CameraStreamController;
use App\Http\Controllers\DestructiveActionPreviewController;
use App\Http\Controllers\FilterOptionsController;
use App\Http\Controllers\Instructor\LiveAttendanceMonitorController;
use App\Http\Controllers\Instructor\MonitoringStationController;
use App\Http\Controllers\Instructor\OccupancyMonitorController;
use App\Http\Controllers\Instructor\ReportController as InstructorReportController;
use App\Http\Controllers\InstructorController;
use App\Http\Controllers\SoftwareEvaluationController;
use App\Http\Controllers\Student\FaceEnrollmentController as StudentFaceEnrollmentController;
use App\Http\Controllers\Student\NotificationController;
use App\Http\Controllers\Student\PrivacyConsentController;
use App\Http\Controllers\Student\StudentCredentialController as StudentSelfCredentialController;
use App\Http\Controllers\StudentController;
use App\Http\Middleware\EnsureLearningActivityEnabled;
use App\Http\Middleware\GuardDestructiveActions;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::get('/', function () {
    return view('welcome');
})->name('landing');
Route::view('/privacy', 'privacy')->name('privacy');
Route::view('/terms', 'terms')->name('terms');

Route::middleware(['auth', GuardDestructiveActions::class])->group(function () {
    Route::post('/safeguards/preview', DestructiveActionPreviewController::class)
        ->middleware(['role:Administrator,Instructor', 'throttle:60,1'])->name('safeguards.preview');
    Route::get('/evaluation', [SoftwareEvaluationController::class, 'show'])->name('evaluation.show');
    Route::post('/evaluation', [SoftwareEvaluationController::class, 'store'])->name('evaluation.store');

    Route::middleware('role:Administrator')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/data-management', [DataManagementController::class, 'index'])->name('data.index');
        Route::delete('/data-management/{type}', [DataManagementController::class, 'destroy'])->name('data.destroy');
        Route::post('/data-management/{type}/archive', [DataManagementController::class, 'archive'])->name('data.archive');
        Route::post('/data-management/{type}/restore', [DataManagementController::class, 'restore'])->name('data.restore');
        Route::get('/notifications/feed', [NotificationController::class, 'index'])->middleware('throttle:60,1')->name('notifications.feed');
        Route::post('/notifications/read', [NotificationController::class, 'read'])->middleware('throttle:60,1')->name('notifications.read');
        Route::post('/notifications/push', [NotificationController::class, 'subscribe'])->middleware('throttle:60,1')->name('notifications.push');
        Route::delete('/notifications/push', [NotificationController::class, 'unsubscribe'])->middleware('throttle:60,1')->name('notifications.push.delete');
        Route::get('/camera-evaluation/results', [CameraEvaluationController::class, 'results'])->middleware(EnsureLearningActivityEnabled::class)->name('camera-evaluation.results');
        Route::get('/evaluations/export', [EvaluationController::class, 'export'])->name('evaluations.export');
        Route::get('/evaluations', [EvaluationController::class, 'index'])->name('evaluations.index');
        Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/users', [WorkspaceController::class, 'users'])->name('users');
        Route::get('/academics', [WorkspaceController::class, 'academics'])->name('academics');
        Route::get('/operations', [WorkspaceController::class, 'operations'])->name('operations');
        Route::get('/evidence/entries/{entryEvidence}', [EvidenceImageController::class, 'entry'])->name('evidence.entries.show');
        Route::get('/evidence/verifications/{verificationEvidence}', [EvidenceImageController::class, 'verification'])->name('evidence.verifications.show');
        Route::get('/students', [AdminController::class, 'students'])->name('students');
        Route::get('/password-change-approvals', [PasswordChangeApprovalController::class, 'index'])->name('password-change-approvals.index');
        Route::post('/password-change-approvals/approve-all', [PasswordChangeApprovalController::class, 'approveAll'])->name('password-change-approvals.approve-all');
        Route::post('/password-change-approvals/{id}/approve', [PasswordChangeApprovalController::class, 'approve'])->name('password-change-approvals.approve');
        Route::post('/password-change-approvals/{id}/reject', [PasswordChangeApprovalController::class, 'reject'])->name('password-change-approvals.reject');
        Route::post('/students', [AdminController::class, 'storeStudent'])->name('students.store');
        Route::post('/students/import', StudentImportController::class)->name('students.import');
        Route::get('/students-import-template.csv', [StudentImportController::class, 'template'])->name('students.import-template');
        Route::put('/students/bulk-update', [AdminController::class, 'bulkUpdateStudents'])->name('students.bulk-update');
        Route::put('/students/bulk-deactivate', [AdminController::class, 'bulkDeactivateStudents'])->name('students.bulk-deactivate');
        Route::put('/students/bulk-reactivate', [AdminController::class, 'bulkReactivateStudents'])->name('students.bulk-reactivate');
        Route::get('/students/{student}/barcode/image', [StudentCredentialController::class, 'image'])->name('students.barcode.image');
        Route::get('/students/{student}/barcode', [StudentCredentialController::class, 'show'])->name('students.barcode');
        Route::get('/students/{student}/pdf417/preview', [StudentCredentialController::class, 'preview'])->name('students.pdf417.preview');
        Route::get('/students/{student}/pdf417', [StudentCredentialController::class, 'download'])->name('students.pdf417');
        Route::put('/students/{id}', [AdminController::class, 'updateStudent'])->name('students.update');
        Route::put('/students/{id}/password', [AdminController::class, 'resetStudentPassword'])->name('students.password');
        Route::post('/students/{id}/password-request/approve', [AdminController::class, 'approveStudentPasswordRequest'])->name('students.password-request.approve');
        Route::post('/students/{id}/password-request/reject', [AdminController::class, 'rejectStudentPasswordRequest'])->name('students.password-request.reject');
        Route::put('/students/{id}/reactivate', [AdminController::class, 'reactivateStudent'])->name('students.reactivate');
        Route::delete('/students/{id}', [AdminController::class, 'destroyStudent'])->name('students.destroy');

        Route::get('/faculty', [AdminController::class, 'faculty'])->name('faculty');
        Route::post('/faculty', [AdminController::class, 'storeFaculty'])->name('faculty.store');
        Route::put('/faculty/bulk-status', [BulkInstructorController::class, 'update'])->name('faculty.bulk-status');
        Route::put('/faculty/{id}', [AdminController::class, 'updateFaculty'])->name('faculty.update');
        Route::put('/faculty/{id}/password', [AdminController::class, 'resetFacultyPassword'])->name('faculty.password');
        Route::put('/faculty/{id}/reactivate', [AdminController::class, 'reactivateFaculty'])->name('faculty.reactivate');
        Route::delete('/faculty/{id}', [AdminController::class, 'destroyFaculty'])->name('faculty.destroy');

        Route::get('/courses', [AdminController::class, 'courses'])->name('courses');
        Route::post('/courses', [AdminController::class, 'storeCourse'])->name('courses.store');
        Route::put('/courses/{id}', [AdminController::class, 'updateCourse'])->name('courses.update');
        Route::put('/courses/{id}/deactivate', [AdminController::class, 'deactivateCourse'])->name('courses.deactivate');
        Route::put('/courses/{id}/reactivate', [AdminController::class, 'reactivateCourse'])->name('courses.reactivate');

        Route::get('/course-offerings', [AdminController::class, 'courseOfferings'])->name('course-offerings');
        Route::post('/course-offerings', [AdminController::class, 'storeCourseOffering'])->name('course-offerings.store');
        Route::put('/course-offerings/{id}', [AdminController::class, 'updateCourseOffering'])->name('course-offerings.update');
        Route::delete('/course-offerings/{id}', [AdminController::class, 'destroyCourseOffering'])->name('course-offerings.destroy');

        Route::get('/enrollments', [AdminController::class, 'enrollments'])->name('enrollments');
        Route::post('/enrollments', [AdminController::class, 'storeEnrollment'])->name('enrollments.store');
        Route::delete('/enrollments/{id}', [AdminController::class, 'destroyEnrollment'])->name('enrollments.destroy');

        Route::get('/rooms', [AdminController::class, 'rooms'])->name('rooms');
        Route::post('/rooms', [AdminController::class, 'storeRoom'])->name('rooms.store');
        Route::put('/rooms/{id}', [AdminController::class, 'updateRoom'])->name('rooms.update');
        Route::put('/rooms/{id}/reactivate', [AdminController::class, 'reactivateRoom'])->name('rooms.reactivate');
        Route::delete('/rooms/{id}', [AdminController::class, 'destroyRoom'])->name('rooms.destroy');

        Route::get('/schedules', [AdminController::class, 'schedules'])->name('schedules');
        Route::post('/schedules', [AdminController::class, 'storeSchedule'])->name('schedules.store');
        Route::put('/schedules/{id}', [AdminController::class, 'updateSchedule'])->name('schedules.update');
        Route::put('/schedules/{id}/deactivate', [AdminController::class, 'deactivateSchedule'])->name('schedules.deactivate');
        Route::put('/schedules/{id}/reactivate', [AdminController::class, 'reactivateSchedule'])->name('schedules.reactivate');
        Route::delete('/schedules/{id}', [AdminController::class, 'destroySchedule'])->name('schedules.destroy');

        Route::get('/face-enrollment', [FacialEnrollmentController::class, 'index'])->name('face-enrollment');
        Route::post('/face-enrollment/{student}', [FacialEnrollmentController::class, 'store'])->name('face-enrollment.store');
        Route::get('/face-reenrollment-requests', [FaceReenrollmentRequestController::class, 'index'])->name('face-reenrollment-requests.index');
        Route::get('/face-reenrollment-requests/{reenrollmentRequest}/reference-image', [FaceReenrollmentRequestController::class, 'referenceImage'])->middleware('throttle:30,1')->name('face-reenrollment-requests.reference-image');
        Route::post('/face-reenrollment-requests/{reenrollmentRequest}/approve', [FaceReenrollmentRequestController::class, 'approve'])->name('face-reenrollment-requests.approve');
        Route::post('/face-reenrollment-requests/{reenrollmentRequest}/reject', [FaceReenrollmentRequestController::class, 'reject'])->name('face-reenrollment-requests.reject');
        Route::get('/live-monitoring', [AdminLiveMonitoringController::class, 'index'])->name('live-monitoring.index');
        Route::get('/live-monitoring/{room}/state', [AdminLiveMonitoringController::class, 'state'])->middleware('throttle:90,1')->name('live-monitoring.state');
        Route::get('/live-monitoring/{room}', [AdminLiveMonitoringController::class, 'show'])->name('live-monitoring.show');

        Route::get('/attendance-logs', [AdminController::class, 'attendanceLogs'])->name('attendance-logs');
        Route::get('/verification-activity', [AdminController::class, 'verificationActivity'])->name('verification-activity');
        Route::get('/occupancy-logs', [OccupancyLogController::class, 'index'])->name('occupancy-logs');
        Route::get('/operational-attention', [OperationalAttentionController::class, 'index'])->name('operational-attention');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports');

    });

    Route::post('/admin/session/heartbeat', fn () => response()->noContent())
        ->middleware('role:Administrator')->name('admin.session.heartbeat');

    Route::middleware('role:Instructor')->prefix('instructor')->name('instructor.')->group(function () {
        Route::get('/notifications/feed', [NotificationController::class, 'index'])->middleware('throttle:60,1')->name('notifications.feed');
        Route::post('/notifications/read', [NotificationController::class, 'read'])->middleware('throttle:60,1')->name('notifications.read');
        Route::post('/notifications/push', [NotificationController::class, 'subscribe'])->middleware('throttle:60,1')->name('notifications.push');
        Route::delete('/notifications/push', [NotificationController::class, 'unsubscribe'])->middleware('throttle:60,1')->name('notifications.push.delete');
        Route::get('/dashboard', [InstructorController::class, 'dashboard'])->name('dashboard');
        Route::get('/schedule', [InstructorController::class, 'schedule'])->name('schedule');
        Route::get('/courses', [InstructorController::class, 'courses'])->name('courses');
        Route::get('/courses/sections/{section}', [InstructorController::class, 'sectionCourses'])->name('courses.section');
        Route::post('/courses', [InstructorController::class, 'storeCourse'])->name('courses.store');
        Route::get('/courses/{course}/edit', [InstructorController::class, 'editCourse'])->name('courses.edit');
        Route::put('/courses/{course}', [InstructorController::class, 'updateCourse'])->name('courses.update');
        Route::put('/courses/{course}/deactivate', [InstructorController::class, 'deactivateCourse'])->name('courses.deactivate');
        Route::put('/courses/{course}/reactivate', [InstructorController::class, 'reactivateCourse'])->name('courses.reactivate');
        Route::delete('/courses/{course}', [InstructorController::class, 'deleteCourse'])->name('courses.destroy');
        Route::delete('/schedules/{schedule}', [InstructorController::class, 'deleteSchedule'])->name('schedules.destroy');
        Route::put('/schedules/{schedule}/deactivate', [InstructorController::class, 'deactivateSchedule'])->name('schedules.deactivate');
        Route::put('/schedules/{schedule}/reactivate', [InstructorController::class, 'reactivateSchedule'])->name('schedules.reactivate');
        Route::get('/class-roster/{course}', [InstructorController::class, 'classRoster'])->name('class-roster');
        Route::get('/enrollment', [InstructorController::class, 'enrollment'])->name('enrollment');
        Route::post('/enrollment', [InstructorController::class, 'enrollStudents'])->name('enrollment.enroll');
        Route::delete('/enrollment/{enrollmentId}', [InstructorController::class, 'removeStudent'])->name('enrollment.remove');
        Route::get('/attendance-sessions', [InstructorController::class, 'attendanceSessions'])->name('attendance-sessions.index');
        Route::get('/live-monitoring', [MonitoringStationController::class, 'index'])->name('live-monitoring.index');
        Route::get('/monitoring-station/{room}', [MonitoringStationController::class, 'show'])->name('monitoring-station.show');
        Route::post('/attendance-sessions', [InstructorController::class, 'storeAttendanceSession'])->name('attendance-sessions.store');
        Route::get('/attendance-sessions/{attendanceSession}', [InstructorController::class, 'showAttendanceSession'])->name('attendance-sessions.show');
        Route::get('/attendance-sessions/{attendanceSession}/monitor', [LiveAttendanceMonitorController::class, 'redirectInstructor'])->name('attendance-sessions.monitor');
        Route::post('/attendance-sessions/{attendanceSession}/open', [InstructorController::class, 'openAttendanceSession'])->name('attendance-sessions.open');
        Route::post('/attendance-sessions/{attendanceSession}/close', [InstructorController::class, 'closeAttendanceSession'])->name('attendance-sessions.close');
        Route::post('/attendance-sessions/{attendanceSession}/cancel', [InstructorController::class, 'cancelAttendanceSession'])->name('attendance-sessions.cancel');
        Route::get('/profile', [InstructorController::class, 'profile'])->name('profile');
        Route::post('/profile', [InstructorController::class, 'updateProfile'])->name('profile.update');
        Route::post('/profile/change-password', [InstructorController::class, 'changePassword'])->name('profile.change-password');
        Route::get('/reports', [InstructorReportController::class, 'index'])->name('reports');
        Route::get('/reports/export.csv', [InstructorReportController::class, 'csv'])->name('reports.csv');
        Route::get('/reports/semester-summary', [InstructorReportController::class, 'semesterSummary'])->name('reports.semester');
        Route::get('/reports/semester-summary/{offering}/{student}/details', [InstructorReportController::class, 'semesterDetails'])->whereNumber(['offering', 'student'])->name('reports.semester.details');

        Route::get('/facial-verification', [FacialVerificationController::class, 'index'])->name('facial-verification');
        Route::get('/occupancy-monitor', [OccupancyMonitorController::class, 'redirectInstructorIndex'])->name('occupancy-monitor');
        Route::get('/attendance-sessions/{attendanceSession}/occupancy', [OccupancyMonitorController::class, 'redirectInstructorSession'])->name('attendance-sessions.occupancy');
    });

    Route::middleware('role:Administrator')->prefix('admin/teaching')->name('admin.teaching.')->group(function () {
        Route::get('/courses', [InstructorController::class, 'courses'])->name('courses');
        Route::post('/courses', [InstructorController::class, 'storeCourse'])->name('courses.store');
        Route::get('/courses/{course}/edit', [InstructorController::class, 'editCourse'])->name('courses.edit');
        Route::put('/courses/{course}', [InstructorController::class, 'updateCourse'])->name('courses.update');
        Route::put('/schedules/{schedule}/deactivate', [InstructorController::class, 'deactivateSchedule'])->name('schedules.deactivate');
        Route::put('/schedules/{schedule}/reactivate', [InstructorController::class, 'reactivateSchedule'])->name('schedules.reactivate');
        Route::get('/class-roster/{course}', [InstructorController::class, 'classRoster'])->name('class-roster');
        Route::get('/enrollment', [InstructorController::class, 'enrollment'])->name('enrollment');
        Route::post('/enrollment', [InstructorController::class, 'enrollStudents'])->name('enrollment.enroll');
        Route::delete('/enrollment/{enrollmentId}', [InstructorController::class, 'removeStudent'])->name('enrollment.remove');
        Route::get('/attendance-sessions', [InstructorController::class, 'attendanceSessions'])->name('attendance-sessions.index');
        Route::get('/live-monitoring', [MonitoringStationController::class, 'index'])->name('live-monitoring.index');
        Route::get('/monitoring-station/{room}', [MonitoringStationController::class, 'show'])->name('monitoring-station.show');
        Route::post('/attendance-sessions', [InstructorController::class, 'storeAttendanceSession'])->name('attendance-sessions.store');
        Route::get('/attendance-sessions/{attendanceSession}', [InstructorController::class, 'showAttendanceSession'])->name('attendance-sessions.show');
        Route::get('/attendance-sessions/{attendanceSession}/monitor', [LiveAttendanceMonitorController::class, 'show'])->name('attendance-sessions.monitor');
        Route::post('/attendance-sessions/{attendanceSession}/open', [InstructorController::class, 'openAttendanceSession'])->name('attendance-sessions.open');
        Route::post('/attendance-sessions/{attendanceSession}/close', [InstructorController::class, 'closeAttendanceSession'])->name('attendance-sessions.close');
        Route::post('/attendance-sessions/{attendanceSession}/cancel', [InstructorController::class, 'cancelAttendanceSession'])->name('attendance-sessions.cancel');
        Route::get('/reports', [InstructorReportController::class, 'index'])->name('reports');
        Route::get('/reports/export.csv', [InstructorReportController::class, 'csv'])->name('reports.csv');
        Route::get('/reports/semester-summary', [InstructorReportController::class, 'semesterSummary'])->name('reports.semester');
        Route::get('/reports/semester-summary/{offering}/{student}/details', [InstructorReportController::class, 'semesterDetails'])->whereNumber(['offering', 'student'])->name('reports.semester.details');

        Route::get('/facial-verification', [FacialVerificationController::class, 'index'])->name('facial-verification');
        Route::get('/occupancy-monitor', [OccupancyMonitorController::class, 'index'])->name('occupancy-monitor');
        Route::get('/attendance-sessions/{attendanceSession}/occupancy', [OccupancyMonitorController::class, 'show'])->name('attendance-sessions.occupancy');
    });

    Route::middleware('role:Student')->prefix('student')->name('student.')->group(function () {
        Route::get('/camera-evaluation', [CameraEvaluationController::class, 'show'])->middleware(EnsureLearningActivityEnabled::class)->name('camera-evaluation.show');
        Route::post('/camera-evaluation', [CameraEvaluationController::class, 'store'])->middleware('throttle:10,1')->block()->middleware(EnsureLearningActivityEnabled::class)->name('camera-evaluation.store');
        Route::post('/camera-evaluation/tab-exit', [CameraEvaluationController::class, 'recordTabExit'])->block()->middleware(EnsureLearningActivityEnabled::class)->name('camera-evaluation.tab-exit');
        Route::get('/privacy-consent', [PrivacyConsentController::class, 'show'])->name('consent.show');
        Route::post('/privacy-consent', [PrivacyConsentController::class, 'store'])->name('consent.store');
        Route::get('/dashboard', [StudentController::class, 'dashboard'])->name('dashboard');
        Route::get('/face-enrollment', [StudentFaceEnrollmentController::class, 'show'])->name('face-enrollment.show');
        Route::post('/face-enrollment', [StudentFaceEnrollmentController::class, 'store'])->name('face-enrollment.store');
        Route::get('/schedule', [StudentController::class, 'schedule'])->name('schedule');
        Route::get('/attendance-history', [StudentController::class, 'attendanceHistory'])->name('attendance.history');
        Route::get('/barcode/image', [StudentSelfCredentialController::class, 'image'])->name('barcode.image');
        Route::get('/barcode/preview', [StudentSelfCredentialController::class, 'preview'])->name('barcode.preview');
        Route::get('/barcode/download', [StudentSelfCredentialController::class, 'download'])->name('barcode.download');
        Route::get('/notifications', [StudentController::class, 'notifications'])->name('notifications');
        Route::get('/notifications/feed', [NotificationController::class, 'index'])->middleware('throttle:60,1')->name('notifications.feed');
        Route::post('/notifications/read', [NotificationController::class, 'read'])->middleware('throttle:60,1')->name('notifications.read');
        Route::post('/notifications/push', [NotificationController::class, 'subscribe'])->middleware('throttle:10,1')->name('notifications.push');
        Route::delete('/notifications/push', [NotificationController::class, 'unsubscribe'])->middleware('throttle:10,1')->name('notifications.push.delete');

        Route::get('/profile', [StudentController::class, 'profile'])->name('profile');
        Route::post('/profile/change-password', [StudentController::class, 'changePassword'])->name('profile.change-password');
        Route::post('/profile/password-change-request', [StudentController::class, 'requestPasswordChange'])->name('profile.password-change-request');
    });
});

Route::middleware(['auth', 'role:Instructor,Administrator'])->prefix('api')->group(function () {
    Route::post('/attendance/barcode', [AttendanceController::class, 'recordBarcode'])->name('api.attendance.barcode');
    Route::post('/attendance/face-confirmation', [FaceConfirmationController::class, 'store'])->name('api.attendance.face-confirmation');
    Route::post('/facial-verification/{student}', [FacialVerificationController::class, 'verify'])->name('api.facial-verification.verify');
    Route::post('/facial-identification', [FacialIdentificationController::class, 'store'])->middleware('throttle:30,1')->name('api.facial-identification.store');
    Route::post('/occupancy/events', [OccupancyEventController::class, 'store'])->name('api.occupancy.events.store');
    Route::post('/occupancy/entry-evidence', [EntryEvidenceController::class, 'store'])->name('api.occupancy.entry-evidence.store');
    Route::get('/occupancy/sessions/{attendanceSession}', [OccupancyMonitorController::class, 'state'])->name('api.occupancy.sessions.show');
    Route::get('/occupancy/sessions/{attendanceSession}/presence', [OccupancyIdentityLinkController::class, 'state'])->middleware('throttle:60,1')->name('api.occupancy.sessions.presence');
    Route::post('/occupancy/identity-links', [OccupancyIdentityLinkController::class, 'confirm'])->middleware('throttle:30,1')->name('api.occupancy.identity-links.store');
});

// Learning activity: all participant requests use the authenticated student's own attempt.
Route::middleware(['auth', 'role:Student', EnsureLearningActivityEnabled::class])->prefix('activity')->name('activity.')->group(function () {
    Route::get('/', [ActivityController::class, 'index'])->name('index');
    Route::post('/{activity}/begin', [ActivityController::class, 'begin'])->middleware('throttle:10,1')->name('begin');
    Route::get('/attempts/{attempt}', [ActivityController::class, 'show'])->name('show');
    Route::post('/attempts/{attempt}/{action}', [ActivityController::class, 'action'])->middleware('throttle:120,1')->name('action');
});
Route::middleware(['auth', 'role:Administrator', EnsureLearningActivityEnabled::class])->prefix('admin/activities')->name('admin.activities.')->group(function () {
    Route::get('/', [ActivityAdminController::class, 'index'])->name('index');
    Route::get('/create', [ActivityAdminController::class, 'create'])->name('create');
    Route::post('/', [ActivityAdminController::class, 'store'])->name('store');
    Route::get('/{activity}/edit', [ActivityAdminController::class, 'edit'])->name('edit');
    Route::put('/{activity}', [ActivityAdminController::class, 'update'])->name('update');
    Route::put('/{activity}/participation', [ActivityAdminController::class, 'participation'])->name('participation');
    Route::get('/{activity}/results', [ActivityAdminController::class, 'results'])->name('results');
    Route::get('/{activity}/attempts/{attempt}', [ActivityAdminController::class, 'detail'])->name('detail');
    Route::post('/{activity}/attempts/{attempt}/reset', [ActivityAdminController::class, 'reset'])->middleware('throttle:10,1')->name('reset');
});

// Signaling is session-bound, authenticated, CSRF protected, and video-only.
Route::middleware(['auth', 'role:Instructor,Administrator'])->prefix('camera-streams')->name('camera-stream.')->group(function () {
    Route::get('/{attendanceSession}', [CameraStreamController::class, 'show'])->name('show');
    Route::post('/{attendanceSession}/exchange', [CameraStreamController::class, 'exchange'])->middleware('throttle:90,1')->name('exchange');
});

Route::get('/filter-options', FilterOptionsController::class)
    ->middleware(['auth', 'throttle:120,1'])->name('filters.options');
