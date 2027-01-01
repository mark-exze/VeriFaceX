<?php

namespace Tests\Feature;

use App\Enums\AttendanceMethod;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\FaceEmbedding;
use App\Models\OccupancyLog;
use App\Models\Room;
use App\Models\User;
use App\Services\Occupancy\AttendanceOccupancyComparisonService;
use App\Services\Occupancy\EntryAnomalyIndicatorService;
use App\Services\Occupancy\OperationalAttentionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FinalSystemIntegrationPhaseFourDTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Carbon::setTestNow('2026-08-10 14:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_seeded_cross_increment_workflow_is_integrated_across_all_roles(): void
    {
        $administrator = $this->user('Administrator');
        $instructor = $this->user('Instructor');
        $student = $this->user('Student');
        $offering = CourseOffering::with(['course', 'section', 'enrollments'])->where('instructor_id', $instructor->user_id)->firstOrFail();
        $room = Room::where('room_name', 'ABCB 18')->firstOrFail();
        $camera = Camera::where('room_id', $room->room_id)->where('camera_type', 'line_crossing')->firstOrFail();

        foreach ([0.10, 0.11, 0.12] as $value) {
            FaceEmbedding::forceCreate(['user_id' => $student->user_id, 'embedding_vector' => array_fill(0, 128, $value), 'model_version' => config('biometrics.phase_2a_model_version')]);
        }
        $session = AttendanceSession::create([
            'course_offering_id' => $offering->offering_id,
            'room_id' => $room->room_id,
            'opened_by' => $instructor->user_id,
            'session_date' => now()->toDateString(),
            'opens_at' => now()->subHour(),
            'status' => 'open',
        ]);
        AttendanceRecord::create([
            'session_id' => $session->session_id,
            'user_id' => $student->user_id,
            'status_id' => AttendanceStatus::where('status_name', 'Present')->firstOrFail()->status_id,
            'check_in_at' => now(),
            'attendance_method' => AttendanceMethod::MultiVerification,
        ]);
        OccupancyLog::create([
            'session_id' => $session->session_id,
            'camera_id' => $camera->camera_id,
            'direction' => 'IN',
            'enter_count' => 1,
            'exit_count' => 0,
            'resulting_occupancy' => 2,
            'observed_at' => now()->subSeconds(20),
        ]);

        $comparison = app(AttendanceOccupancyComparisonService::class)->compare($session);
        $indicator = app(EntryAnomalyIndicatorService::class)->indicate($session, $comparison);
        $attention = app(OperationalAttentionService::class)->classify($session, $comparison, $indicator);
        $this->assertSame('mismatch', $comparison['status']);
        $this->assertSame('occupancy_higher', $comparison['direction']);
        $this->assertSame('possible_entry_anomaly', $indicator['status']);
        $this->assertSame('needs_review', $attention['status']);

        $this->actingAs($administrator)->get(route('admin.dashboard'))->assertOk()->assertSee('IT 324')->assertSee("Today's Attendance");
        $this->get(route('admin.face-enrollment'))->assertOk()->assertSee($student->university_id)->assertSee('Enrolled')->assertSee('3');
        $this->get(route('admin.attendance-logs'))->assertOk()->assertSee($student->university_id)->assertSee('Multi Verification');
        $this->get(route('admin.occupancy-logs', ['session_id' => $session->session_id]))->assertOk()->assertSee('Possible Entry Anomaly')->assertSee('Needs Review');
        $this->get(route('admin.operational-attention', ['attention_status' => 'needs_review']))->assertOk()->assertSee($offering->course->course_code)->assertSee('Needs Review');
        $this->get(route('admin.reports', ['report' => 'sessions']))->assertOk()->assertSee('Mismatch')->assertSee('Possible Entry Anomaly');

        $this->actingAs($instructor)->get(route('instructor.dashboard'))->assertOk()->assertSee("Today's Attendance", false)->assertSee('View Attendance');
        $this->get(route('instructor.courses'))->assertOk()->assertSee($offering->course->course_code);
        $this->get(route('instructor.class-roster', $offering))->assertOk()->assertSee($student->university_id);
        $this->get(route('instructor.attendance-sessions.show', $session))->assertOk()->assertSee('Recent Verification Attempts')->assertSee('Possible Entry Anomaly')->assertSee('Needs Review')->assertSee($student->university_id);
        $this->get(route('instructor.attendance-sessions.show', $session))->assertOk()->assertSee('Recent room crossings')->assertSee('Current Observed Occupancy')->assertSee('2');

        $this->actingAs($student)->get(route('student.dashboard'))->assertOk()->assertSee($offering->course->course_code)->assertViewHas('attendanceSummary', fn ($summary) => $summary['Present'] > 0)->assertDontSee('embedding_vector');
        $this->get(route('student.schedule'))->assertOk()->assertSee($room->room_name);
        $this->get(route('student.attendance.history'))->assertOk()->assertSee('Present')->assertSee('Multi Verification');

        $this->actingAs($instructor)->post(route('instructor.attendance-sessions.close', $session))->assertRedirect();
        $this->get(route('instructor.attendance-sessions.show', $session->fresh()))->assertOk()->assertDontSee('multiFactorAttendanceApp')->assertSee('Recent room crossings');
    }

    private function user(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }
}
