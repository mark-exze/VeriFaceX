<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\Schedule;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RecordArchiveLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $this->student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $this->actingAs($this->admin);
    }

    private function preview(string $type, string $action, array $ids): array
    {
        return $this->postJson(route('safeguards.preview'), ['method' => $action === 'destroy' ? 'DELETE' : 'POST', 'url' => route('admin.data.'.$action, $type), 'data' => ['record_ids' => $ids]])->assertOk()->json();
    }

    public function test_archive_and_restore_presentation_fixtures(): void
    {
        $course = Course::create(['course_code' => 'ARCHIVEUI', 'course_title' => 'Synthetic archive course']);
        $ids = [$course->getKey()];
        $preview = $this->preview('courses', 'archive', $ids);
        $current = $this->get(route('admin.data.index', ['type' => 'courses', 'search' => 'ARCHIVEUI']))->assertOk()->assertSee('Delete selected');
        if ($directory = getenv('PERMANENT_UI_SNAPSHOTS')) {
            file_put_contents($directory.'/archive.html', $current->getContent());
            file_put_contents($directory.'/archive.json', json_encode(['url' => route('admin.data.archive', 'courses'), 'method' => 'POST', 'preview' => $preview]));
        }
        $this->archiveForDeletion('courses', $ids);
        $preview = $this->preview('courses', 'restore', $ids);
        $archived = $this->get(route('admin.data.index', ['type' => 'courses', 'search' => 'ARCHIVEUI', 'availability' => 'archived']))->assertOk()->assertSee('Restore archive group');
        if ($directory) {
            file_put_contents($directory.'/restore.html', $archived->getContent());
            file_put_contents($directory.'/restore.json', json_encode(['url' => route('admin.data.restore', 'courses'), 'form_url' => route('admin.data.destroy', 'courses'), 'button' => 'button[formaction]', 'method' => 'POST', 'preview' => $preview]));
        }
    }

    public function test_current_records_have_individual_delete_and_name_search(): void
    {
        $this->get(route('admin.data.index', ['type' => 'users', 'search' => $this->student->last_name]))
            ->assertOk()->assertSee($this->student->university_id)->assertSee('recordAction'.$this->student->getKey())->assertSee('Select all records on this page')->assertSee('Delete selected');

    }

    public function test_delete_controls_remain_visible_when_archive_setup_is_pending(): void
    {
        Schema::drop('record_archives');
        $this->get(route('admin.students'))->assertOk()->assertSee(route('admin.data.archive', 'users'));
        $this->postJson(route('safeguards.preview'), ['method' => 'POST', 'url' => route('admin.data.archive', 'users'), 'data' => ['record_ids' => [$this->student->getKey()]]])->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->assertNotNull($this->student->fresh());
    }

    public function test_admin_can_recreate_archived_offering_and_restore_rejects_replacement(): void
    {
        $this->recreateArchivedOffering('admin.teaching.courses.store', $this->admin);
    }

    public function test_instructor_can_recreate_archived_offering_with_same_meeting(): void
    {
        $offering = CourseOffering::firstOrFail();
        $this->recreateArchivedOffering('instructor.courses.store', $offering->instructor);
    }

    private function recreateArchivedOffering(string $route, User $actor): void
    {
        $offering = CourseOffering::with('schedules')->firstOrFail();
        $meeting = $offering->schedules->firstOrFail();
        $payload = $offering->only(['course_id', 'instructor_id', 'section_id', 'semester', 'academic_year']);
        if (! $actor->isAdministrator()) {
            unset($payload['instructor_id']);
        }
        $payload['status'] = 'active';
        $payload['schedules'] = [$meeting->only(['room_id', 'day_of_week', 'schedule_type', 'start_time', 'end_time'])];
        $payload['schedules'][0]['start_time'] = substr($meeting->start_time, 0, 5);
        $payload['schedules'][0]['end_time'] = substr($meeting->end_time, 0, 5);
        $this->actingAs($actor)->postJson(route($route), $payload)->assertUnprocessable()->assertJsonValidationErrors('course_id');
        $this->actingAs($this->admin);
        $this->archiveForDeletion('course_offerings', [$offering->getKey()]);
        // Explicit archive markers must win even if legacy availability data is inconsistent.
        DB::table('schedules')->where('schedule_id', $meeting->getKey())->update(['status' => 'Active']);
        $this->actingAs($actor)->postJson(route($route), $payload)->assertRedirect();
        $replacement = CourseOffering::latest('offering_id')->firstOrFail();
        $this->assertNotSame($offering->getKey(), $replacement->getKey());
        $this->assertSame(substr($meeting->start_time, 0, 5), substr($replacement->schedules()->firstOrFail()->start_time, 0, 5));
        $this->postJson(route($route), $payload)->assertUnprocessable()->assertJsonValidationErrors('course_id');
        $this->actingAs($this->admin)->postJson(route('safeguards.preview'), ['method' => 'POST', 'url' => route('admin.data.restore', 'course_offerings'), 'data' => ['record_ids' => [$offering->getKey()]]])->assertUnprocessable()->assertJsonValidationErrors('action');
    }

    public function test_model_creation_ignores_archived_offering_but_blocks_current_duplicate(): void
    {
        $offering = CourseOffering::firstOrFail();
        $attributes = $offering->only(['course_id', 'instructor_id', 'section_id', 'semester', 'academic_year']);
        $this->archiveForDeletion('course_offerings', [$offering->getKey()]);
        $replacement = CourseOffering::createUnique($attributes);
        $this->assertNotSame($offering->getKey(), $replacement->getKey());
        $this->expectException(\LogicException::class);
        CourseOffering::createUnique($attributes);
    }

    public function test_archived_exact_schedule_releases_its_database_unique_key(): void
    {
        $schedule = Schedule::firstOrFail();
        $attributes = $schedule->only(['offering_id', 'room_id', 'day_of_week', 'schedule_type', 'start_time', 'end_time', 'status']);
        $this->archiveForDeletion('schedules', [$schedule->getKey()]);
        $replacement = Schedule::create($attributes);
        $this->assertNotSame($schedule->getKey(), $replacement->getKey());
        $this->actingAs($this->admin)->postJson(route('safeguards.preview'), ['method' => 'POST', 'url' => route('admin.data.restore', 'schedules'), 'data' => ['record_ids' => [$schedule->getKey()]]])->assertUnprocessable();
        $this->expectException(UniqueConstraintViolationException::class);
        Schedule::create($attributes);
    }

    public function test_uniqueness_migration_backfills_existing_archives_without_deleting_rows(): void
    {
        $offering = CourseOffering::firstOrFail();
        $this->archiveForDeletion('course_offerings', [$offering->getKey()]);
        $migration = require database_path('migrations/2026_11_07_160000_scope_academic_uniqueness_to_current_records.php');
        $migration->down();
        $before = CourseOffering::count();
        $migration->up();
        $this->assertSame($before, CourseOffering::count());
        $this->assertDatabaseHas('course_offerings', ['offering_id' => $offering->getKey(), 'archive_unique' => null]);
        $entry = DB::table('record_archives')->where('entity_type', 'course_offerings')->where('record_id', $offering->getKey())->first();
        $this->assertSame(1, json_decode($entry->previous_state, true)['archive_unique']);
        CourseOffering::createUnique($offering->only(['course_id', 'instructor_id', 'section_id', 'semester', 'academic_year']));
        $this->expectException(\RuntimeException::class);
        $migration->down();
    }

    public function test_deactivation_and_activation_do_not_create_archive_markers(): void
    {
        $url = route('admin.students.destroy', $this->student);
        $plan = $this->postJson(route('safeguards.preview'), ['method' => 'DELETE', 'url' => $url, 'data' => []])->assertOk()->json();
        $this->assertFalse($plan['plan']['password_required']);
        $this->deleteJson($url, ['deletion_token' => $plan['token']])->assertOk();
        $this->assertSame('Inactive', $this->student->fresh()->status);
        $this->assertDatabaseCount('record_archives', 0);
        $this->get(route('admin.students'))->assertOk()->assertSee($this->student->university_id);
        $this->get(route('admin.data.index', ['type' => 'users', 'availability' => 'archived']))->assertOk()->assertDontSee($this->student->university_id);
        $this->confirmedMutation('PUT', route('admin.students.reactivate', $this->student))->assertRedirect();
        $this->assertSame('Active', $this->student->fresh()->status);
        $this->assertDatabaseCount('record_archives', 0);
    }

    public function test_delete_requires_button_confirmation_and_moves_to_archive_without_password(): void
    {
        $ids = [$this->student->getKey()];
        $preview = $this->preview('users', 'archive', $ids);
        $this->assertFalse($preview['plan']['password_required']);
        $this->assertNull($preview['plan']['confirmation_phrase']);
        $url = route('admin.data.archive', 'users');
        $this->postJson($url, ['record_ids' => $ids])->assertUnprocessable();
        $before = Enrollment::count();
        $this->postJson($url, ['record_ids' => $ids, 'deletion_token' => $preview['token']])->assertOk();
        $this->assertNotNull($this->student->fresh());
        $this->assertSame($before, Enrollment::count());
        $this->get(route('admin.students'))->assertOk()->assertDontSee($this->student->university_id);
        $this->get(route('admin.data.index', ['type' => 'users', 'availability' => 'archived']))->assertOk()->assertSee($this->student->university_id)->assertSee('Permanently delete selected');
        $this->assertDatabaseHas('system_logs', ['action' => 'admin.data.archive']);
        $this->putJson(route('admin.students.reactivate', $this->student))->assertUnprocessable();
        $this->actingAs($this->student->fresh())->getJson(route('student.notifications.feed'))->assertUnauthorized();
    }

    public function test_permanent_deletion_is_rejected_until_archived_and_requires_password_only(): void
    {
        $course = Course::create(['course_code' => 'ARCHIVE101', 'course_title' => 'Lifecycle']);
        $url = route('admin.data.destroy', 'courses');
        $this->deleteJson($url, ['record_ids' => [$course->getKey()], 'current_password' => 'anything'])->assertUnprocessable();
        $this->archiveForDeletion('courses', [$course->getKey()]);
        $preview = $this->preview('courses', 'destroy', [$course->getKey()]);
        $this->assertTrue($preview['plan']['password_required']);
        $this->assertNull($preview['plan']['confirmation_phrase']);
        $data = ['record_ids' => [$course->getKey()], 'deletion_token' => $preview['token']];
        $this->deleteJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->deleteJson($url, $data + ['current_password' => 'Synthetic-Confirmation-Only-123!'])->assertOk();
        $this->assertNull($course->fresh());
        $this->assertDatabaseMissing('record_archives', ['entity_type' => 'courses', 'record_id' => $course->getKey()]);
        $this->assertDatabaseHas('system_logs', ['action' => 'admin.data.destroy']);
    }

    public function test_restore_preserves_original_inactive_status_and_restores_archive_group(): void
    {
        $this->student->update(['status' => 'Inactive']);
        $enrollment = Enrollment::where('student_id', $this->student->getKey())->firstOrFail();
        $this->archiveForDeletion('users', [$this->student->getKey()]);
        $this->assertSame('dropped', $enrollment->fresh()->status->value);
        $this->confirmedMutation('POST', route('admin.data.restore', 'users'), ['record_ids' => [$this->student->getKey()]], true)->assertOk();
        $this->assertSame('Inactive', $this->student->fresh()->status);
        $this->assertSame('active', $enrollment->fresh()->status->value);
        $this->assertDatabaseMissing('record_archives', ['entity_type' => 'users', 'record_id' => $this->student->getKey()]);
        $this->assertDatabaseHas('system_logs', ['action' => 'admin.data.restore']);
    }

    public function test_availability_edit_and_new_relationships_cannot_bypass_archive(): void
    {
        $offering = CourseOffering::firstOrFail();
        $course = $offering->course;
        $this->archiveForDeletion('courses', [$course->getKey()]);
        $this->putJson(route('admin.courses.reactivate', $course))->assertUnprocessable();
        $this->postJson(route('admin.enrollments.store'), ['offering_id' => $offering->getKey(), 'student_id' => $this->student->getKey()])->assertUnprocessable();
        try {
            $course->update(['course_title' => 'Bypass']);
            $this->fail('Expected archive protection');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('archive', $exception->errors());
        }
        $this->assertNotSame('Bypass', $course->fresh()->course_title);
        $this->get(route('admin.courses'))->assertOk()->assertDontSee($course->course_code);
        $this->get(route('admin.course-offerings'))->assertOk()->assertDontSee('View Details');
    }

    public function test_changed_impact_requires_new_archive_confirmation_and_audit_failure_rolls_back(): void
    {
        $course = Course::create(['course_code' => 'ARCHIVECHANGE', 'course_title' => 'Change']);
        $preview = $this->preview('courses', 'archive', [$course->getKey()]);
        $offering = CourseOffering::firstOrFail()->replicate();
        $offering->course_id = $course->getKey();
        $offering->save();
        $data = ['record_ids' => [$course->getKey()], 'deletion_token' => $preview['token'], 'deletion_confirmation' => 'DELETE'];
        $this->postJson(route('admin.data.archive', 'courses'), $data)->assertUnprocessable();
        $preview = $this->preview('courses', 'archive', [$course->getKey()]);
        $data['deletion_token'] = $preview['token'];
        SystemLog::creating(function ($log) {
            if ($log->action === 'admin.data.archive') {
                throw new \RuntimeException('Synthetic archive audit failure');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->postJson(route('admin.data.archive', 'courses'), $data);
            $this->fail('Expected failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic archive audit failure', $exception->getMessage());
        } finally {
            SystemLog::flushEventListeners();
        }
        $this->assertDatabaseMissing('record_archives', ['entity_type' => 'courses', 'record_id' => $course->getKey()]);
        $this->assertSame('active', $offering->fresh()->status->value);
    }

    public function test_restore_blocks_conflicting_active_schedule_and_cross_archive_parent(): void
    {
        $schedule = Schedule::firstOrFail();
        $this->archiveForDeletion('schedules', [$schedule->getKey()]);
        $replacement = $schedule->replicate();
        $replacement->status = 'Active';
        $replacement->start_time = '08:15:00';
        $replacement->end_time = '09:15:00';
        $replacement->save();
        $this->postJson(route('safeguards.preview'), ['method' => 'POST', 'url' => route('admin.data.restore', 'schedules'), 'data' => ['record_ids' => [$schedule->getKey()]]])->assertUnprocessable();
        $this->assertDatabaseHas('record_archives', ['entity_type' => 'schedules', 'record_id' => $schedule->getKey()]);
    }

    public function test_archive_and_restore_are_admin_only_and_protect_current_administrator(): void
    {
        $this->postJson(route('admin.data.archive', 'users'), ['record_ids' => [$this->admin->getKey()]])->assertForbidden();
        $instructor = User::whereHas('role', fn ($q) => $q->where('role_name', 'Instructor'))->firstOrFail();
        $this->actingAs($instructor)->postJson(route('admin.data.archive', 'users'), ['record_ids' => [$this->student->getKey()]])->assertForbidden();
        $this->assertDatabaseCount('record_archives', 0);
    }
}
