<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\BarcodeCredential;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\FaceEmbedding;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Models\VerificationLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IncrementOneIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_increment_one_workflow_is_integrated_and_secure(): void
    {
        $this->seed();
        $administrator = $this->userWithRole('Administrator');
        $instructor = $this->userWithRole('Instructor');
        $student = $this->userWithRole('Student');

        $this->actingAs($administrator)->post(route('admin.courses.store'), [
            'course_code' => 'IT E2E',
            'course_title' => 'Increment One Integration',
            'units' => 3,
            'lecture_hours' => 2,
            'laboratory_hours' => 3,
            'year_level' => 4,
            'term' => 'First Semester',
        ])->assertRedirect();
        $course = Course::where('course_code', 'IT E2E')->firstOrFail();

        $this->post(route('admin.course-offerings.store'), [
            'course_id' => $course->course_id,
            'instructor_id' => $instructor->user_id,
            'section_id' => $student->academic_section_id,
            'semester' => 'First Semester',
            'academic_year' => '2026-2027',
            'status' => 'active',
        ])->assertRedirect();
        $offering = CourseOffering::where('course_id', $course->course_id)->firstOrFail();

        $this->post(route('admin.enrollments.store'), [
            'offering_id' => $offering->offering_id,
            'student_id' => $student->user_id,
        ])->assertRedirect();
        $enrollment = Enrollment::where('offering_id', $offering->offering_id)->where('student_id', $student->user_id)->firstOrFail();

        $this->post(route('admin.rooms.store'), [
            'room_name' => 'E2E Lab',
            'building_name' => 'ABCB',
            'floor' => '1st Floor',
            'status' => 'Active',
        ])->assertRedirect();
        $room = Room::where('room_name', 'E2E Lab')->firstOrFail();
        $this->post(route('admin.schedules.store'), [
            'offering_id' => $offering->offering_id,
            'room_id' => $room->room_id,
            'day_of_week' => now()->format('l'),
            'start_time' => '10:00',
            'end_time' => '11:30',
        ])->assertRedirect();
        $schedule = Schedule::where('offering_id', $offering->offering_id)->firstOrFail();

        $rawBarcode = 'verifacex-dev-student-1';
        $credential = BarcodeCredential::where('user_id', $student->user_id)->where('is_active', true)->sole();
        $this->assertSame(BarcodeCredential::hashValue($rawBarcode), $credential->barcode_value_hash);

        $this->actingAs($instructor)
            ->get(route('instructor.courses'))->assertOk()->assertSee('IT E2E');
        $this->get(route('instructor.class-roster', $offering->offering_id))->assertOk()->assertSee($student->university_id);
        $this->post(route('instructor.attendance-sessions.store'), [
            'course_offering_id' => $offering->offering_id,
            'schedule_id' => $schedule->schedule_id,
            'room_id' => $room->room_id,
            'session_date' => now()->toDateString(),
            'opens_at' => now()->format('Y-m-d H:i:s'),
            'status' => 'scheduled',
        ])->assertRedirect();
        $session = AttendanceSession::where('course_offering_id', $offering->offering_id)->firstOrFail();
        $this->post(route('instructor.attendance-sessions.open', $session))->assertRedirect();

        $descriptor = array_fill(0, 128, 0.01);
        foreach (range(1, 3) as $_) {
            FaceEmbedding::forceCreate(['user_id' => $student->user_id, 'embedding_vector' => $descriptor, 'model_version' => config('biometrics.phase_2a_model_version')]);
        }

        $this->postJson(route('api.attendance.barcode'), [
            'session_id' => $session->session_id,
            'barcode' => $rawBarcode,
            'user_id' => $administrator->user_id,
        ])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $pending = $this->postJson(route('api.attendance.barcode'), [
            'session_id' => $session->session_id,
            'barcode' => $rawBarcode,
        ])->assertOk()->assertJsonPath('result', 'face_required');
        $this->assertSame(0, AttendanceRecord::count());
        $accepted = $this->postJson(route('api.attendance.face-confirmation'), [
            'pending_token' => $pending->json('pending_token'),
            'descriptor' => $descriptor,
        ])->assertCreated()
            ->assertJsonPath('result', 'accepted')
            ->assertJsonPath('attendance.user_id', $student->user_id)
            ->assertJsonPath('attendance.status', 'Present');

        $attendance = AttendanceRecord::where('session_id', $session->session_id)->where('user_id', $student->user_id)->sole();
        $this->assertSame('multi_verification', $attendance->attendance_method->value);
        $this->assertSame('Present', $attendance->status->status_name);
        $this->assertSame(1, AttendanceRecord::where('session_id', $session->session_id)->where('user_id', $student->user_id)->count());
        $this->assertDatabaseHas('verification_logs', ['session_id' => $session->session_id, 'user_id' => $student->user_id, 'result' => 'accepted', 'failure_reason' => null]);

        $acceptedLogCount = VerificationLog::where('session_id', $session->session_id)->where('result', 'accepted')->count();
        $this->postJson(route('api.attendance.barcode'), ['session_id' => $session->session_id, 'barcode' => $rawBarcode])
            ->assertConflict()->assertJsonPath('reason', 'duplicate_attendance');
        $this->assertSame(1, AttendanceRecord::where('session_id', $session->session_id)->where('user_id', $student->user_id)->count());
        $this->assertSame($acceptedLogCount, VerificationLog::where('session_id', $session->session_id)->where('result', 'accepted')->count());

        $this->postJson(route('api.attendance.barcode'), ['session_id' => $session->session_id, 'barcode' => 'invalid-e2e-token'])
            ->assertUnprocessable()->assertJsonPath('reason', 'invalid_barcode');
        $this->assertDatabaseHas('verification_logs', ['session_id' => $session->session_id, 'result' => 'rejected', 'failure_reason' => 'invalid_barcode', 'user_id' => null]);

        $this->actingAs($student)->get(route('student.dashboard'))
            ->assertOk()->assertSee('IT E2E')->assertViewHas('attendanceSummary', fn ($summary) => $summary['Present'] === 1);
        $this->get(route('student.attendance.history'))
            ->assertOk()->assertSee('IT E2E')->assertSee('Present')->assertSee('Multi Verification');

        $this->actingAs($instructor)->get(route('instructor.attendance-sessions.show', $session))
            ->assertOk()->assertSee($student->university_id)->assertSee('Present')->assertSee('Multi Verification')->assertSee('Barcode accepted')->assertSee('Face matched')->assertSee('Invalid Barcode');

        $this->actingAs($administrator)->get(route('admin.attendance-logs', [
            'offering_id' => $offering->offering_id,
            'student_id' => $student->user_id,
            'status' => 'Present',
            'date_from' => now()->toDateString(),
            'date_to' => now()->toDateString(),
        ]))->assertOk()
            ->assertSee($student->university_id)->assertSee('IT E2E')->assertSee('Present')->assertSee('Multi Verification')->assertSee($instructor->full_name);

        $this->actingAs($student)->get(route('admin.attendance-logs'))->assertForbidden();
        $this->actingAs($administrator)->get(route('instructor.attendance-sessions.show', $session))->assertForbidden();
        $this->actingAs($instructor)->get(route('student.attendance.history'))->assertForbidden();

        $this->actingAs($instructor)->post(route('instructor.attendance-sessions.close', $session))->assertRedirect();
        $this->postJson(route('api.attendance.barcode'), ['session_id' => $session->session_id, 'barcode' => $rawBarcode])
            ->assertUnprocessable()->assertJsonPath('reason', 'session_not_open');

        $enrollment->update(['status' => 'dropped']);
        $this->post(route('instructor.attendance-sessions.store'), [
            'course_offering_id' => $offering->offering_id,
            'schedule_id' => null,
            'room_id' => $room->room_id,
            'session_date' => now()->addDay()->toDateString(),
            'opens_at' => now()->addDay()->format('Y-m-d H:i:s'),
            'status' => 'open',
        ])->assertRedirect();
        $newSession = AttendanceSession::where('course_offering_id', $offering->offering_id)->where('status', 'open')->sole();
        $this->postJson(route('api.attendance.barcode'), ['session_id' => $newSession->session_id, 'barcode' => $rawBarcode])
            ->assertOk()->assertJsonPath('result', 'face_required');

        $this->actingAs($student)->get(route('student.attendance.history'))
            ->assertOk()->assertSee('IT E2E')->assertSee('Present')->assertSee('Multi Verification');

        foreach ([$accepted->getContent(), $this->get(route('student.profile'))->getContent()] as $rendered) {
            $this->assertStringNotContainsString($rawBarcode, $rendered);
            $this->assertStringNotContainsString($credential->barcode_value_hash, $rendered);
            $this->assertStringNotContainsString('face_embedding', $rendered);
        }
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }
}
