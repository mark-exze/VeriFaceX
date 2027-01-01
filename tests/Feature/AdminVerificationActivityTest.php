<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\CourseOffering;
use App\Models\Room;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminVerificationActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_scheduled_and_off_schedule_verification_activity_without_sensitive_values(): void
    {
        $this->seed();
        $admin = $this->user('Administrator');
        $instructor = $this->user('Instructor');
        $student = $this->user('Student');
        $room = Room::firstOrFail();
        $session = AttendanceSession::create([
            'course_offering_id' => CourseOffering::where('instructor_id', $instructor->user_id)->firstOrFail()->offering_id,
            'room_id' => $room->room_id,
            'opened_by' => $instructor->user_id,
            'session_date' => today(),
            'opens_at' => now(),
            'status' => 'open',
        ]);

        VerificationLog::create([
            'session_id' => $session->session_id,
            'user_id' => $student->user_id,
            'verification_type_id' => VerificationType::where('type_name', 'Face')->firstOrFail()->verification_type_id,
            'result' => 'rejected',
            'failure_reason' => 'face_mismatch',
            'metadata' => ['embedding_vector' => 'must-not-render'],
            'verified_at' => now()->subMinute(),
        ]);
        VerificationLog::create([
            'user_id' => $student->user_id,
            'verification_type_id' => VerificationType::where('type_name', 'Barcode')->firstOrFail()->verification_type_id,
            'result' => 'accepted',
            'metadata' => ['room_id' => $room->room_id, 'instructor_id' => $instructor->user_id, 'raw_barcode' => 'must-not-render'],
            'verified_at' => now(),
        ]);

        $this->actingAs($admin)->get(route('admin.verification-activity'))
            ->assertOk()
            ->assertSee('Verification Activity')
            ->assertSee('Scheduled class')
            ->assertSee('Off-schedule')
            ->assertSee('Face mismatch')
            ->assertSee($student->university_id)
            ->assertSee($room->room_name)
            ->assertSee($instructor->full_name)
            ->assertDontSee('must-not-render')
            ->assertDontSee('embedding_vector')
            ->assertDontSee('raw_barcode');

        $this->get(route('admin.verification-activity', ['context' => 'off_schedule', 'type' => 'Barcode', 'result' => 'accepted']))
            ->assertOk()
            ->assertSee('Off-schedule')
            ->assertSee('1 records');
    }

    public function test_activity_times_are_displayed_in_philippine_time(): void
    {
        $this->seed();
        $student = $this->user('Student');

        VerificationLog::create([
            'user_id' => $student->user_id,
            'verification_type_id' => VerificationType::where('type_name', 'Barcode')->firstOrFail()->verification_type_id,
            'result' => 'accepted',
            'verified_at' => Carbon::parse('2026-08-20 04:27:00', 'UTC'),
        ]);

        $this->actingAs($this->user('Administrator'))
            ->get(route('admin.verification-activity'))
            ->assertOk()
            ->assertSee('Aug 20, 2026')
            ->assertSee('12:27:00 PM')
            ->assertSee('PHT');
    }

    public function test_activity_uses_compact_query_preserving_pagination(): void
    {
        $this->seed();
        $student = $this->user('Student');
        $type = VerificationType::where('type_name', 'Barcode')->firstOrFail();

        foreach (range(1, 31) as $minute) {
            VerificationLog::create([
                'user_id' => $student->user_id,
                'verification_type_id' => $type->verification_type_id,
                'result' => 'accepted',
                'verified_at' => now()->subMinutes($minute),
            ]);
        }

        $response = $this->actingAs($this->user('Administrator'))
            ->get(route('admin.verification-activity', ['result' => 'accepted']))
            ->assertOk()
            ->assertSee('Showing')
            ->assertSee('<strong>1</strong> to <strong>30</strong>', false)
            ->assertSee('of <strong>31</strong> results', false)
            ->assertSee('Next')
            ->assertSee('result=accepted', false);

        preg_match('/<nav[^>]*aria-label="Pagination"[^>]*>(.*?)<\/nav>/s', $response->getContent(), $pagination);
        $this->assertNotEmpty($pagination, 'Pagination must be present.');
        $this->assertStringNotContainsString('<svg', $pagination[1]);
    }

    public function test_verification_activity_is_administrator_only_and_filters_are_validated(): void
    {
        $this->seed();
        $route = route('admin.verification-activity');

        $this->get($route)->assertRedirect(route('login'));
        $this->actingAs($this->user('Student'))->get($route)->assertForbidden();
        $this->actingAs($this->user('Instructor'))->get($route)->assertForbidden();
        $this->actingAs($this->user('Administrator'))->get($route.'?result=forged')->assertSessionHasErrors('result');
    }

    public function test_stage_classification_requires_real_factor_and_attendance_evidence(): void
    {
        $this->seed();
        $student = $this->user('Student');
        $teacher = $this->user('Instructor');
        $session = AttendanceSession::create(['course_offering_id' => CourseOffering::where('instructor_id', $teacher->user_id)->firstOrFail()->offering_id, 'room_id' => Room::firstOrFail()->room_id, 'opened_by' => $teacher->user_id, 'session_date' => today(), 'opens_at' => now(), 'status' => 'open']);
        $make = function ($type, $result, $reason = null, $metadata = []) use ($session, $student) {
            return VerificationLog::create(['session_id' => $session->session_id, 'user_id' => $student->user_id, 'verification_type_id' => VerificationType::where('type_name', $type)->firstOrFail()->verification_type_id, 'result' => $result, 'failure_reason' => $reason, 'metadata' => $metadata, 'verified_at' => now()]);
        };
        $invalid = $make('Barcode', 'rejected', 'invalid_barcode');
        $blocked = $make('Barcode', 'rejected', 'face_not_enrolled');
        $mismatch = $make('Face', 'rejected', 'face_mismatch');
        $faceOnly = $make('Face', 'accepted');
        $barcodeOnly = $make('Barcode', 'accepted');
        $record = AttendanceRecord::create(['session_id' => $session->session_id, 'user_id' => $student->user_id, 'status_id' => AttendanceStatus::where('status_name', 'Present')->firstOrFail()->status_id, 'attendance_method' => 'multi_verification', 'check_in_at' => now()]);
        $finalBarcode = $make('Barcode', 'accepted', null, ['attendance_id' => $record->attendance_id]);
        $finalFace = $make('Face', 'accepted', null, ['attendance_id' => $record->attendance_id]);
        $retry = $make('Face', 'rejected', 'duplicate_attendance', ['attendance_id' => $record->attendance_id]);
        $this->actingAs($this->user('Administrator'));
        $response = $this->get(route('admin.verification-activity'))->assertOk()
            ->assertSee('Face enrollment required')->assertSee('Facial matching was not performed')
            ->assertSee('Facial Recognition')->assertSee('Multi-Verification')->assertSee('Invalid barcode')
            ->assertSee('Face mismatch')->assertDontSee('embedding_vector');
        if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
            file_put_contents($directory.'/verification-stages.html', $response->getContent());
        }
        $stages = $response->viewData('stages');
        foreach ([$invalid, $blocked, $barcodeOnly, $finalBarcode] as $log) {
            $this->assertSame('Barcode', $stages[$log->verification_id]['stage']);
        }
        foreach ([$mismatch, $faceOnly, $retry] as $log) {
            $this->assertSame('Facial Recognition', $stages[$log->verification_id]['stage']);
        }
        $this->assertSame('Multi-Verification', $stages[$finalFace->verification_id]['stage']);
        $this->assertCount(8, $response->viewData('logs'));
        $this->assertSame([$retry->verification_id, $finalFace->verification_id, $finalBarcode->verification_id, $barcodeOnly->verification_id, $faceOnly->verification_id, $mismatch->verification_id, $blocked->verification_id, $invalid->verification_id], $response->viewData('logs')->pluck('verification_id')->all());
        // A Face filter must not hide corroborating barcode evidence from classification.
        $this->get(route('admin.verification-activity', ['type' => 'Face']))->assertOk()->assertSee('Multi-Verification');
        $finalBarcode->delete(); // Isolated SQLite fixture only: absent proof fails closed.
        $this->get(route('admin.verification-activity', ['type' => 'Face']))->assertOk()->assertDontSee('>Multi-Verification<', false);
    }

    private function user(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }
}
