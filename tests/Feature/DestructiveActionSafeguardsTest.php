<?php

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\OccupancyLog;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\SystemLog;
use App\Models\User;
use App\Models\VerificationEvidence;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DestructiveActionSafeguardsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Synthetic-Guard-123!';

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $this->student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $this->admin->update(['password' => self::PASSWORD]);
        RateLimiter::clear('destructive-password:'.$this->admin->getKey());
        $this->actingAs($this->admin);
    }

    private function permanentStudent(): array
    {
        $this->archiveForDeletion('users', [$this->student->getKey()]);
        $this->admin->update(['password' => self::PASSWORD]);

        return [route('admin.data.destroy', 'users'), ['record_ids' => [$this->student->getKey()]]];
    }

    private function preview(string $method, string $url, array $data = []): array
    {
        return $this->postJson(route('safeguards.preview'), [
            'method' => $method, 'url' => $url,
            'data' => array_intersect_key($data, array_flip(['status', 'student_ids', 'instructor_ids', 'remove_ids', 'offering_id', 'record_ids'])),
        ])->assertOk()->json();
    }

    private function confirmation(string $method, string $url, array $data = []): array
    {
        $preview = $this->preview($method, $url, $data);
        $this->assertTrue($preview['required']);

        return $data + ['deletion_token' => $preview['token'], 'current_password' => self::PASSWORD, 'deletion_confirmation' => $preview['plan']['confirmation_phrase']];
    }

    public function test_ordinary_unused_room_action_requires_confirmation_and_preserves_the_row(): void
    {
        $room = Room::create(['room_name' => 'Guard test room', 'building_name' => 'Testing', 'status' => 'Active']);
        $url = route('admin.rooms.destroy', $room);
        $this->deleteJson($url)->assertUnprocessable();
        $preview = $this->preview('DELETE', $url);
        $this->assertFalse($preview['plan']['password_required']);
        $this->deleteJson($url, ['deletion_token' => $preview['token']])->assertOk();
        $this->assertSame('Inactive', $room->fresh()->status);
        $audit = SystemLog::where('action', 'admin.rooms.destroy')->latest('log_id')->firstOrFail();
        $this->assertSame(1, json_decode($audit->description, true)['affected_records']);
    }

    public function test_account_action_rejects_missing_wrong_and_another_administrators_password(): void
    {
        [$url, $selection] = $this->permanentStudent();
        $data = $this->confirmation('DELETE', $url, $selection);
        $this->deleteJson($url, array_diff_key($data, ['current_password' => true]))->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $other = $this->admin->replicate();
        $other->email = 'other-admin@example.test';
        $other->university_id = 'TEST-OTHER-ADMIN';
        $other->password = 'Other-Synthetic-456!';
        $other->save();
        $this->deleteJson($url, [...$data, 'current_password' => 'Other-Synthetic-456!', 'administrator_id' => $other->getKey()])->assertUnprocessable();
        $this->assertSame('Inactive', $this->student->fresh()->status);
        $this->assertDatabaseMissing('system_logs', ['action' => 'admin.data.destroy']);
    }

    public function test_account_deactivation_and_reactivation_preserve_history_and_revoke_existing_access(): void
    {
        $url = route('admin.students.destroy', $this->student);
        $records = AttendanceRecord::count();
        $enrollments = Enrollment::count();
        $this->deleteJson($url, $this->confirmation('DELETE', $url))->assertOk();
        $this->assertSame('Inactive', $this->student->fresh()->status);
        $this->assertSame($records, AttendanceRecord::count());
        $this->assertSame($enrollments, Enrollment::count());
        $this->actingAs($this->student->fresh())->getJson(route('student.notifications.feed'))->assertUnauthorized();
        $this->actingAs($this->admin);
        $restore = route('admin.students.reactivate', $this->student);
        $this->putJson($restore, $this->confirmation('PUT', $restore))->assertOk();
        $this->assertSame('Active', $this->student->fresh()->status);
        foreach (['admin.students.destroy', 'admin.students.reactivate'] as $action) {
            $description = SystemLog::where('action', $action)->value('description');
            $this->assertStringNotContainsString(self::PASSWORD, $description);
            $this->assertStringNotContainsString($this->student->email, $description);
        }
    }

    public function test_direct_edit_route_and_unauthorized_actor_cannot_bypass_guard(): void
    {
        $this->putJson(route('admin.students.update', $this->student), ['status' => 'Inactive'])->assertUnprocessable()->assertJsonValidationErrors('deletion_token');
        $token = $this->confirmation('DELETE', route('admin.students.destroy', $this->student));
        $instructor = User::whereHas('role', fn ($q) => $q->where('role_name', 'Instructor'))->firstOrFail();
        $this->actingAs($instructor)->deleteJson(route('admin.students.destroy', $this->student), $token)->assertForbidden();
        $this->assertSame('Active', $this->student->fresh()->status);
    }

    public function test_current_user_and_last_active_administrator_are_protected(): void
    {
        $this->deleteJson(route('admin.students.destroy', $this->admin))->assertForbidden();
        $other = $this->admin->replicate();
        $other->email = 'inactive-admin@example.test';
        $other->university_id = 'INACTIVE-ADMIN';
        $other->status = 'Inactive';
        $other->save();
        $this->admin->update(['status' => 'Inactive']);
        $other->update(['status' => 'Active']);
        $this->actingAs($other)->deleteJson(route('admin.faculty.destroy', $other))->assertForbidden();
        $this->assertSame('Active', $other->fresh()->status);
    }

    public function test_password_attempts_are_rate_limited_and_passwords_are_not_flashed(): void
    {
        [$url, $selection] = $this->permanentStudent();
        $data = $this->confirmation('DELETE', $url, $selection);
        for ($i = 0; $i < 5; $i++) {
            $this->deleteJson($url, [...$data, 'current_password' => 'wrong'])->assertUnprocessable();
        }
        $this->deleteJson($url, $data)->assertStatus(429);
        $this->assertSame('Inactive', $this->student->fresh()->status);
        $this->assertNull(session()->getOldInput('current_password'));
    }

    public function test_bulk_delete_to_archive_is_atomic_and_requires_button_confirmation(): void
    {
        $url = route('admin.data.archive', 'users');
        $data = $this->confirmation('POST', $url, ['record_ids' => [$this->student->getKey()]]);
        $this->postJson($url, [...$data, 'deletion_token' => ''])->assertUnprocessable()->assertJsonValidationErrors('deletion_token');
        $this->postJson($url, [...$data, 'record_ids' => [$this->student->getKey(), $this->admin->getKey()]])->assertForbidden();
        $this->assertSame('Active', $this->student->fresh()->status);
        $this->postJson($url, array_diff_key($data, ['current_password' => true]))->assertOk();
        $this->assertDatabaseHas('record_archives', ['entity_type' => 'users', 'record_id' => $this->student->getKey()]);
    }

    public function test_changed_impact_and_expired_confirmation_require_a_fresh_preview(): void
    {
        $url = route('admin.students.destroy', $this->student);
        $data = $this->confirmation('DELETE', $url);
        $offering = CourseOffering::firstOrFail()->replicate();
        $offering->semester = 'Guard term';
        $offering->save();
        Enrollment::create(['offering_id' => $offering->getKey(), 'student_id' => $this->student->getKey(), 'status' => 'active']);
        $this->deleteJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('deletion_token');
        $data = $this->confirmation('DELETE', $url);
        $this->travel(6)->minutes();
        $this->deleteJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('deletion_token');
        $this->assertSame('Active', $this->student->fresh()->status);
    }

    public function test_schedule_delete_moves_unused_and_used_records_to_archive(): void
    {
        $schedule = Schedule::firstOrFail();
        $url = route('admin.schedules.destroy', $schedule);
        $data = $this->confirmation('DELETE', $url);
        $this->assertNull($data['deletion_confirmation']);
        $this->deleteJson($url, [])->assertUnprocessable();
        $this->deleteJson($url, $data)->assertOk();
        $this->assertNotNull($schedule->fresh());
        $this->assertDatabaseHas('record_archives', ['entity_type' => 'schedules', 'record_id' => $schedule->getKey()]);
    }

    public function test_archiving_offering_preserves_sessions_and_attendance_and_can_be_reactivated(): void
    {
        $offering = CourseOffering::firstOrFail();
        $session = AttendanceSession::create(['course_offering_id' => $offering->getKey(), 'room_id' => Room::firstOrFail()->getKey(), 'opened_by' => $this->admin->getKey(), 'session_date' => today(), 'opens_at' => now(), 'status' => 'closed']);
        $record = AttendanceRecord::create(['session_id' => $session->getKey(), 'user_id' => $this->student->getKey(), 'status_id' => AttendanceStatus::firstOrFail()->getKey()]);
        $url = route('admin.course-offerings.destroy', $offering);
        $this->deleteJson($url, $this->confirmation('DELETE', $url))->assertOk();
        $this->assertSame('inactive', $offering->fresh()->status->value);
        $this->assertNotNull($session->fresh());
        $this->assertNotNull($record->fresh());
        $restore = route('admin.data.restore', 'course_offerings');
        $this->postJson($restore, $this->confirmation('POST', $restore, ['record_ids' => [$offering->getKey()]]))->assertOk();
        $this->assertSame('active', $offering->fresh()->status->value);
    }

    public function test_withdrawal_and_reenrollment_preserve_membership_identity(): void
    {
        $enrollment = Enrollment::where('student_id', $this->student->getKey())->firstOrFail();
        $url = route('admin.teaching.enrollment.remove', $enrollment->getKey());
        $this->deleteJson($url, $this->confirmation('DELETE', $url))->assertOk();
        $this->assertSame(EnrollmentStatus::Dropped, $enrollment->fresh()->status);
        $this->postJson(route('admin.teaching.enrollment.enroll'), ['offering_id' => $enrollment->offering_id, 'student_ids' => [$this->student->getKey()]])->assertRedirect();
        $this->assertSame(EnrollmentStatus::Active, $enrollment->fresh()->status);
        $this->assertDatabaseHas('system_logs', ['action' => 'admin.teaching.enrollment.restore']);
    }

    public function test_single_withdrawal_with_attendance_requires_only_confirmation_on_every_route(): void
    {
        $enrollment = Enrollment::where('student_id', $this->student->getKey())->firstOrFail();
        $session = AttendanceSession::create(['course_offering_id' => $enrollment->offering_id, 'room_id' => Room::firstOrFail()->getKey(), 'opened_by' => $this->admin->getKey(), 'session_date' => today(), 'opens_at' => now(), 'status' => 'closed']);
        $record = AttendanceRecord::create(['session_id' => $session->getKey(), 'user_id' => $this->student->getKey(), 'status_id' => AttendanceStatus::firstOrFail()->getKey()]);

        foreach (['admin.enrollments.destroy', 'admin.teaching.enrollment.remove', 'instructor.enrollment.remove'] as $name) {
            $enrollment->refresh()->update(['status' => 'active']);
            $this->actingAs($name === 'instructor.enrollment.remove' ? $enrollment->offering->instructor : $this->admin);
            $url = route($name, $enrollment->getKey());
            $preview = $this->preview('DELETE', $url);
            $this->assertFalse($preview['plan']['password_required']);
            $this->assertNull($preview['plan']['confirmation_phrase']);
            $this->deleteJson($url)->assertUnprocessable()->assertJsonValidationErrors('deletion_token');
            $this->deleteJson($url, ['deletion_token' => $preview['token']])->assertOk();
            $this->assertSame(EnrollmentStatus::Dropped, $enrollment->fresh()->status);
            $this->assertNotNull($record->fresh());
        }
    }

    public function test_audit_failure_rolls_back_the_mutation(): void
    {
        $url = route('admin.students.destroy', $this->student);
        $data = $this->confirmation('DELETE', $url);
        SystemLog::creating(function ($log) {
            if ($log->action === 'admin.students.destroy') {
                throw new \RuntimeException('Synthetic audit failure');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->deleteJson($url, $data);
            $this->fail('Expected audit failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic audit failure', $exception->getMessage());
        } finally {
            SystemLog::flushEventListeners();
        }
        $this->assertSame('Active', $this->student->fresh()->status);
        $this->assertDatabaseMissing('system_logs', ['action' => 'admin.students.destroy']);
    }

    public function test_browser_validation_never_flashes_passwords_or_confirmation_tokens(): void
    {
        [$url, $selection] = $this->permanentStudent();
        $data = $this->confirmation('DELETE', $url, $selection);
        $this->delete($url, [...$data, 'current_password' => 'Incorrect-Synthetic-Password'])
            ->assertRedirect()->assertSessionHasErrors('current_password');
        $this->assertNull(session()->getOldInput('current_password'));
        $this->assertNull(session()->getOldInput('deletion_token'));
    }

    public function test_database_cache_retains_failed_password_attempts_after_rollback(): void
    {
        $limiter = new \Illuminate\Cache\RateLimiter(Cache::store('database'));
        $this->app->instance(\Illuminate\Cache\RateLimiter::class, $limiter);
        RateLimiter::clearResolvedInstance(\Illuminate\Cache\RateLimiter::class);
        [$url, $selection] = $this->permanentStudent();
        $data = $this->confirmation('DELETE', $url, $selection);
        $this->deleteJson($url, [...$data, 'current_password' => 'wrong'])->assertUnprocessable();
        $this->assertSame(1, $limiter->attempts('destructive-password:'.$this->admin->getKey()));
        $this->assertSame('Inactive', $this->student->fresh()->status);
    }

    public function test_instructor_bulk_withdrawal_requires_only_button_confirmation(): void
    {
        $enrollment = Enrollment::where('student_id', $this->student->getKey())->firstOrFail();
        $owner = $enrollment->offering->instructor;
        $owner->update(['password' => self::PASSWORD]);
        $this->actingAs($owner);
        $url = route('instructor.enrollment.enroll');
        $ids = Enrollment::where('offering_id', $enrollment->offering_id)->pluck('enrollment_id')->all();
        $data = ['offering_id' => $enrollment->offering_id, 'remove_ids' => $ids];
        $preview = $this->preview('POST', $url, $data);
        $this->assertFalse($preview['plan']['password_required']);
        $this->assertNull($preview['plan']['confirmation_phrase']);
        $this->postJson($url, $data)->assertUnprocessable()->assertJsonValidationErrors('deletion_token');
        $this->postJson($url, $data + ['deletion_token' => $preview['token']])->assertOk();
        $this->assertSame(0, Enrollment::whereKey($ids)->where('status', 'active')->count());
        $this->assertSame(count($ids), Enrollment::whereKey($ids)->count());
    }

    public function test_schedule_availability_cannot_be_changed_through_an_offering_edit_payload(): void
    {
        $offering = CourseOffering::firstOrFail();
        $schedule = $offering->schedules()->firstOrFail();
        $this->putJson(route('admin.teaching.courses.update', $offering), [
            'status' => $offering->status->value,
            'schedules' => [['schedule_id' => $schedule->getKey(), 'status' => 'Inactive']],
        ])->assertUnprocessable()->assertJsonValidationErrors('schedules');
        $this->assertSame('Active', $schedule->fresh()->status);
    }

    public function test_dialog_fixtures_use_actual_server_policy_for_all_existing_entry_points(): void
    {
        $room = Room::create(['room_name' => 'GUARD UI', 'building_name' => 'Testing', 'status' => 'Active']);
        $offering = Enrollment::where('student_id', $this->student->getKey())->firstOrFail()->offering;
        $ids = User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->where('status', 'Active')->pluck('user_id')->all();
        $removals = $offering->enrollments()->where('status', 'active')->pluck('enrollment_id')->all();
        $cases = [
            'room' => ['DELETE', route('admin.rooms.destroy', $room), [], route('admin.rooms'), null],
            'account' => ['DELETE', route('admin.students.destroy', $this->student), [], route('admin.students'), null],
            'bulk' => ['PUT', route('admin.students.bulk-deactivate'), ['student_ids' => $ids], route('admin.students'), '#bulkDeactivateButton'],
            'enrollment' => ['POST', route('admin.teaching.enrollment.enroll'), ['offering_id' => $offering->getKey(), 'remove_ids' => $removals], route('admin.teaching.enrollment', ['offering_id' => $offering->getKey()]), '#removeSelected'],
        ];
        foreach ($cases as $name => [$method, $url, $data, $view, $trigger]) {
            $preview = $this->preview($method, $url, $data);
            $response = $this->get($view)->assertOk()->assertSee('destructiveActionDialog')->assertSee('destructive-actions');
            if ($directory = getenv('SAFETY_UI_SNAPSHOTS')) {
                file_put_contents($directory.'/'.$name.'.html', $response->getContent());
                file_put_contents($directory.'/'.$name.'.json', json_encode(['url' => $url, 'method' => $method, 'trigger' => $trigger, 'preview' => $preview]));
            }
        }
    }

    public function test_archived_offerings_cannot_start_or_create_operational_sessions(): void
    {
        $offering = CourseOffering::firstOrFail();
        $session = AttendanceSession::create(['course_offering_id' => $offering->getKey(), 'room_id' => Room::firstOrFail()->getKey(), 'opened_by' => $this->admin->getKey(), 'session_date' => today(), 'opens_at' => now(), 'status' => 'scheduled']);
        $url = route('admin.course-offerings.destroy', $offering);
        $this->deleteJson($url, $this->confirmation('DELETE', $url))->assertOk();
        $this->postJson(route('admin.teaching.attendance-sessions.open', $session))->assertUnprocessable();
        $this->postJson(route('admin.teaching.attendance-sessions.store'), [
            'course_offering_id' => $offering->getKey(), 'room_id' => $session->room_id,
            'session_date' => today()->toDateString(), 'opens_at' => now()->addHour()->toDateTimeString(), 'status' => 'scheduled',
        ])->assertUnprocessable();
        $this->assertSame('cancelled', $session->fresh()->status);
        $this->postJson(route('admin.teaching.enrollment.enroll'), ['offering_id' => $offering->getKey(), 'student_ids' => [$this->student->getKey()]])->assertUnprocessable()->assertJsonValidationErrors('offering_id');
        $this->postJson(route('admin.enrollments.store'), ['offering_id' => $offering->getKey(), 'student_id' => $this->student->getKey()])->assertUnprocessable()->assertJsonValidationErrors('offering_id');
        $this->actingAs($offering->instructor)->get(route('instructor.schedule'))->assertOk();
        $this->assertTrue($this->get(route('instructor.schedule'))->viewData('schedules')->every(fn ($schedule) => $schedule->offering_id !== $offering->getKey()));
    }

    public function test_room_history_is_counted_through_sessions_and_camera_relationships(): void
    {
        $room = Room::create(['room_name' => 'Historical guard room', 'building_name' => 'Testing', 'status' => 'Active']);
        $session = AttendanceSession::create(['course_offering_id' => CourseOffering::firstOrFail()->getKey(), 'room_id' => $room->getKey(), 'opened_by' => $this->admin->getKey(), 'session_date' => today(), 'opens_at' => now(), 'status' => 'closed']);
        OccupancyLog::create(['session_id' => $session->getKey(), 'direction' => 'in', 'enter_count' => 1, 'exit_count' => 0, 'resulting_occupancy' => 1, 'observed_at' => now()]);
        $plan = $this->preview('DELETE', route('admin.rooms.destroy', $room))['plan'];
        $this->assertSame(1, $plan['related']['attendance_sessions']);
        $this->assertSame(1, $plan['related']['occupancy_logs']);
        $this->assertFalse($plan['password_required']);
    }

    public function test_cancel_session_requires_confirmation_and_preserves_linked_records(): void
    {
        $offering = CourseOffering::firstOrFail();
        $session = AttendanceSession::create(['course_offering_id' => $offering->getKey(), 'room_id' => Room::firstOrFail()->getKey(), 'opened_by' => $this->admin->getKey(), 'session_date' => today(), 'opens_at' => now(), 'status' => 'scheduled']);
        $record = AttendanceRecord::create(['session_id' => $session->getKey(), 'user_id' => $this->student->getKey(), 'status_id' => AttendanceStatus::firstOrFail()->getKey()]);
        $url = route('admin.teaching.attendance-sessions.cancel', $session);
        $this->postJson($url)->assertUnprocessable();
        $data = $this->confirmation('POST', $url);
        $this->postJson($url, array_diff_key($data, ['current_password' => true]))->assertUnprocessable();
        $this->postJson($url, $data)->assertOk();
        $this->assertSame('cancelled', $session->fresh()->status);
        $this->assertNotNull($record->fresh());
    }

    public function test_expired_evidence_retention_is_audited_and_audit_failure_rolls_back(): void
    {
        Storage::fake('local');
        $log = VerificationLog::create([
            'user_id' => $this->student->getKey(),
            'verification_type_id' => VerificationType::firstOrFail()->getKey(),
            'result' => 'accepted', 'verified_at' => now(),
        ]);
        $evidence = VerificationEvidence::create([
            'verification_id' => $log->getKey(), 'snapshot_path' => 'verification/synthetic.jpg',
            'captured_at' => now()->subDays(2), 'expires_at' => now()->subDay(),
        ]);
        Storage::disk('local')->put($evidence->snapshot_path, 'Synthetic fixture');
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->first(fn ($event) => $event->description === 'purge-expired-verification-evidence');
        $this->assertNotNull($event);
        SystemLog::creating(function ($audit) {
            if ($audit->action === 'retention.verification_evidence_id.purge') {
                throw new \RuntimeException('Synthetic retention audit failure');
            }
        });
        try {
            $event->run($this->app);
            $this->fail('Expected retention audit failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic retention audit failure', $exception->getMessage());
        } finally {
            SystemLog::flushEventListeners();
        }
        $this->assertNotNull($evidence->fresh());
        Storage::disk('local')->assertExists($evidence->snapshot_path);
        // A fresh event has no retained exception from the intentionally failed run.
        $fresh = clone $event;
        $fresh->withoutOverlapping = false;
        $reflection = new \ReflectionProperty($fresh, 'exception');
        $reflection->setValue($fresh, null);
        $fresh->run($this->app);
        $this->assertNull($evidence->fresh());
        $this->assertNotNull($log->fresh());
        $this->assertDatabaseHas('system_logs', ['action' => 'retention.verification_evidence_id.purge', 'user_id' => null]);
    }
}
