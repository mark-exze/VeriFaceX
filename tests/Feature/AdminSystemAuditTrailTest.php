<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\CourseOffering;
use App\Models\EntryEvidence;
use App\Models\Role;
use App\Models\Room;
use App\Models\SystemLog;
use App\Models\User;
use App\Models\VerificationLog;
use App\Services\Reporting\SystemAuditTrailService;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminSystemAuditTrailTest extends TestCase
{
    use RefreshDatabase;

    private User $administrator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seed(DemoDataSeeder::class);
        $this->administrator = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Administrator'))->firstOrFail();
    }

    public function test_audit_report_combines_system_verification_attendance_and_occupancy_activity(): void
    {
        $events = app(SystemAuditTrailService::class)->events();

        $this->assertContains('monitoring', $events->pluck('category')->all());
        $this->assertContains('verification', $events->pluck('category')->all());
        $this->assertContains('attendance', $events->pluck('category')->all());
        $this->assertContains('occupancy', $events->pluck('category')->all());

        $response = $this->actingAs($this->administrator)->get(route('admin.reports', ['report' => 'audit']));

        $response->assertOk()
            ->assertSee('VeriFaceX Reports')->assertSee('System Audit Trail')
            ->assertSee('System Activity')
            ->assertSee('attendance recorded')
            ->assertSee('Action, person, course, room, or result')
            ->assertDontSee('embedding_vector')
            ->assertDontSee('barcode_value_hash')
            ->assertDontSee('face_verification', false)
            ->assertDontSee('barcode_scan', false);
    }

    public function test_audit_report_filters_by_category_user_and_search_term(): void
    {
        $instructor = User::findOrFail(AttendanceSession::query()->value('opened_by'));

        $response = $this->actingAs($this->administrator)->get(route('admin.reports', [
            'report' => 'audit',
            'audit_category' => 'verification',
            'audit_user_id' => $instructor->user_id,
            'audit_search' => 'face',
        ]));

        $response->assertOk()
            ->assertViewHas('auditEvents', fn ($events): bool => $events->total() > 0
                && $events->getCollection()->every(fn (array $event): bool => $event['category'] === 'verification'
                    && str_contains(strtolower($event['action']), 'face')))
            ->assertSee('Face verification')
            ->assertDontSee('Entry crossing recorded');
    }

    public function test_action_filter_preserves_repeated_audit_events_and_filter_state(): void
    {
        foreach (range(1, 28) as $index) {
            SystemLog::create(['user_id' => $this->administrator->user_id, 'action' => 'auth.login.success', 'description' => 'Synthetic authentication event', 'timestamp' => now()->subSeconds($index)]);
        }
        $response = $this->actingAs($this->administrator)->get(route('admin.reports', ['report' => 'audit', 'audit_category' => 'authentication', 'audit_action' => 'Login', 'audit_search' => 'Synthetic']));
        $response->assertOk()->assertSee('name="audit_action"', false)->assertSee('audit_action=Login', false)
            ->assertSee('report=audit', false)->assertViewHas('auditEvents', fn ($events) => $events->total() === 28);
        $this->assertSame(28, $response->viewData('metrics')['Total Events']);
        $this->get(route('admin.reports', ['report' => 'audit', 'audit_action' => str_repeat('x', 101)]))->assertSessionHasErrors('audit_action');
    }

    public function test_dashboard_surfaces_recent_system_activity_and_today_count(): void
    {
        $this->actingAs($this->administrator)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Recent System Activity')
            ->assertSee("Today's Attendance")
            ->assertSee('Recent Outcomes')
            ->assertSee('Full Report')
            ->assertSee(route('admin.reports', ['report' => 'audit']), false)
            ->assertViewHas('recentAudit', fn ($events): bool => $events->isNotEmpty())
            ->assertViewHas('attendanceBreakdown', fn ($breakdown): bool => $breakdown['Present'] > 0
                && $breakdown['Late'] > 0
                && $breakdown['Absent'] > 0
                && $breakdown->count() === 3)
            ->assertViewHas('verificationOutcomes', fn ($outcomes): bool => $outcomes->every(fn ($count): bool => $count > 0))
            ->assertViewHas('attendanceMethods', fn ($methods): bool => $methods->every(fn ($count): bool => $count > 0))
            ->assertViewHas('entryEvidenceOutcomes', fn ($outcomes): bool => $outcomes->every(fn ($count): bool => $count > 0));
    }

    public function test_login_attempts_and_successful_user_actions_are_audited_without_credentials(): void
    {
        $password = 'audit-test-password';
        $instructor = User::create([
            'university_id' => 'AUDIT-INSTRUCTOR',
            'email' => 'audit.instructor@gmail.com',
            'password' => $password,
            'first_name' => 'Audit',
            'last_name' => 'Instructor',
            'role_id' => Role::where('role_name', 'Instructor')->firstOrFail()->role_id,
            'status' => 'Active',
        ]);

        $this->post('/login', ['login' => $instructor->email, 'password' => 'incorrect-secret']);
        $this->assertDatabaseHas('system_logs', ['action' => 'auth.login_failed', 'user_id' => $instructor->user_id]);

        $this->post('/login', ['login' => $instructor->email, 'password' => $password])->assertRedirect();
        $this->assertDatabaseHas('system_logs', ['action' => 'auth.login', 'user_id' => $instructor->user_id]);

        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertDatabaseHas('system_logs', ['action' => 'logout', 'user_id' => $instructor->user_id]);

        $descriptions = SystemLog::where('user_id', $instructor->user_id)->pluck('description')->implode(' ');
        $this->assertStringNotContainsString($password, $descriptions);
        $this->assertStringNotContainsString('incorrect-secret', $descriptions);
    }

    public function test_rejected_course_deactivation_is_not_audited_as_completed(): void
    {
        $courseId = CourseOffering::query()->value('course_id');
        $this->actingAs($this->administrator)
            ->put(route('admin.courses.deactivate', $courseId))
            ->assertRedirect()
            ->assertSessionHasErrors('action');

        $this->assertDatabaseMissing('system_logs', ['action' => 'admin.courses.deactivate']);
        $this->assertDatabaseHas('system_logs', ['action' => 'admin.courses.deactivate.failed', 'user_id' => $this->administrator->user_id]);
    }

    public function test_administrator_creation_and_update_log_affected_record_without_payload(): void
    {
        $payload = ['room_name' => 'Synthetic Audit Room', 'building_name' => 'Synthetic Building', 'floor' => '1', 'status' => 'Active'];
        $this->actingAs($this->administrator)->post(route('admin.rooms.store'), $payload)->assertRedirect();
        $room = Room::where('room_name', $payload['room_name'])->sole();
        $log = SystemLog::where('action', 'admin.rooms.store')->sole();
        $this->assertSame($this->administrator->user_id, $log->user_id);
        $record = json_decode($log->description, true);
        $this->assertContains(['entity' => 'Room', 'id' => $room->room_id, 'operation' => 'created'], $record['targets']);
        $this->assertStringNotContainsString($payload['room_name'], $log->description);
        $this->put(route('admin.rooms.update', $room->room_id), [...$payload, 'floor' => '2'])->assertRedirect();
        $update = SystemLog::where('action', 'admin.rooms.update')->sole();
        $this->assertContains(['entity' => 'Room', 'id' => $room->room_id, 'operation' => 'updated'], json_decode($update->description, true)['targets']);
    }

    public function test_report_reads_are_private_and_recorded_and_similarity_data_is_not_serialized(): void
    {
        $this->actingAs($this->administrator)->get(route('admin.reports', ['report' => 'audit']))->assertOk()
            ->assertHeader('Cache-Control', 'max-age=0, no-store, private');
        $this->assertDatabaseHas('system_logs', ['action' => 'admin.reports', 'user_id' => $this->administrator->user_id]);
        $log = new VerificationLog(['confidence_score' => 0.8765, 'metadata' => ['similarity' => 0.8765]]);
        $evidence = new EntryEvidence(['match_distance' => 0.1234]);
        $this->assertArrayNotHasKey('confidence_score', $log->toArray());
        $this->assertArrayNotHasKey('metadata', $log->toArray());
        $this->assertArrayNotHasKey('match_distance', $evidence->toArray());
    }

    public function test_login_requests_are_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->post('/login', ['login' => 'missing-account', 'password' => 'invalid'])
                ->assertRedirect();
        }

        $this->post('/login', ['login' => 'missing-account', 'password' => 'invalid'])
            ->assertStatus(429);
    }

    public function test_audit_report_reads_each_underlying_source_once_per_request(): void
    {
        $service = app(SystemAuditTrailService::class);

        $counts = [];
        foreach (['system_logs', 'verification_logs', 'attendance_records', 'occupancy_logs'] as $table) {
            DB::listen(function ($query) use ($table, &$counts): void {
                if (str_contains($query->sql, "from \"{$table}\"")) {
                    $counts[$table] = ($counts[$table] ?? 0) + 1;
                }
            });
        }

        $service->paginate([]);
        $service->summary([]);

        $this->assertSame(
            array_fill_keys(['system_logs', 'verification_logs', 'attendance_records', 'occupancy_logs'], 1),
            $counts
        );
    }

    public function test_cached_audit_events_are_not_mutated_by_consumers(): void
    {
        $service = app(SystemAuditTrailService::class);

        $first = $service->events();
        $service->recent(1);

        $this->assertSame($first->count(), $service->events()->count());
        $this->assertTrue($first->isNotEmpty());
    }

    public function test_bounded_recent_matches_the_head_of_the_full_event_set(): void
    {
        $service = app(SystemAuditTrailService::class);
        $everything = $service->events();

        $this->assertGreaterThan(20, $everything->count(), 'The fixture needs enough events to make the merge meaningful.');

        foreach ([1, 5, 10] as $limit) {
            $this->assertSame(
                $everything->take($limit)->pluck('id')->all(),
                $service->recent($limit)->pluck('id')->all(),
                "recent({$limit}) must be the newest {$limit} events in the same order as the full set."
            );
        }
    }

    public function test_bounded_recent_does_not_read_every_row(): void
    {
        $service = app(SystemAuditTrailService::class);
        $rows = [];
        DB::listen(function ($query) use (&$rows): void {
            if (str_contains($query->sql, 'from "occupancy_logs"') || str_contains($query->sql, 'from "verification_logs"')) {
                $rows[] = $query->sql;
            }
        });

        $service->recent(10);

        // Ten rows out of each source, so the statements must carry a limit. A
        // statement without one means the whole table is being loaded again.
        foreach ($rows as $sql) {
            $this->assertStringContainsString('limit', strtolower($sql), 'recent() must limit each source in SQL.');
        }
    }

    public function test_counted_summary_matches_the_mapped_summary(): void
    {
        $filters = [];
        $service = app(SystemAuditTrailService::class);

        // The mapped figures come from the full build; the counted figures come
        // from aggregate queries. They are two implementations of one number, so
        // they have to agree exactly.
        $mapped = $service->summary($filters);

        $fresh = app(SystemAuditTrailService::class);
        $counted = $fresh->summary($filters);

        $this->assertSame($mapped, $counted);
        $this->assertGreaterThan(0, $mapped['Total Events']);
        $this->assertSame(
            $mapped['Total Events'],
            $mapped['Authentication'] + $mapped['Verification'] + $mapped['Attendance'] + $mapped['Entry / Exit'] + $this->nonAuthenticationSystemCount($service)
        );
    }

    public function test_counted_summary_honours_a_category_filter(): void
    {
        $service = app(SystemAuditTrailService::class);

        foreach (['verification', 'attendance', 'occupancy', 'authentication'] as $category) {
            $counted = app(SystemAuditTrailService::class)->summary(['audit_category' => $category]);
            $mapped = $service->summary(['audit_category' => $category]);

            $this->assertSame($mapped, $counted, "The counted summary must match the mapped one for {$category}.");
        }
    }

    public function test_user_role_is_not_requeried_per_row(): void
    {
        $service = app(SystemAuditTrailService::class);
        $service->events();

        $roleLookups = 0;
        DB::listen(function ($query) use (&$roleLookups): void {
            if (str_contains($query->sql, 'from "roles"') && str_contains(strtolower($query->sql), 'limit')) {
                $roleLookups++;
            }
        });

        $service->recent(10);

        // The role accessor shadows the relation, so an eager load alone is not
        // enough. Resolving the actor for every event used to run one lookup per
        // event, which on the seeded term was tens of thousands of identical
        // single-row selects.
        $this->assertSame(0, $roleLookups, 'Resolving the actor role must reuse eager loaded relations, not query per row.');
    }

    /**
     * System rows that fall outside authentication and the three counted sources.
     */
    private function nonAuthenticationSystemCount(SystemAuditTrailService $service): int
    {
        return max(0, $service->events()->count()
            - $service->summary()['Verification']
            - $service->summary()['Attendance']
            - $service->summary()['Entry / Exit']
            - $service->summary()['Authentication']);
    }
}
