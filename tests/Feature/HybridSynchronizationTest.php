<?php

namespace Tests\Feature;

use App\Enums\AttendanceMethod;
use App\Enums\VerificationResult;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\Device;
use App\Models\Enrollment;
use App\Models\FaceEmbedding;
use App\Models\OccupancyLog;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use App\Services\Biometrics\FacialEnrollmentService;
use App\Services\Hybrid\EncryptedOutbox;
use App\Services\Hybrid\EventSignature;
use App\Services\Hybrid\LabEventSource;
use App\Services\Hybrid\SessionIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class HybridSynchronizationTest extends TestCase
{
    use RefreshDatabase;

    private AttendanceSession $session;

    private User $operator;

    private User $student;

    private string $queue;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->seed();
        $this->operator = User::whereHas('role', fn ($q) => $q->where('role_name', 'Instructor'))->firstOrFail();
        $offering = CourseOffering::where('instructor_id', $this->operator->user_id)->firstOrFail();
        $this->student = User::findOrFail(Enrollment::where('offering_id', $offering->offering_id)->where('status', 'active')->firstOrFail()->student_id);
        $this->student->update(['university_id' => 'A23-01-00001', 'privacy_consent_at' => now()]);
        $room = Room::where('room_name', 'ABCB 18')->firstOrFail();
        Device::create(['device_name' => 'Synthetic station', 'room_id' => $room->room_id, 'status' => 'Active']);
        $this->session = AttendanceSession::create(['course_offering_id' => $offering->offering_id, 'room_id' => $room->room_id,
            'opened_by' => $this->operator->user_id, 'session_date' => today(), 'opens_at' => now()->subMinute(), 'status' => 'open']);
        $this->queue = storage_path('framework/testing/hybrid-'.bin2hex(random_bytes(8)).'.enc');
        config(['deployment.mode' => 'cloud', 'hybrid.enabled' => true, 'hybrid.station_id' => 'test-station',
            'hybrid.secret' => str_repeat('synthetic-secret-', 3), 'hybrid.room_id' => $room->room_id,
            'hybrid.room_ids' => [$room->room_id], 'hybrid.local_room_ids' => [$room->room_id],
            'hybrid.operator_email' => $this->operator->email, 'hybrid.queue_path' => $this->queue,
            'hybrid.cloud_url' => 'https://pilot.example']);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        foreach ([$this->queue, $this->queue.'.lock', $this->queue.'.tmp'] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    private function event(array $changes = []): array
    {
        return [...['event_id' => hash('sha256', 'test-event'), 'kind' => 'attendance', 'session_id' => $this->session->session_id,
            'observed_at' => now()->timestamp, 'university_id' => $this->student->university_id], ...$changes];
    }

    private function automaticEvent(?AttendanceSession $session = null): array
    {
        $event = $this->event();
        unset($event['session_id']);
        $session ??= $this->session;
        $event['event_id'] = hash('sha256', 'automatic-'.$session->session_id);
        $event['session_identity'] = app(SessionIdentity::class)->describe($session);

        return $event;
    }

    public function test_automatic_pairing_and_duplicates_need_no_operator_or_map(): void
    {
        config(['hybrid.operator_email' => null, 'hybrid.session_map' => []]);
        $event = $this->automaticEvent();
        $this->send($event)->assertOk();
        $this->session->update(['status' => 'closed']);
        $this->send($event)->assertOk()->assertJsonPath('status', 'already_accepted');
        $this->assertDatabaseCount('hybrid_event_receipts', 1);
        $this->assertSame(1, AttendanceRecord::where('session_id', $this->session->session_id)->count());
    }

    public function test_pairing_rejects_wrong_identifiers_and_ambiguous_sessions(): void
    {
        foreach (['instructor_email', 'instructor_university_id', 'course_code', 'academic_year', 'room'] as $field) {
            $event = $this->automaticEvent();
            $event['session_identity'][$field] = 'incorrect';
            $this->send($event)->assertConflict()->assertJsonPath('code', 'pairing_missing');
        }
        $this->session->replicate()->save();
        $this->send($this->automaticEvent())->assertConflict()->assertJsonPath('code', 'pairing_ambiguous');
        $this->assertDatabaseCount('hybrid_event_receipts', 0);
    }

    public function test_multiple_instructors_pair_independently_and_revocation_is_enforced(): void
    {
        $other = $this->operator->replicate();
        $other->email = 'second-instructor@example.test';
        $other->university_id = 'INSTRUCTOR-SECOND';
        $other->save();
        $offering = $this->session->offering->replicate();
        $offering->instructor_id = $other->user_id;
        $offering->save();
        $second = $this->session->replicate();
        $second->course_offering_id = $offering->offering_id;
        $second->opened_by = $other->user_id;
        $second->save();
        $event = $this->automaticEvent($second->fresh());
        // A student enrolled with the first instructor cannot attend the second offering.
        $this->send($event)->assertUnprocessable();
        $enrollment = Enrollment::where('offering_id', $this->session->course_offering_id)->where('student_id', $this->student->user_id)->firstOrFail()->replicate();
        $enrollment->offering_id = $offering->offering_id;
        $enrollment->schedule_id = null;
        $enrollment->save();
        $this->send($event)->assertOk();
        $this->send($this->automaticEvent())->assertOk();
        $this->assertDatabaseHas('attendance_records', ['session_id' => $second->session_id, 'user_id' => $this->student->user_id]);
        $event['event_id'] = hash('sha256', 'revoked');
        $other->update(['status' => 'Inactive']);
        $this->send($event)->assertConflict();
        $this->assertDatabaseCount('hybrid_event_receipts', 2);
    }

    public function test_offline_pairing_failure_does_not_block_another_session_and_recovers(): void
    {
        $first = $this->automaticEvent();
        $second = $first;
        $second['event_id'] = hash('sha256', 'second');
        $second['session_identity']['course_code'] = 'SECOND';
        Http::fake(['*' => Http::sequence()->push(['code' => 'pairing_missing'], 409)->push(['status' => 'accepted'])->push(['status' => 'accepted'])]);
        $outbox = new EncryptedOutbox;
        $result = $outbox->synchronize([$first, $second]);
        $this->assertSame(1, $result['accepted']);
        $this->assertSame('pairing_missing', $result['state']);
        $this->assertSame(1, $result['pending']);
        $this->assertSame(1, $outbox->synchronize([$first, $second])['accepted']);
        Http::assertSentCount(3);
    }

    public function test_schedule_identity_pairs_different_ids_and_rejects_changed_schedule(): void
    {
        $schedule = Schedule::create(['offering_id' => $this->session->course_offering_id,
            'room_id' => $this->session->room_id, 'day_of_week' => now()->format('l'), 'schedule_type' => 'Lecture',
            'start_time' => '08:00:00', 'end_time' => '10:00:00', 'status' => 'Active']);
        $this->session->update(['schedule_id' => $schedule->schedule_id]);
        $identityService = app(SessionIdentity::class);
        $identity = $identityService->describe($this->session->fresh());
        $localCopy = $this->session->fresh();
        $localCopy->session_id = 999999;
        $this->assertSame($identity, $identityService->describe($localCopy));
        $this->assertSame($this->session->session_id, $identityService->resolve($identity)->session_id);
        $schedule->update(['end_time' => '11:00:00']);
        $this->expectException(HttpException::class);
        $identityService->resolve($identity);
    }

    public function test_network_failure_keeps_automatic_identity_encrypted_and_retries_once(): void
    {
        Http::fake(['*' => Http::sequence()->pushFailedConnection()->push(['status' => 'accepted'])]);
        $event = $this->automaticEvent();
        $outbox = new EncryptedOutbox;
        $this->assertSame('offline', $outbox->synchronize([$event])['state']);
        $encrypted = file_get_contents($this->queue);
        $this->assertStringNotContainsString($this->operator->email, $encrypted);
        $state = json_decode(Crypt::decryptString($encrypted), true);
        $this->assertSame($event, $state['pending'][$event['event_id']]);
        $this->assertSame(1, $outbox->synchronize([$event])['accepted']);
        $this->assertSame(0, $outbox->synchronize([$event])['pending']);
    }

    public function test_automatic_discovery_exports_two_instructors_without_manual_mapping(): void
    {
        $other = $this->operator->replicate();
        $other->email = 'discovery@example.test';
        $other->university_id = 'DISCOVERY-SECOND';
        $other->save();
        $offering = $this->session->offering->replicate();
        $offering->instructor_id = $other->user_id;
        $offering->save();
        $second = $this->session->replicate();
        $second->course_offering_id = $offering->offering_id;
        $second->opened_by = $other->user_id;
        $second->save();
        $camera = Camera::where('room_id', $this->session->room_id)->where('camera_type', 'line_crossing')->firstOrFail();
        foreach ([$this->session, $second] as $session) {
            OccupancyLog::create(['session_id' => $session->session_id, 'camera_id' => $camera->camera_id,
                'direction' => 'IN', 'enter_count' => 1, 'exit_count' => 0, 'resulting_occupancy' => 1, 'observed_at' => now()]);
        }
        config(['hybrid.operator_email' => null, 'hybrid.session_map' => []]);
        $source = app(LabEventSource::class);
        $events = $source->events();
        $this->assertCount(2, $events);
        $this->assertSame([$this->operator->email, $other->email], array_column(array_column($events, 'session_identity'), 'instructor_email'));
        foreach ($events as $event) {
            $this->send($event)->assertOk();
            $this->send($event)->assertOk()->assertJsonPath('status', 'already_accepted');
        }
        $other->update(['status' => 'Inactive']);
        $this->assertSame([$this->operator->email], array_values(array_unique(array_column(array_column($source->events(), 'session_identity'), 'instructor_email'))));
        $this->assertSame(1, $source->ineligibleSessions);
    }

    private function send(array $event, array $headers = [])
    {
        $body = json_encode($event);
        $time = (string) now()->timestamp;

        return $this->call('POST', 'https://localhost/api/hybrid/events', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HYBRID_STATION' => config('hybrid.station_id'), 'HTTP_X_HYBRID_TIME' => $time,
            'HTTP_X_HYBRID_SIGNATURE' => EventSignature::sign($body, $time, config('hybrid.secret')), ...$headers,
        ], $body);
    }

    public function test_signed_attendance_is_atomic_and_repeated_delivery_is_idempotent(): void
    {
        $event = $this->event();
        $this->send($event)->assertOk()->assertJsonPath('status', 'accepted');
        $this->send($event)->assertOk()->assertJsonPath('status', 'already_accepted');
        $this->assertSame(1, AttendanceRecord::where('session_id', $this->session->session_id)->count());
        $this->assertDatabaseCount('hybrid_event_receipts', 1);
        $this->send([...$event, 'observed_at' => now()->subSecond()->timestamp])->assertConflict();
    }

    public function test_browser_login_does_not_substitute_for_workstation_signature(): void
    {
        foreach ([$this->student, $this->operator, User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail()] as $user) {
            $this->actingAs($user)->send($this->event(), ['HTTP_X_HYBRID_SIGNATURE' => 'forged'])->assertForbidden();
        }
        $this->assertDatabaseCount('hybrid_event_receipts', 0);
    }

    public function test_expired_unsigned_and_unexpected_biometric_fields_are_rejected(): void
    {
        $this->send($this->event(), ['HTTP_X_HYBRID_TIME' => '1'])->assertForbidden();
        $this->send($this->event(['observed_at' => now()->subHour()->timestamp]))->assertUnprocessable();
        $this->send($this->event(['verified' => true]))->assertUnprocessable();
        $this->send($this->event(['descriptor' => [0.1]]))->assertUnprocessable();
        $this->send($this->event(['university_id' => 'invalid']))->assertUnprocessable();
        $this->assertDatabaseCount('hybrid_event_receipts', 0);
    }

    public function test_closed_session_wrong_room_and_revoked_consent_are_rejected(): void
    {
        config(['hybrid.room_ids' => [999999]]);
        $this->send($this->event())->assertForbidden();
        config(['hybrid.room_ids' => [$this->session->room_id]]);
        $this->student->update(['privacy_consent_at' => null]);
        $this->send($this->event())->assertUnprocessable();
        $this->student->update(['privacy_consent_at' => now()]);
        $this->session->update(['status' => 'closed']);
        $this->send($this->event())->assertUnprocessable();
    }

    public function test_student_operator_and_inactive_operator_are_rejected(): void
    {
        config(['hybrid.operator_email' => $this->student->email]);
        $this->send($this->event())->assertForbidden();
        config(['hybrid.operator_email' => $this->operator->email]);
        $this->operator->update(['status' => 'Inactive']);
        $this->send($this->event())->assertNotFound();
    }

    public function test_missing_enrollment_and_invalid_session_are_rejected(): void
    {
        $this->send($this->event(['session_id' => 999999]))->assertNotFound();
        Enrollment::where('student_id', $this->student->user_id)->delete();
        $this->send($this->event())->assertUnprocessable();
    }

    public function test_occupancy_retries_do_not_increment_twice(): void
    {
        $event = $this->event(['kind' => 'occupancy', 'direction' => 'IN']);
        unset($event['university_id']);
        $this->send($event)->assertOk();
        $this->send($event)->assertOk();
        $this->assertSame(1, OccupancyLog::where('session_id', $this->session->session_id)->count());
        $this->assertSame(1, OccupancyLog::where('session_id', $this->session->session_id)->first()->resulting_occupancy);
        $this->actingAs($this->operator)->getJson(route('api.occupancy.sessions.show', $this->session))->assertOk()->assertJsonPath('comparison.attendance_count', 0);
    }

    public function test_database_failure_rolls_back_attendance_and_receipt(): void
    {
        DB::statement("CREATE TRIGGER fail_receipt BEFORE INSERT ON hybrid_event_receipts BEGIN SELECT RAISE(ABORT, 'synthetic failure'); END");
        $this->send($this->event())->assertServerError();
        $this->assertSame(0, AttendanceRecord::where('session_id', $this->session->session_id)->count());
        $this->assertDatabaseCount('hybrid_event_receipts', 0);
    }

    public function test_offline_queue_is_encrypted_and_retry_keeps_event_identity(): void
    {
        Http::fake(['*' => Http::sequence()->push([], 503)->push(['status' => 'accepted'])]);
        $outbox = new EncryptedOutbox;
        $event = $this->event();
        $this->assertSame('rejected_requires_review', $outbox->synchronize([$event])['state']);
        $this->assertStringNotContainsString($this->student->university_id, file_get_contents($this->queue));
        $state = json_decode(Crypt::decryptString(file_get_contents($this->queue)), true);
        $this->assertSame($event, $state['pending'][$event['event_id']]);
        $this->assertSame(1, $outbox->synchronize([$event])['accepted']);
        $this->assertSame(0, $outbox->synchronize([$event])['accepted']);
    }

    public function test_queue_expiry_and_capacity_fail_closed(): void
    {
        $outbox = new EncryptedOutbox;
        $result = $outbox->synchronize([$this->event(['observed_at' => now()->subHour()->timestamp])]);
        $this->assertSame('expired_requires_review', $result['state']);
        Http::assertNothingSent();
        config(['hybrid.queue_limit' => 1]);
        $this->expectException(\RuntimeException::class);
        $outbox->synchronize([$this->event(['event_id' => hash('sha256', 'second')])]);
    }

    public function test_cloud_session_pages_and_enrollment_notice_preserve_role_boundaries(): void
    {
        $this->actingAs($this->operator)->get(route('instructor.attendance-sessions.index'))->assertOk();
        $this->actingAs(\App\Models\User::whereHas('role', fn ($query) => $query->where('role_name', 'Administrator'))->firstOrFail())->get(route('admin.teaching.attendance-sessions.monitor', $this->session))->assertOk()->assertSee('hybridCloudMonitor')->assertDontSee('getUserMedia');
        $this->actingAs($this->student)->get(route('instructor.attendance-sessions.index'))->assertForbidden();
        $this->get(route('student.face-enrollment.show'))->assertOk()->assertSee('authorized laboratory workstation');
        $this->postJson(route('student.face-enrollment.store'), [])->assertForbidden();
    }

    public function test_receiver_is_disabled_in_lab_and_when_feature_is_disabled(): void
    {
        config(['hybrid.enabled' => false]);
        $this->send($this->event())->assertNotFound();
        config(['deployment.mode' => 'lab', 'hybrid.enabled' => true]);
        $this->send($this->event())->assertNotFound();
        $this->artisan('hybrid:sync')->assertSuccessful();
    }

    public function test_lab_source_only_exports_committed_multifactor_results_and_minimal_metadata(): void
    {
        config(['deployment.mode' => 'lab', 'hybrid.local_room_id' => $this->session->room_id,
            'hybrid.session_map' => [$this->session->session_id => 700]]);
        $record = AttendanceRecord::create(['session_id' => $this->session->session_id, 'user_id' => $this->student->user_id,
            'status_id' => AttendanceStatus::where('status_name', 'Present')->firstOrFail()->status_id,
            'attendance_method' => AttendanceMethod::MultiVerification, 'check_in_at' => now()]);
        $source = app(LabEventSource::class);
        $this->assertSame([], $source->events());
        foreach (['Barcode', 'Face'] as $type) {
            VerificationLog::create(['session_id' => $this->session->session_id, 'user_id' => $this->student->user_id,
                'verification_type_id' => VerificationType::where('type_name', $type)->firstOrFail()->verification_type_id,
                'result' => VerificationResult::Accepted, 'verified_at' => now(), 'metadata' => ['attendance_id' => $record->attendance_id]]);
        }
        $events = $source->events();
        $this->assertCount(1, $events);
        $this->assertSame($this->operator->email, $events[0]['session_identity']['instructor_email']);
        $this->assertSame(['event_id', 'kind', 'session_identity', 'observed_at', 'university_id', 'verification_refs'], array_keys($events[0]));
        Http::fake(['*' => Http::response(['status' => 'accepted'])]);
        $this->artisan('hybrid:sync')->assertSuccessful();
        $this->artisan('hybrid:sync')->assertSuccessful();
        Http::assertSentCount(1);
        $this->student->update(['privacy_consent_at' => null]);
        $this->assertSame([], $source->events());
    }

    public function test_signed_verification_attempts_keep_original_time_and_do_not_create_attendance(): void
    {
        $event = $this->automaticEvent();
        $event['kind'] = 'verification';
        $event['verification_type'] = 'Barcode';
        $event['result'] = 'rejected';
        $event['observed_at'] = now()->subSeconds(30)->timestamp;
        $this->send($event)->assertOk();
        $this->send($event)->assertOk()->assertJsonPath('status', 'already_accepted');
        $log = VerificationLog::where('session_id', $this->session->session_id)->sole();
        $this->assertSame($event['observed_at'], $log->verified_at->timestamp);
        $this->assertSame(0, AttendanceRecord::where('session_id', $this->session->session_id)->count());
        $changed = $event;
        $changed['result'] = 'accepted';
        $this->send($changed)->assertConflict();
        $extra = $event;
        $extra['event_id'] = hash('sha256', 'unsafe');
        $extra['raw_barcode'] = 'private';
        $this->send($extra)->assertUnprocessable();
    }

    public function test_provisional_scans_and_final_attendance_share_verification_records(): void
    {
        $base = $this->automaticEvent();
        $refs = [];
        foreach (['Barcode', 'Face'] as $type) {
            $attempt = [...$base, 'event_id' => hash('sha256', $type), 'kind' => 'verification', 'verification_type' => $type, 'result' => 'accepted'];
            $this->send($attempt)->assertOk();
            $refs[$type] = ['event_id' => $attempt['event_id'], 'observed_at' => $attempt['observed_at']];
        }
        $this->send([...$base, 'event_id' => hash('sha256', 'final'), 'verification_refs' => $refs])->assertOk();
        $this->assertSame(2, VerificationLog::where('session_id', $this->session->session_id)->count());
        $this->assertSame(1, AttendanceRecord::where('session_id', $this->session->session_id)->count());
    }

    public function test_lab_attempt_export_omits_secrets_and_cloud_occupancy_keeps_original_time(): void
    {
        config(['deployment.mode' => 'lab']);
        VerificationLog::create(['session_id' => $this->session->session_id, 'verification_type_id' => VerificationType::where('type_name', 'Barcode')->firstOrFail()->verification_type_id, 'result' => 'rejected', 'verified_at' => now(), 'metadata' => ['raw_barcode' => 'private', 'descriptor' => [1, 2]]]);
        $events = app(LabEventSource::class)->events();
        $this->assertSame('verification', $events[0]['kind']);
        $this->assertArrayNotHasKey('metadata', $events[0]);
        $this->assertArrayNotHasKey('university_id', $events[0]);
        config(['deployment.mode' => 'cloud']);
        Camera::where('room_id', $this->session->room_id)->delete();
        Camera::create(['room_id' => $this->session->room_id, 'camera_name' => 'Synthetic B', 'camera_type' => 'line_crossing', 'status' => 'Active']);
        $event = $this->automaticEvent();
        unset($event['university_id']);
        $event = [...$event, 'kind' => 'occupancy', 'direction' => 'IN', 'observed_at' => now()->subSeconds(30)->timestamp];
        $this->send($event)->assertOk();
        $this->assertSame($event['observed_at'], OccupancyLog::where('session_id', $this->session->session_id)->sole()->observed_at->timestamp);
    }

    public function test_new_lab_templates_are_encrypted_without_rewriting_legacy_templates(): void
    {
        $vector = array_fill(0, 128, 0.125);
        config(['hybrid.enabled' => false]);
        $legacy = FaceEmbedding::forceCreate(['user_id' => $this->student->user_id, 'embedding_vector' => $vector, 'model_version' => 'test']);
        config(['hybrid.enabled' => true]);
        $this->assertSame($vector, $legacy->fresh()->embedding_vector);
        $secure = FaceEmbedding::forceCreate(['user_id' => $this->student->user_id, 'embedding_vector' => $vector, 'model_version' => 'test']);
        $stored = DB::table('face_embeddings')->where('embedding_id', $secure->embedding_id)->value('embedding_vector');
        $this->assertStringNotContainsString('0.125', $stored);
        $this->assertSame($vector, $secure->fresh()->embedding_vector);
    }

    public function test_nonlocal_lab_capture_and_unconsented_enrollment_fail_closed(): void
    {
        config(['deployment.mode' => 'lab']);
        $this->actingAs($this->operator)->withServerVariables(['REMOTE_ADDR' => '192.0.2.5'])->postJson('/api/attendance/barcode', [])->assertForbidden();
        $this->student->update(['privacy_consent_at' => null]);
        $this->expectException(ValidationException::class);
        app(FacialEnrollmentService::class)->requestReplacement($this->student, [], '');
    }

    public function test_long_sync_gap_is_reported_instead_of_silently_losing_events(): void
    {
        $outbox = new EncryptedOutbox;
        $outbox->synchronize([]);
        $this->travel(16)->minutes();
        $this->expectException(\RuntimeException::class);
        $outbox->synchronize([]);
    }

    public function test_exact_signature_does_not_authorize_modified_body_or_query_parameters(): void
    {
        $event = $this->event();
        $oldBody = json_encode($event);
        $event['session_id'] = 123456;
        $this->send($event, ['HTTP_X_HYBRID_SIGNATURE' => EventSignature::sign($oldBody, (string) now()->timestamp, config('hybrid.secret'))])->assertForbidden();
        $this->assertDatabaseCount('hybrid_event_receipts', 0);
    }
}
