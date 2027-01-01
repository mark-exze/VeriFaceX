<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\EntryEvidence;
use App\Models\FaceEmbedding;
use App\Models\OccupancyLog;
use App\Models\Role;
use App\Models\Room;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OccupancyPhaseThreeATest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private User $administrator;

    private CourseOffering $offering;

    private AttendanceSession $session;

    private Camera $camera;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->instructor = $this->userWithRole('Instructor');
        $this->student = $this->userWithRole('Student');
        $this->administrator = $this->userWithRole('Administrator');
        $this->offering = CourseOffering::where('instructor_id', $this->instructor->user_id)->firstOrFail();
        $room = Room::where('room_name', 'ABCB 18')->firstOrFail();
        $this->camera = Camera::where('room_id', $room->room_id)->where('camera_type', 'line_crossing')->firstOrFail();
        $this->session = AttendanceSession::create([
            'course_offering_id' => $this->offering->offering_id,
            'room_id' => $room->room_id,
            'opened_by' => $this->instructor->user_id,
            'session_date' => today(),
            'opens_at' => now(),
            'status' => 'open',
        ]);
    }

    public function test_schema_and_occupancy_relations_supply_normalized_event_context(): void
    {
        $this->assertTrue(Schema::hasColumns('occupancy_logs', [
            'session_id', 'camera_id', 'legacy_camera_reference', 'direction', 'resulting_occupancy', 'observed_at',
        ]));

        $log = $this->record('IN')->assertCreated();
        $event = OccupancyLog::sole();
        $this->assertTrue($event->session->is($this->session));
        $this->assertTrue($event->camera->is($this->camera));
        $this->assertTrue($event->camera->room->is($this->session->room));
        $this->assertSame(1, $log->json('current_occupancy'));
        $this->assertSame($event->id, $log->json('occupancy_log_id'));
    }

    public function test_endpoint_authorization_and_session_ownership_are_enforced(): void
    {
        $this->postJson(route('api.occupancy.events.store'), $this->payload())->assertUnauthorized();
        $this->actingAs($this->student)->postJson(route('api.occupancy.events.store'), $this->payload())->assertForbidden();
        $this->actingAs($this->administrator)->postJson(route('api.occupancy.events.store'), $this->payload())->assertCreated();

        $otherInstructor = User::create([
            'university_id' => 'OCC-OTHER',
            'email' => 'occupancy.other@gmail.com',
            'password' => 'development-only-password',
            'first_name' => 'Other',
            'last_name' => 'Instructor',
            'role_id' => Role::where('role_name', 'Instructor')->firstOrFail()->role_id,
            'status' => 'Active',
        ]);
        $this->actingAs($otherInstructor)->postJson(route('api.occupancy.events.store'), $this->payload())->assertForbidden();
        $this->actingAs($this->instructor)->postJson(route('api.occupancy.events.store'), $this->payload())->assertCreated();
    }

    public function test_server_calculates_resulting_occupancy_and_never_goes_negative(): void
    {
        foreach ([['IN', 1], ['IN', 2], ['OUT', 1], ['OUT', 0], ['OUT', 0]] as [$direction, $expected]) {
            $this->record($direction)->assertCreated()->assertJsonPath('current_occupancy', $expected);
        }

        $this->assertSame([1, 2, 1, 0, 0], OccupancyLog::orderBy('id')->pluck('resulting_occupancy')->all());
        $this->assertSame(['IN', 'IN', 'OUT', 'OUT', 'OUT'], OccupancyLog::orderBy('id')->pluck('direction')->all());
    }

    public function test_group_and_consecutive_crossings_are_all_recorded_without_a_shared_cooldown(): void
    {
        for ($count = 1; $count <= 6; $count++) {
            $this->record('IN')->assertCreated()->assertJsonPath('current_occupancy', $count);
        }
        for ($count = 5; $count >= 0; $count--) {
            $this->record('OUT')->assertCreated()->assertJsonPath('current_occupancy', $count);
        }
        $this->assertSame(12, OccupancyLog::count());
        $this->assertSame(6, (int) OccupancyLog::sum('enter_count'));
        $this->assertSame(6, (int) OccupancyLog::sum('exit_count'));
    }

    public function test_closed_session_and_invalid_camera_context_are_rejected(): void
    {
        $this->session->update(['status' => 'closed', 'closes_at' => now()]);
        $this->record('IN')->assertUnprocessable()->assertJsonValidationErrors('attendance_session_id');
        $this->session->update(['status' => 'open', 'closes_at' => null]);

        $otherRoom = Room::create(['room_name' => 'Other Room', 'building_name' => 'ABCB', 'floor' => '2nd Floor', 'status' => 'Active']);
        $otherCamera = Camera::create(['room_id' => $otherRoom->room_id, 'camera_name' => 'Other Camera B', 'camera_type' => 'line_crossing', 'status' => 'Active']);
        $this->record('IN', ['camera_id' => $otherCamera->camera_id])->assertUnprocessable()->assertJsonValidationErrors('camera_id');
        $this->assertSame(0, OccupancyLog::count());
    }

    public function test_client_cannot_override_authoritative_or_sensitive_context(): void
    {
        $spoofed = $this->payload() + [
            'instructor_id' => $this->administrator->user_id,
            'room_id' => 999999,
            'current_occupancy' => 999,
            'resulting_occupancy' => 999,
            'student_id' => $this->student->user_id,
            'user_id' => $this->student->user_id,
            'track_id' => 42,
            'descriptor' => array_fill(0, 128, 0.1),
            'image' => 'data:image/jpeg;base64,private',
        ];
        $this->actingAs($this->instructor)->postJson(route('api.occupancy.events.store'), $spoofed)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['instructor_id', 'room_id', 'current_occupancy', 'resulting_occupancy', 'student_id', 'user_id', 'track_id', 'descriptor', 'image']);
        $this->assertSame(0, OccupancyLog::count());
    }

    public function test_monitor_page_is_instructor_only_and_contains_only_owned_open_contexts(): void
    {
        $this->get(route('instructor.occupancy-monitor'))->assertRedirect();
        $this->actingAs($this->student)->get(route('instructor.occupancy-monitor'))->assertForbidden();
        $this->actingAs($this->administrator)->get(route('instructor.occupancy-monitor'))->assertForbidden();

        $this->actingAs($this->instructor)->get(route('instructor.occupancy-monitor'))
            ->assertRedirect(route('instructor.live-monitoring.index'));
        $this->get(route('instructor.attendance-sessions.occupancy', $this->session))
            ->assertRedirect(route('instructor.attendance-sessions.show', $this->session).'#occupancy-history');
        $response = $this->actingAs($this->administrator)->get(route('admin.teaching.attendance-sessions.occupancy', $this->session));
        $response->assertOk()
            ->assertSee('Occupancy Monitor')
            ->assertSee($this->offering->course->course_code)
            ->assertSee($this->camera->camera_name)
            ->assertSee('occupancy-monitor', false)
            ->assertDontSee('facial recognition', false)
            ->assertDontSee('tailgating', false)
            ->assertDontSee('embedding_vector', false);
    }

    public function test_local_detector_assets_match_integrity_manifest(): void
    {
        $directory = public_path('models/people-detection');
        $manifest = json_decode(file_get_contents($directory.'/sha256-manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('2.2.3', $manifest['package_version']);
        $this->assertSame('@tensorflow/tfjs@4.22.0', $manifest['runtime']);

        foreach ($manifest['files'] as $asset) {
            $path = $directory.'/'.$asset['file'];
            $this->assertFileExists($path);
            $this->assertSame($asset['sha256'], hash_file('sha256', $path));
        }
    }

    public function test_camera_b_entry_evidence_confirms_the_recently_verified_student(): void
    {
        Storage::fake('local');
        $descriptor = array_fill(0, 128, 0.01);
        FaceEmbedding::query()->forceCreate([
            'user_id' => $this->student->user_id,
            'embedding_vector' => $descriptor,
            'model_version' => config('biometrics.phase_2a_model_version'),
        ]);
        VerificationLog::query()->create([
            'session_id' => $this->session->session_id,
            'user_id' => $this->student->user_id,
            'verification_type_id' => VerificationType::query()->where('type_name', 'Face')->firstOrFail()->verification_type_id,
            'result' => 'accepted',
            'confidence_score' => 0.99,
            'verified_at' => now(),
        ]);

        $occupancyLogId = $this->record('IN')->assertCreated()->json('occupancy_log_id');
        $response = $this->actingAs($this->instructor)->postJson(route('api.occupancy.entry-evidence.store'), [
            'occupancy_log_id' => $occupancyLogId,
            'capture_status' => 'captured',
            'descriptor' => $descriptor,
            'snapshot' => $this->jpegDataUrl(),
            'face_count' => 1,
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'confirmed')
            ->assertJsonPath('expected_user_id', $this->student->user_id)
            ->assertJsonPath('recognized_user_id', $this->student->user_id);
        $evidence = EntryEvidence::query()->sole();
        Storage::disk('local')->assertExists($evidence->snapshot_path);
        $this->assertTrue($evidence->expires_at->isAfter(now()->addDays(29)));

        $this->actingAs($this->administrator)->get(route('admin.occupancy-logs'))
            ->assertOk()
            ->assertSee('View entry image')
            ->assertDontSee($evidence->snapshot_path);
        $this->get(route('admin.evidence.entries.show', $evidence))
            ->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->actingAs($this->instructor)->get(route('admin.evidence.entries.show', $evidence))->assertForbidden();
    }

    public function test_missing_camera_b_face_is_recorded_without_blocking_occupancy(): void
    {
        $occupancyLogId = $this->record('IN')->assertCreated()->json('occupancy_log_id');

        $this->actingAs($this->instructor)->postJson(route('api.occupancy.entry-evidence.store'), [
            'occupancy_log_id' => $occupancyLogId,
            'capture_status' => 'no_face',
            'face_count' => 0,
        ])->assertOk()->assertJsonPath('status', 'capture_unavailable');

        $this->assertDatabaseHas('occupancy_logs', ['id' => $occupancyLogId, 'resulting_occupancy' => 1]);
        $this->assertDatabaseHas('entry_evidences', [
            'occupancy_log_id' => $occupancyLogId,
            'status' => 'capture_unavailable',
            'snapshot_path' => null,
        ]);
    }

    public function test_camera_b_stores_visual_entry_evidence_when_no_complete_face_is_detected(): void
    {
        Storage::fake('local');
        $occupancyLogId = $this->record('IN')->assertCreated()->json('occupancy_log_id');

        $this->actingAs($this->instructor)->postJson(route('api.occupancy.entry-evidence.store'), [
            'occupancy_log_id' => $occupancyLogId,
            'capture_status' => 'body_only',
            'snapshot' => $this->jpegDataUrl(),
            'face_count' => 0,
        ])->assertOk()->assertJsonPath('status', 'visual_only');

        $evidence = EntryEvidence::query()->sole();
        $this->assertSame('body_only', $evidence->capture_status);
        Storage::disk('local')->assertExists($evidence->snapshot_path);
    }

    public function test_entry_evidence_rejects_out_crossings_and_other_instructors(): void
    {
        $outLogId = $this->record('OUT')->assertCreated()->json('occupancy_log_id');
        $payload = ['occupancy_log_id' => $outLogId, 'capture_status' => 'no_face', 'face_count' => 0];
        $this->actingAs($this->instructor)->postJson(route('api.occupancy.entry-evidence.store'), $payload)
            ->assertUnprocessable();

        $inLogId = $this->record('IN')->assertCreated()->json('occupancy_log_id');
        $otherInstructor = User::query()->create([
            'university_id' => 'OCC-EVIDENCE-OTHER',
            'email' => 'occupancy.evidence.other@gmail.com',
            'password' => 'development-only-password',
            'first_name' => 'Other',
            'last_name' => 'Instructor',
            'role_id' => Role::query()->where('role_name', 'Instructor')->firstOrFail()->role_id,
            'status' => 'Active',
        ]);
        $this->actingAs($otherInstructor)->postJson(route('api.occupancy.entry-evidence.store'), [
            'occupancy_log_id' => $inLogId,
            'capture_status' => 'no_face',
            'face_count' => 0,
        ])->assertForbidden();
    }

    private function record(string $direction, array $overrides = [])
    {
        return $this->actingAs($this->instructor)->postJson(route('api.occupancy.events.store'), array_merge($this->payload($direction), $overrides));
    }

    private function payload(string $direction = 'IN'): array
    {
        return ['attendance_session_id' => $this->session->session_id, 'camera_id' => $this->camera->camera_id, 'direction' => $direction];
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }

    private function jpegDataUrl(): string
    {
        return 'data:image/jpeg;base64,'.base64_encode(base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////2wBDAf//////////////////////////////////////////////////////////////////////////////////////wAARCAABAAEDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAf/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIQAxAAAAF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABBQJ//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPwF//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPwF//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQAGPwJ//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPyF//9oADAMBAAIAAwAAABAf/8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAwEBPxB//8QAFBEBAAAAAAAAAAAAAAAAAAAAAP/aAAgBAgEBPxB//8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxB//9k=', true));
    }
}
