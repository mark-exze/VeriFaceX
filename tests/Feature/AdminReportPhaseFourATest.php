<?php

namespace Tests\Feature;

use App\Enums\AttendanceMethod;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\BarcodeCredential;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\FaceEmbedding;
use App\Models\OccupancyLog;
use App\Models\Role;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminReportPhaseFourATest extends TestCase
{
    use RefreshDatabase;

    private User $administrator;

    private User $instructor;

    private User $otherInstructor;

    private User $student;

    private User $otherStudent;

    private CourseOffering $offering;

    private CourseOffering $otherOffering;

    private Room $room;

    private Camera $camera;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-08-10 14:00:00');
        $this->administrator = $this->userWithRole('Administrator');
        $this->instructor = $this->userWithRole('Instructor');
        $this->student = $this->userWithRole('Student');
        $this->otherInstructor = $this->createUser('Instructor', 'REPORT-INSTRUCTOR');
        $this->otherStudent = $this->createUser('Student', 'REPORT-STUDENT');
        $this->offering = CourseOffering::where('instructor_id', $this->instructor->user_id)->firstOrFail();
        $this->otherOffering = CourseOffering::createUnique([
            'course_id' => $this->offering->course_id,
            'instructor_id' => $this->otherInstructor->user_id,
            'section_id' => $this->offering->section_id,
            'semester' => 'Second Semester',
            'academic_year' => '2026-2027',
            'status' => 'active',
        ]);
        $this->room = Room::where('room_name', 'ABCB 18')->firstOrFail();
        $this->camera = Camera::where('room_id', $this->room->room_id)->where('camera_type', 'line_crossing')->firstOrFail();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_admin_reports_require_administrator_role(): void
    {
        $url = route('admin.reports');
        $this->get($url)->assertRedirect();
        $this->actingAs($this->student)->get($url)->assertForbidden();
        $this->actingAs($this->instructor)->get($url)->assertForbidden();
        $this->actingAs($this->administrator)->get($url)->assertOk();
    }

    public function test_attendance_report_filters_and_metrics_use_authoritative_records(): void
    {
        $selected = $this->createSession($this->offering, '2026-08-05');
        $other = $this->createSession($this->otherOffering, '2026-07-20');
        $this->attendance($selected, $this->student, 'Present', AttendanceMethod::MultiVerification);
        $this->attendance($selected, $this->otherStudent, 'Absent', AttendanceMethod::Manual);
        $this->attendance($other, $this->otherStudent, 'Late', AttendanceMethod::Barcode);

        $response = $this->actingAs($this->administrator)->get(route('admin.reports', [
            'report' => 'attendance',
            'date_from' => '2026-08-01',
            'date_to' => '2026-08-10',
            'course_id' => $this->offering->course_id,
            'offering_id' => $this->offering->offering_id,
            'instructor_id' => $this->instructor->user_id,
            'student_id' => $this->student->user_id,
            'attendance_status' => 'Present',
            'attendance_method' => 'multi_verification',
        ]));

        $response->assertOk()
            ->assertSee('VeriFaceX Reports')->assertSee('Attendance Report')
            ->assertSee($this->student->university_id)
            ->assertSee('Multi Verification')
            ->assertViewHas('attendanceRecords', fn ($records): bool => $records->count() === 1
                && $records->first()->user_id === $this->student->user_id)
            ->assertViewHas('metrics', fn (array $metrics): bool => $metrics['Total Records'] === 1
                && $metrics['Present'] === 1
                && $metrics['Late'] === 0
                && $metrics['Absent'] === 0
                && count($metrics) === 4);
    }

    public function test_date_and_filter_ids_are_validated_safely(): void
    {
        $this->actingAs($this->administrator)
            ->get(route('admin.reports', ['date_from' => '2026-08-10', 'date_to' => '2026-08-01']))
            ->assertSessionHasErrors('date_to');
        $this->get(route('admin.reports', ['course_id' => 999999]))
            ->assertSessionHasErrors('course_id');
    }

    public function test_session_report_reuses_comparison_and_entry_indicator_semantics(): void
    {
        $matching = $this->createSession($this->offering, '2026-08-08');
        $this->attendance($matching, $this->student, 'Present', AttendanceMethod::MultiVerification);
        $this->occupancy($matching, 1, now()->subMinute());

        $noData = $this->createSession($this->offering, '2026-08-09');
        $this->attendance($noData, $this->otherStudent, 'Late', AttendanceMethod::Barcode);

        $anomaly = $this->createSession($this->otherOffering, '2026-08-10');
        $this->occupancy($anomaly, 2, now()->subSeconds(20));

        $attendanceHigher = $this->createSession($this->offering, '2026-08-07');
        $this->attendance($attendanceHigher, $this->student, 'Present', AttendanceMethod::MultiVerification);
        $this->attendance($attendanceHigher, $this->otherStudent, 'Late', AttendanceMethod::Barcode);
        $this->occupancy($attendanceHigher, 1, now()->subMinute());

        $response = $this->actingAs($this->administrator)
            ->get(route('admin.reports', ['report' => 'sessions']));

        $response->assertOk()
            ->assertSee('VeriFaceX Reports')->assertSee('Session / Occupancy Report')
            ->assertSee('Match')
            ->assertSee('No Occupancy Data')
            ->assertSee('Possible Entry Anomaly')
            ->assertSee('does not identify a person or prove tailgating')
            ->assertViewHas('sessionComparisons', fn ($comparisons): bool => $comparisons[$matching->session_id]['status'] === 'match'
                && $comparisons[$noData->session_id]['status'] === 'no_occupancy_data'
                && $comparisons[$anomaly->session_id]['direction'] === 'occupancy_higher'
                && $comparisons[$attendanceHigher->session_id]['direction'] === 'attendance_higher')
            ->assertViewHas('sessionEntryIndicators', fn ($indicators): bool => $indicators[$anomaly->session_id]['status'] === 'possible_entry_anomaly');
    }

    public function test_reports_are_print_ready_and_do_not_expose_sensitive_data(): void
    {
        $session = $this->createSession($this->offering, '2026-08-10');
        $this->attendance($session, $this->student, 'Present', AttendanceMethod::MultiVerification);
        $sensitiveHash = str_repeat('a', 64);
        BarcodeCredential::forceCreate([
            'user_id' => $this->student->user_id,
            'barcode_value_hash' => $sensitiveHash,
            'is_active' => true,
            'issued_at' => now(),
        ]);
        FaceEmbedding::forceCreate([
            'user_id' => $this->student->user_id,
            'embedding_vector' => array_fill(0, 128, 0.123456),
            'model_version' => config('biometrics.phase_2a_model_version'),
        ]);

        $this->actingAs($this->administrator)->get(route('admin.reports'))
            ->assertOk()
            ->assertSee('Print This Page')
            ->assertSee('window.print()')
            ->assertSee('admin-reports', false)
            ->assertSee('Generated:')
            ->assertDontSee($sensitiveHash)
            ->assertDontSee('embedding_vector')
            ->assertDontSee('pending_token')
            ->assertDontSee('track_id');
    }

    private function createSession(CourseOffering $offering, string $date): AttendanceSession
    {
        return AttendanceSession::create([
            'course_offering_id' => $offering->offering_id,
            'room_id' => $this->room->room_id,
            'opened_by' => $offering->instructor_id,
            'session_date' => $date,
            'opens_at' => $date.' 08:00:00',
            'status' => 'open',
        ]);
    }

    private function attendance(AttendanceSession $session, User $student, string $status, AttendanceMethod $method): void
    {
        AttendanceRecord::create([
            'session_id' => $session->session_id,
            'user_id' => $student->user_id,
            'status_id' => AttendanceStatus::where('status_name', $status)->firstOrFail()->status_id,
            'check_in_at' => $session->session_date->toDateString().' 08:05:00',
            'attendance_method' => $method,
        ]);
    }

    private function occupancy(AttendanceSession $session, int $resulting, Carbon $observedAt): void
    {
        OccupancyLog::create([
            'session_id' => $session->session_id,
            'camera_id' => $this->camera->camera_id,
            'direction' => 'IN',
            'enter_count' => 1,
            'exit_count' => 0,
            'resulting_occupancy' => $resulting,
            'observed_at' => $observedAt,
        ]);
    }

    private function createUser(string $role, string $universityId): User
    {
        return User::create([
            'university_id' => $universityId,
            'email' => strtolower($universityId).'@gmail.com',
            'password' => 'development-only-password',
            'first_name' => $universityId,
            'last_name' => 'User',
            'role_id' => Role::where('role_name', $role)->firstOrFail()->role_id,
            'status' => 'Active',
        ]);
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }
}
