<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\SystemLog;
use App\Models\User;
use App\Services\Security\PermanentDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PermanentDeletionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $this->actingAs($this->admin);
    }

    private function confirmation(string $type, array $ids): array
    {
        $this->archiveForDeletion($type, $ids);
        $this->admin->update(['password' => 'Synthetic-Delete-123!']);
        $preview = $this->postJson(route('safeguards.preview'), ['method' => 'DELETE', 'url' => route('admin.data.destroy', $type), 'data' => ['record_ids' => $ids]])->assertOk()->json();
        $this->assertTrue($preview['plan']['password_required']);
        $this->assertNull($preview['plan']['confirmation_phrase']);

        return ['record_ids' => $ids, 'current_password' => 'Synthetic-Delete-123!', 'deletion_confirmation' => 'DELETE', 'deletion_token' => $preview['token']];
    }

    public function test_all_supported_record_types_are_browsable_without_exposing_secrets(): void
    {
        foreach (PermanentDeletionService::TYPES as $type => $definition) {
            $response = $this->get(route('admin.data.index', ['type' => $type]))->assertOk()->assertSee('Delete selected');
            $response->assertDontSee('barcode_value_hash')->assertDontSee('embedding_vector')->assertDontSee('encrypted_descriptors');
            if ($directory = getenv('PERMANENT_UI_SNAPSHOTS')) {
                file_put_contents($directory.'/'.$type.'.html', $response->getContent());
            }
        }
    }

    public function test_course_deletion_removes_confirmed_dependencies_and_preserves_unrelated_records(): void
    {
        $offering = CourseOffering::firstOrFail();
        $course = $offering->course;
        $unrelated = Course::create(['course_code' => 'UNRELATED', 'course_title' => 'Keep']);
        $session = AttendanceSession::create(['course_offering_id' => $offering->getKey(), 'room_id' => $offering->schedules()->firstOrFail()->room_id, 'opened_by' => $this->admin->getKey(), 'session_date' => today(), 'opens_at' => now(), 'status' => 'closed']);
        $record = AttendanceRecord::create(['session_id' => $session->getKey(), 'user_id' => User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail()->getKey(), 'status_id' => AttendanceStatus::firstOrFail()->getKey()]);
        $data = $this->confirmation('courses', [$course->getKey()]);
        $this->deleteJson(route('admin.data.destroy', 'courses'), $data)->assertOk();
        $this->assertNull($course->fresh());
        $this->assertNull($offering->fresh());
        $this->assertNull($session->fresh());
        $this->assertNull($record->fresh());
        $this->assertNotNull($unrelated->fresh());
        $audit = SystemLog::where('action', 'admin.data.destroy')->firstOrFail();
        $this->assertStringNotContainsString('Synthetic-Delete-123!', $audit->description);
    }

    public function test_student_permanent_delete_preserves_audit_and_deletes_owned_records(): void
    {
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $log = SystemLog::create(['user_id' => $student->getKey(), 'action' => 'synthetic.history', 'timestamp' => now()]);
        \Illuminate\Support\Facades\DB::table('sessions')->insert(['id' => 'synthetic-web-session', 'user_id' => $student->getKey(), 'payload' => 'synthetic', 'last_activity' => time()]);
        $data = $this->confirmation('users', [$student->getKey()]);
        $this->deleteJson(route('admin.data.destroy', 'users'), $data)->assertOk();
        $this->assertNull($student->fresh());
        $this->assertDatabaseMissing('sessions', ['id' => 'synthetic-web-session']);
        $this->assertNotNull($log->fresh());
        $this->assertNull($log->fresh()->user_id);
        $this->assertDatabaseMissing('enrollments', ['student_id' => $student->getKey()]);
        $this->assertDatabaseMissing('barcode_credentials', ['user_id' => $student->getKey()]);
    }

    public function test_missing_wrong_password_typed_confirmation_and_direct_requests_are_rejected(): void
    {
        $course = Course::create(['course_code' => 'DELETE-TEST', 'course_title' => 'Test']);
        $url = route('admin.data.destroy', 'courses');
        $this->deleteJson($url, ['record_ids' => [$course->getKey()]])->assertUnprocessable();
        $data = $this->confirmation('courses', [$course->getKey()]);
        $this->deleteJson($url, [...$data, 'current_password' => 'wrong'])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->deleteJson($url, array_diff_key($data, ['current_password' => true]))->assertUnprocessable();
        $this->assertNotNull($course->fresh());
        $this->assertNotNull($course->fresh());
    }

    public function test_changed_linked_data_requires_a_new_confirmation(): void
    {
        $course = Course::create(['course_code' => 'CHANGED', 'course_title' => 'Test']);
        $data = $this->confirmation('courses', [$course->getKey()]);
        $offering = CourseOffering::firstOrFail()->replicate();
        $offering->course_id = $course->getKey();
        $offering->save();
        $this->deleteJson(route('admin.data.destroy', 'courses'), $data)->assertUnprocessable();
        $this->assertNotNull($course->fresh());
    }

    public function test_self_deletion_is_blocked_and_other_administrator_requires_current_actor_password(): void
    {
        $this->deleteJson(route('admin.data.destroy', 'users'), ['record_ids' => [$this->admin->getKey()]])->assertForbidden();
        $other = $this->admin->replicate();
        $other->email = 'other@example.test';
        $other->university_id = 'OTHER-ADMIN';
        $other->save();
        $data = $this->confirmation('users', [$other->getKey()]);
        $this->deleteJson(route('admin.data.destroy', 'users'), $data)->assertOk();
        $this->assertNull($other->fresh());
        $this->assertNotNull($this->admin->fresh());
    }

    public function test_student_and_instructor_cannot_delete_and_unknown_types_are_blocked(): void
    {
        $this->deleteJson(route('admin.data.destroy', 'system_logs'), ['record_ids' => [1]])->assertNotFound();
        foreach (['Instructor', 'Student'] as $role) {
            $user = User::whereHas('role', fn ($q) => $q->where('role_name', $role))->firstOrFail();
            $this->actingAs($user)->deleteJson(route('admin.data.destroy', 'courses'), ['record_ids' => [1], 'current_password' => 'Synthetic-Delete-123!'])->assertForbidden();
        }
    }

    public function test_archive_filter_keeps_inactive_accounts_available_for_reactivation_or_deletion(): void
    {
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $student->update(['status' => 'Inactive']);
        $this->archiveForDeletion('users', [$student->getKey()]);
        $this->get(route('admin.data.index', ['type' => 'users', 'availability' => 'archived']))->assertOk()->assertSee($student->university_id)->assertDontSee($this->admin->university_id);
    }

    public function test_open_sessions_block_cascading_deletion(): void
    {
        $offering = CourseOffering::firstOrFail();
        AttendanceSession::create(['course_offering_id' => $offering->getKey(), 'room_id' => $offering->schedules()->firstOrFail()->room_id, 'opened_by' => $this->admin->getKey(), 'session_date' => today(), 'opens_at' => now(), 'status' => 'open']);
        $this->deleteJson(route('admin.data.destroy', 'courses'), ['record_ids' => [$offering->course_id]])->assertUnprocessable()->assertJsonValidationErrors('action');
    }

    public function test_audit_failure_rolls_back_parent_and_cascade_deletions(): void
    {
        $offering = CourseOffering::firstOrFail();
        $data = $this->confirmation('courses', [$offering->course_id]);
        SystemLog::creating(function ($log) {
            if ($log->action === 'admin.data.destroy') {
                throw new \RuntimeException('Synthetic audit failure');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->deleteJson(route('admin.data.destroy', 'courses'), $data);
            $this->fail('Expected audit failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic audit failure', $exception->getMessage());
        } finally {
            SystemLog::flushEventListeners();
        }
        $this->assertNotNull($offering->fresh());
        $this->assertNotNull($offering->course->fresh());
    }
}
