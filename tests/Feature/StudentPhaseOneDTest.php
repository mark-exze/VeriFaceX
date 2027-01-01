<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\BarcodeCredential;
use App\Models\Camera;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\EntryEvidence;
use App\Models\OccupancyLog;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentPhaseOneDTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $otherStudent;

    private User $instructor;

    private User $administrator;

    private CourseOffering $offering;

    private CourseOffering $otherOffering;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->student = $this->userWithRole('Student');
        $this->otherStudent = User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))
            ->whereKeyNot($this->student->user_id)
            ->firstOrFail();
        $this->instructor = $this->userWithRole('Instructor');
        $this->administrator = $this->userWithRole('Administrator');
        $this->room = Room::firstOrFail();
        $this->offering = $this->createOffering('OWN 101', 'Student Owned Course', $this->student);
        $this->otherOffering = $this->createOffering('OTHER 202', 'Other Student Course', $this->otherStudent);
    }

    public function test_student_routes_enforce_authentication_and_role(): void
    {
        $this->get(route('student.dashboard'))->assertRedirect(route('login'));
        $this->actingAs($this->administrator)->get(route('student.dashboard'))->assertForbidden();
        $this->get(route('student.barcode.preview'))->assertForbidden();
        $this->actingAs($this->instructor)->get(route('student.schedule'))->assertForbidden();
        $this->get(route('student.barcode.download'))->assertForbidden();
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertOk();
        $this->get(route('student.attendance.history'))->assertOk();
        $this->get(route('student.profile'))->assertOk();
        $this->get(route('student.notifications'))->assertRedirect(route('student.dashboard', ['notifications' => 1]));
    }

    public function test_schedule_uses_only_active_student_enrollments_and_renders_frozen_schema_fields(): void
    {
        $schedule = Schedule::create([
            'offering_id' => $this->offering->offering_id,
            'room_id' => $this->room->room_id,
            'day_of_week' => 'Monday',
            'start_time' => '13:00:00',
            'end_time' => '14:30:00',
        ]);
        Schedule::create([
            'offering_id' => $this->otherOffering->offering_id,
            'room_id' => $this->room->room_id,
            'day_of_week' => 'Monday',
            'start_time' => '15:00:00',
            'end_time' => '16:30:00',
        ]);

        $response = $this->actingAs($this->student)->get(route('student.schedule'));
        $response->assertOk()
            ->assertSee('OWN 101')
            ->assertSee('Student Owned Course')
            ->assertSee($this->instructor->full_name)
            ->assertSee($this->room->room_name)
            ->assertSee('1:00 PM')
            ->assertDontSee('aria-label="Sunday"', false)
            ->assertDontSee('OTHER 202');

        Enrollment::where('offering_id', $this->offering->offering_id)->where('student_id', $this->student->user_id)->update(['status' => 'dropped']);
        $this->get(route('student.schedule'))->assertOk()->assertDontSee('OWN 101');
        $this->assertNotNull($schedule->schedule_id);
    }

    public function test_attendance_history_is_isolated_and_filters_by_date_offering_and_status(): void
    {
        $present = $this->recordAttendance($this->offering, $this->student, 'Present', now()->subDay(), 'barcode');
        $this->recordAttendance($this->offering, $this->student, 'Late', now(), 'manual');
        $this->recordAttendance($this->otherOffering, $this->otherStudent, 'Present', now(), 'barcode');

        $this->actingAs($this->student)->get(route('student.attendance.history'))
            ->assertOk()
            ->assertSee('OWN 101')
            ->assertSee('Present')
            ->assertSee('Late')
            ->assertDontSee('OTHER 202');

        $this->get(route('student.attendance.history', ['status' => 'Present']))
            ->assertOk()->assertSee('Present')->assertSee('Barcode')->assertDontSee('Manual');
        $this->get(route('student.attendance.history', ['offering_id' => $this->otherOffering->offering_id]))
            ->assertOk()->assertDontSee('OTHER 202')->assertSee('No attendance records');
        $this->get(route('student.attendance.history', ['offering_id' => $this->offering->offering_id, 'date_from' => now()->toDateString()]))
            ->assertOk()->assertSee('Late')->assertDontSee($present->session->session_date->format('M j, Y'));
    }

    public function test_activity_history_combines_student_barcode_face_entry_and_attendance_events(): void
    {
        $attendance = $this->recordAttendance($this->offering, $this->student, 'Present', now(), 'multi_verification');
        $session = $attendance->session;

        VerificationLog::create([
            'session_id' => $session->session_id,
            'user_id' => $this->student->user_id,
            'verification_type_id' => VerificationType::where('type_name', 'Barcode')->value('verification_type_id'),
            'result' => 'accepted',
            'verified_at' => now()->subMinutes(2),
        ]);
        VerificationLog::create([
            'session_id' => $session->session_id,
            'user_id' => $this->student->user_id,
            'verification_type_id' => VerificationType::where('type_name', 'Face')->value('verification_type_id'),
            'result' => 'rejected',
            'failure_reason' => 'face_mismatch',
            'verified_at' => now()->subMinute(),
        ]);
        $crossing = OccupancyLog::create([
            'session_id' => $session->session_id,
            'camera_id' => Camera::firstOrFail()->camera_id,
            'direction' => 'IN',
            'enter_count' => 1,
            'exit_count' => 0,
            'resulting_occupancy' => 1,
            'observed_at' => now(),
        ]);
        EntryEvidence::create([
            'occupancy_log_id' => $crossing->getKey(),
            'expected_user_id' => $this->student->user_id,
            'recognized_user_id' => $this->student->user_id,
            'status' => 'confirmed',
            'capture_status' => 'captured',
            'face_count' => 1,
            'captured_at' => now(),
        ]);

        $this->actingAs($this->student)->get(route('student.attendance.history'))
            ->assertOk()
            ->assertSee('Barcode verification accepted')
            ->assertSee('Face verification rejected')
            ->assertSee('Face Mismatch')
            ->assertSee('Room entry detected')
            ->assertSee('Present attendance recorded')
            ->assertSee('Multi Verification');

        $this->get(route('student.attendance.history', ['activity' => 'face']))
            ->assertOk()
            ->assertSee('Face verification rejected')
            ->assertDontSee('Barcode verification accepted')
            ->assertDontSee('Room entry detected')
            ->assertDontSee('Present attendance recorded');
    }

    public function test_dashboard_shows_scoped_counts_today_schedule_summary_and_recent_attendance(): void
    {
        Schedule::create(['offering_id' => $this->offering->offering_id, 'room_id' => $this->room->room_id, 'day_of_week' => now()->format('l'), 'start_time' => '13:00:00', 'end_time' => '14:30:00']);
        $this->recordAttendance($this->offering, $this->student, 'Present', now(), 'barcode');
        $this->recordAttendance($this->offering, $this->student, 'Late', now()->subDay(), 'manual');
        $this->recordAttendance($this->otherOffering, $this->otherStudent, 'Absent', now(), 'manual');

        $response = $this->actingAs($this->student)->get(route('student.dashboard'));
        $response->assertOk()
            ->assertViewHas('activeOfferingCount', 2)
            ->assertViewHas('attendanceSummary', fn ($summary) => $summary['Present'] === 1 && $summary['Late'] === 1 && $summary['Absent'] === 0 && count($summary) === 3)
            ->assertViewHas('weeklyTrend', fn ($trend) => $trend->count() === 7
                && $trend->sum('Present') === 1 && $trend->sum('Late') === 1
                && $trend->sum('Absent') === 0 && $trend->last()['Present'] === 1)
            ->assertViewHas('attendanceRate', 100.0)
            ->assertSee('OWN 101')
            ->assertDontSee('OTHER 202');
    }

    public function test_student_profile_displays_only_the_students_own_generated_barcode(): void
    {
        $credentialHash = BarcodeCredential::where('user_id', $this->student->user_id)->value('barcode_value_hash');
        $response = $this->actingAs($this->student)->get(route('student.profile'));
        if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
            file_put_contents($directory.'/student-profile.html', $response->getContent());
        }

        $response->assertOk()
            ->assertDontSee($credentialHash)
            ->assertDontSee('Save Changes')
            ->assertDontSee('name="email"', false)
            ->assertDontSee('Enroll Face')
            ->assertDontSee('facial embeddings')
            ->assertSee('id="studentBarcode"', false)
            ->assertSee(route('student.barcode.image'), false)
            ->assertSee(route('student.barcode.download'), false);

        $this->get(route('student.barcode.image'))
            ->assertOk()
            ->assertHeader('content-type', 'image/svg+xml')
            ->assertHeader('cache-control', 'max-age=0, no-store, private')
            ->assertSee('<svg', false)
            ->assertSee($this->student->university_id)
            ->assertDontSee($this->otherStudent->university_id);

        $this->get(route('student.barcode.preview'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="verifacex-'.$this->student->university_id.'-pdf417.pdf"')
            ->assertHeader('cache-control', 'max-age=0, no-store, private');

        $this->get(route('student.barcode.download'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="verifacex-'.$this->student->university_id.'-pdf417.pdf"');

        $this->actingAs($this->otherStudent)->get(route('student.barcode.preview'))
            ->assertOk()
            ->assertHeader('content-disposition', 'inline; filename="verifacex-'.$this->otherStudent->university_id.'-pdf417.pdf"');
    }

    public function test_dashboard_shows_na_rate_and_uses_neutral_states_without_attendance(): void
    {
        Schedule::create(['offering_id' => $this->offering->offering_id, 'room_id' => $this->room->room_id, 'day_of_week' => now()->format('l'), 'start_time' => '13:00:00', 'end_time' => '14:30:00']);

        $this->actingAs($this->student)->get(route('student.dashboard'))
            ->assertOk()
            ->assertViewHas('attendanceRate', null)
            ->assertSee('Attendance Rate')
            ->assertSee('N/A')
            ->assertSee('Not Recorded')
            ->assertSee('No attendance records yet.');
    }

    public function test_responsive_student_portal_uses_real_scoped_data_and_friendly_labels(): void
    {
        Schedule::create(['offering_id' => $this->offering->offering_id, 'room_id' => $this->room->room_id, 'day_of_week' => 'Monday', 'start_time' => '13:00:00', 'end_time' => '14:30:00']);
        $this->recordAttendance($this->offering, $this->student, 'Present', now(), 'multi_verification');
        $this->recordAttendance($this->otherOffering, $this->otherStudent, 'Late', now(), 'barcode');

        $dashboard = $this->actingAs($this->student)->get(route('student.dashboard'));
        $dashboard->assertOk()
            ->assertSee('Welcome back, '.$this->student->full_name)
            ->assertSee('Attendance Overview')
            ->assertSee('View Full Schedule')
            ->assertSee('View Attendance History')
            ->assertSee('class="mobile-only mobile-card-list"', false)
            ->assertSee('id="studentAttendanceTrend"', false)
            ->assertSee('aria-controls="sidebar"', false)
            ->assertSee('aria-label="Student profile shortcuts"', false)
            ->assertSee(route('student.profile').'#studentBarcode')
            ->assertSee(route('student.profile').'#passwordSecurity')
            ->assertDontSee('aria-controls="profileDropdown"', false)
            ->assertDontSee('OTHER 202')
            ->assertDontSee('embedding_vector')
            ->assertDontSee('pending_token')
            ->assertDontSee('barcode_value_hash');

        $this->get(route('student.schedule'))
            ->assertOk()
            ->assertSee('class="week-calendar"', false)
            ->assertSee('class="schedule-agenda"', false)
            ->assertSee('OWN 101')
            ->assertDontSee('OTHER 202');

        $this->get(route('student.attendance.history'))
            ->assertOk()
            ->assertSee('class="activity-kpi-grid"', false)
            ->assertSee('class="activity-timeline"', false)
            ->assertDontSee('OTHER 202');

        $this->get(route('student.profile'))
            ->assertOk()
            ->assertSee($this->student->university_id)
            ->assertSee('Account Status')
            ->assertSee('Student');
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }

    private function createOffering(string $code, string $title, User $student): CourseOffering
    {
        $course = Course::create(['course_code' => $code, 'course_title' => $title]);
        $offering = CourseOffering::create([
            'course_id' => $course->course_id,
            'instructor_id' => $this->instructor->user_id,
            'section_id' => $student->academic_section_id,
            'semester' => 'First Semester',
            'academic_year' => '2026-2027',
            'status' => 'active',
        ]);
        Enrollment::create(['offering_id' => $offering->offering_id, 'student_id' => $student->user_id, 'enrolled_at' => now(), 'status' => 'active']);

        return $offering;
    }

    private function recordAttendance(CourseOffering $offering, User $student, string $status, $date, string $method): AttendanceRecord
    {
        $session = AttendanceSession::create([
            'course_offering_id' => $offering->offering_id,
            'room_id' => $this->room->room_id,
            'opened_by' => $this->instructor->user_id,
            'session_date' => $date->toDateString(),
            'opens_at' => $date,
            'closes_at' => $date->copy()->addHour(),
            'status' => 'closed',
        ]);

        return AttendanceRecord::create([
            'session_id' => $session->session_id,
            'user_id' => $student->user_id,
            'status_id' => AttendanceStatus::where('status_name', $status)->value('status_id'),
            'check_in_at' => $date,
            'attendance_method' => $method,
        ]);
    }
}
