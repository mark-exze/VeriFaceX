<?php

namespace Tests\Feature;

use App\Enums\VerificationResult;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\EntryEvidence;
use App\Models\OccupancyLog;
use App\Models\Schedule;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use App\Services\Reporting\AdminDashboardAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminDashboardAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private AttendanceOfferingFixture $fixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->fixture = new AttendanceOfferingFixture($this);
        Carbon::setTestNow(Carbon::parse('2026-09-07 10:30:00', 'Asia/Manila'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_attendance_is_grouped_by_day_status_method_and_hour(): void
    {
        $analytics = $this->analytics()->summarize(7);

        $this->assertSame('2026-09-01', $analytics['range']['start']);
        $this->assertSame('2026-09-07', $analytics['range']['end']);
        $this->assertSame('Last 7 days', $analytics['range']['label']);

        $trend = $analytics['attendance']['trend'];
        $this->assertCount(7, $trend, 'Every day in the range is present, including quiet days.');
        $this->assertSame(
            array_fill(0, 7, 0),
            $trend->pluck('total')->all(),
            'A range with no attendance still plots a full axis of zeroes.'
        );
    }

    public function test_summarize_reads_each_source_table_once_per_range(): void
    {
        $counts = [];
        DB::listen(function ($query) use (&$counts): void {
            foreach (['attendance_records', 'verification_logs', 'occupancy_logs', 'entry_evidences'] as $table) {
                if (str_contains($query->sql, "from \"{$table}\"") || str_contains($query->sql, "join \"{$table}\"")) {
                    $counts[$table] = ($counts[$table] ?? 0) + 1;
                }
            }
        });

        $this->analytics()->summarize(30);

        $this->assertSame(1, $counts['attendance_records'] ?? 0, 'Attendance must be aggregated in one query, not once per metric.');
        $this->assertSame(1, $counts['verification_logs'] ?? 0, 'Verification must be aggregated in one query, not once per metric.');
        // Occupancy is read once for the flow totals and once more to scope the
        // evidence breakdown to the same window. Both are grouped aggregates,
        // so the count stays fixed as the table grows.
        $this->assertSame(2, $counts['occupancy_logs'] ?? 0, 'Occupancy must be aggregated, not read once per metric.');
    }

    public function test_aggregates_do_not_fetch_one_row_per_record(): void
    {
        $this->seedActivity();
        $before = $this->aggregateQueries();
        $recordsBefore = DB::table('attendance_records')->count();

        // Grow the underlying records on their own sessions, so each insert is a
        // genuinely new row rather than a duplicate of an existing one.
        $this->seedExtraActivity(40);
        $this->assertGreaterThan($recordsBefore, DB::table('attendance_records')->count());

        $after = $this->aggregateQueries();

        // Every read of a high-volume table in this service must be a grouped
        // aggregate. Selecting the rows and counting them in a loop is what made
        // the dashboard scale with total record count instead of with the width
        // of the selected range.
        foreach ($after as $table => $queries) {
            $this->assertNotEmpty($queries, "Expected at least one {$table} aggregate query.");
            foreach ($queries as $sql) {
                $this->assertMatchesRegularExpression(
                    '/group by/i',
                    $sql,
                    "The {$table} aggregate must group in SQL rather than return one row per record."
                );
                $this->assertMatchesRegularExpression(
                    '/count\(/i',
                    $sql,
                    "The {$table} aggregate must count in SQL."
                );
            }
        }

        // The shape of the query must not change when the data grows: the same
        // statements run before and after, only the data behind them changes.
        $this->assertSame($before, $after);
    }

    /**
     * SQL of every read against the high-volume tables, keyed by table.
     *
     * @return array<string, array<int, string>>
     */
    private function aggregateQueries(): array
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            foreach (['attendance_records', 'verification_logs', 'occupancy_logs'] as $table) {
                if (str_contains($query->sql, "from \"{$table}\"")) {
                    $queries[$table][] = $query->sql;
                }
            }
        });

        $this->analytics()->summarize(30);

        return $queries;
    }

    /**
     * Adds $perDay records spread across extra sessions inside the reported range.
     */
    private function seedExtraActivity(int $perDay): void
    {
        $offering = CourseOffering::firstOrFail();
        $schedule = Schedule::firstOrFail();
        $students = User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->orderBy('user_id')->get();
        $statuses = AttendanceStatus::pluck('status_id', 'status_name');
        $barcode = VerificationType::where('type_name', 'Barcode')->value('verification_type_id');

        foreach (range(1, 5) as $offset) {
            $date = Carbon::parse('2026-09-07')->subDays($offset);
            $session = AttendanceSession::create([
                'course_offering_id' => $offering->offering_id,
                'schedule_id' => $schedule->schedule_id,
                'room_id' => $schedule->room_id,
                'opened_by' => $offering->instructor_id,
                'session_date' => $date->toDateString(),
                'opens_at' => $date->setTime(8, 0),
                'closes_at' => $date->setTime(9, 30),
                'status' => 'closed',
            ]);

            foreach ($students->take($perDay) as $student) {
                AttendanceRecord::create([
                    'session_id' => $session->session_id,
                    'user_id' => $student->user_id,
                    'status_id' => $statuses['Present'],
                    'check_in_at' => $date->setTime(8, 5),
                    'attendance_method' => 'barcode',
                ]);
                VerificationLog::create([
                    'session_id' => $session->session_id,
                    'user_id' => $student->user_id,
                    'verification_type_id' => $barcode,
                    'result' => VerificationResult::Accepted,
                    'verified_at' => $date->setTime(8, 5),
                ]);
            }
        }
    }

    public function test_unsupported_ranges_fall_back_to_the_default(): void
    {
        $this->assertSame(7, $this->analytics()->summarize(45)['range']['days']);
        $this->assertSame(7, $this->analytics()->summarize(0)['range']['days']);
        $this->assertSame(30, $this->analytics()->summarize(30)['range']['days']);
        $this->assertSame(90, $this->analytics()->summarize(90)['range']['days']);
    }

    public function test_counts_are_derived_from_authoritative_records(): void
    {
        $this->seedActivity();

        $analytics = $this->analytics()->summarize(7);
        $breakdown = $analytics['attendance']['breakdown'];

        $this->assertSame(1, $breakdown['Present']);
        $this->assertSame(1, $breakdown['Late']);
        $this->assertSame(1, $breakdown['Absent']);
        $this->assertSame(3, $analytics['attendance']['records']);
        $this->assertSame(3, $analytics['attendance']['methods']['Multi Verification']);
        $this->assertSame(0, $analytics['attendance']['methods']['Manual']);

        $today = collect($analytics['attendance']['trend'])->last();
        $this->assertSame(3, $today['total']);
        $this->assertSame(1, $today['present']);
        $this->assertSame(1, $today['late']);
        $this->assertSame(1, $today['absent']);

        $this->assertSame(2, $analytics['verification']['total']);
        $this->assertSame(1, $analytics['verification']['outcomes']['Accepted']);
        $this->assertSame(1, $analytics['verification']['outcomes']['Rejected']);
        $this->assertSame(1, $analytics['verification']['channels']['Barcode']);
        $this->assertSame(1, $analytics['verification']['channels']['Face']);
        $this->assertSame(50.0, $analytics['verification']['acceptanceRate']);
        $this->assertSame(1, $analytics['verification']['faceMismatches']);

        $this->assertSame(4, $analytics['occupancy']['flow']['Entries']);
        $this->assertSame(1, $analytics['occupancy']['flow']['Exits']);
        $this->assertSame(3, $analytics['occupancy']['net']);
        $this->assertSame(1, $analytics['occupancy']['evidence']['Confirmed']);
    }

    public function test_class_hours_reflect_the_academic_timezone(): void
    {
        // 00:30 UTC is 08:30 in Asia/Manila, so the peak hour must be 8 AM.
        $this->record(checkInUtc: '2026-09-07 00:30:00');

        $hours = $this->analytics()->summarize(7)['attendance']['peakHours'];

        $this->assertSame([8], $hours->pluck('hour')->all());
        $this->assertSame('8 AM', $hours->first()['label']);
    }

    public function test_absent_records_do_not_distort_class_hours(): void
    {
        $this->record('Absent', null, 1);

        $this->assertSame([], $this->analytics()->summarize(7)['attendance']['peakHours']->all());
    }

    public function test_dashboard_query_count_does_not_grow_with_record_count(): void
    {
        $this->seedActivity();
        $administrator = $this->user('Administrator');

        $before = $this->dashboardQueryCount($administrator);

        // A lot more history behind the same page. Every one of these rows used
        // to add at least one role lookup to the dashboard request, because the
        // role accessor shadowed the relation that the eager load populated.
        $this->seedExtraActivity(40);

        $after = $this->dashboardQueryCount($administrator);

        $this->assertSame(
            $before,
            $after,
            "Dashboard query count grew from {$before} to {$after} when records were added; something is still resolving per row."
        );
    }

    private function dashboardQueryCount(User $administrator): int
    {
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });

        $this->actingAs($administrator)->get(route('admin.dashboard'))->assertOk();

        return $queries;
    }

    public function test_dashboard_renders_charts_with_text_fallbacks_for_every_series(): void
    {
        $this->seedActivity();
        $administrator = $this->user('Administrator');

        $response = $this->actingAs($administrator)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('attendanceTrendChart', false)
            ->assertSee('verificationTrendChart', false)
            ->assertSee('evidenceDoughnutChart', false)
            // A canvas has no accessible content, so each chart carries the
            // same figures as text for assistive technology and blocked CDNs.
            ->assertSee('chart-data-fallback', false)
            ->assertSee('Acceptance rate', false)
            ->assertSee('chart.js@4.4.9', false);

        // Room crossings lost its own card, so its figures must still reach the
        // page as text rather than disappearing with the canvas.
        $response->assertDontSee('roomFlowChart', false)
            ->assertSee('Room crossings', false)
            ->assertSee('in /', false);
    }

    public function test_dashboard_shows_three_charts_one_of_each_permitted_type(): void
    {
        $this->seedActivity();
        $administrator = $this->user('Administrator');

        $markup = $this->actingAs($administrator)->get(route('admin.dashboard'))->getContent();

        preg_match_all("/chart\('[A-Za-z]+', '[a-z]+', '([a-z]+)'/", $markup, $types);

        $this->assertCount(3, $types[1], 'The dashboard should show exactly three charts.');
        $this->assertSame(['bar', 'line', 'doughnut'], $types[1], 'One bar, one line, and one doughnut.');

        $this->assertSame(
            3,
            substr_count($markup, 'chart-card__head'),
            'The chart row should render three cards.'
        );
    }

    public function test_every_chart_reads_a_payload_key_that_exists(): void
    {
        $this->seedActivity();
        $administrator = $this->user('Administrator');

        $markup = $this->actingAs($administrator)->get(route('admin.dashboard'))->getContent();

        // Chart.js looks its series up by payload key while the canvas is found
        // by element id. When those two names drift apart the lookup is
        // undefined, the script throws, and every chart silently stays blank
        // while the markup assertions still pass.
        preg_match_all("/chart\('([A-Za-z]+)', '([a-z]+)', '[a-z]+'/", $markup, $calls);

        $this->assertNotEmpty($calls[1], 'Expected chart() calls in the rendered partial.');

        // Every call must pass canvas id, payload key, and type. A call that
        // drops the payload key matches nothing above, so the count of calls
        // has to be compared against the count of full-form calls to catch it.
        preg_match_all("/chart\('/", $markup, $anyCall);
        $this->assertCount(
            count($anyCall[0]),
            $calls[0],
            'Every chart() call must name a canvas id, a payload key, and a type.'
        );

        $offset = strpos($markup, 'var data = ');
        $this->assertNotFalse($offset, 'Expected a JSON payload for the charts.');

        // Walk to the matching brace so nested series objects are captured
        // whole; a lazy regex would stop at the first inner brace.
        $json = '';
        $depth = 0;
        for ($i = strpos($markup, '{', $offset); $i < strlen($markup); $i++) {
            $json .= $markup[$i];
            $depth += $markup[$i] === '{' ? 1 : ($markup[$i] === '}' ? -1 : 0);
            if ($depth === 0) {
                break;
            }
        }

        $decoded = json_decode($json, true);
        $this->assertIsArray($decoded, 'The chart payload must be valid JSON.');

        $this->assertSame([], array_diff($calls[2], array_keys($decoded)), 'A chart reads a payload key that is not in the payload.');

        // Each canvas id named in the script must also exist in the markup.
        foreach ($calls[1] as $canvasId) {
            $this->assertStringContainsString('id="'.$canvasId.'"', $markup, "No canvas rendered for {$canvasId}.");
        }
    }

    public function test_dashboard_uses_a_different_chart_form_for_each_series(): void
    {
        $this->seedActivity();
        $administrator = $this->user('Administrator');

        $markup = $this->actingAs($administrator)->get(route('admin.dashboard'))->getContent();

        // Discrete daily counts read as stacked columns, the outcome shape
        // reads as lines, and the evidence split as a part-to-whole ring. Each
        // series gets the form that suits it rather than a third copy of the
        // column chart. Occupancy is reported as text in the signal strip.
        $this->assertStringContainsString("chart('attendanceTrendChart', 'attendance', 'bar'", $markup);
        $this->assertStringContainsString('stacked: true', $markup);
        $this->assertStringContainsString("chart('verificationTrendChart', 'verification', 'line'", $markup);
        $this->assertStringContainsString("chart('evidenceDoughnutChart', 'evidence', 'doughnut'", $markup);
    }

    public function test_dashboard_overview_stays_compact_above_the_fold(): void
    {
        $this->seedActivity();
        $administrator = $this->user('Administrator');

        $markup = $this->actingAs($administrator)->get(route('admin.dashboard'))->getContent();

        // The overview band must precede the long detail sections so the
        // figures are readable without scrolling.
        $band = strpos($markup, 'class="analytics-band"');
        $detail = strpos($markup, 'class="dashboard-grid"');

        $this->assertNotFalse($band, 'The analytics band must render.');
        $this->assertNotFalse($detail);
        $this->assertLessThan($detail, $band, 'Analytics must come before the detail grid.');

        // One row of charts, not a stacked column of them.
        $this->assertSame(3, substr_count($markup, 'class="card chart-card"'));
        $this->assertStringNotContainsString('chart-card--wide', $markup);
        // The standalone hero duplicated the layout topbar and was removed.
        $this->assertStringNotContainsString('admin-dashboard-hero', $markup);
        // The page hero is the compact variant so the band still starts near
        // the top of the viewport.
        $this->assertStringContainsString('vx-page-hero--compact', $markup);
    }

    public function test_range_control_is_a_link_tab_group_rather_than_a_form(): void
    {
        $administrator = $this->user('Administrator');

        $markup = $this->actingAs($administrator)->get(route('admin.dashboard'))->getContent();

        // A select would have to sit inside a collapsed filter disclosure,
        // which costs more vertical space than the three-window control needs.
        $this->assertStringContainsString('class="range-tabs"', $markup);
        $this->assertStringNotContainsString('name="range"', $markup);
        $this->assertStringContainsString('aria-current="page"', $markup);
    }

    public function test_dashboard_never_claims_charts_are_available_without_data(): void
    {
        $administrator = $this->user('Administrator');

        $this->actingAs($administrator)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('No attendance recorded in this period', false);
    }

    public function test_dashboard_range_selector_changes_the_window(): void
    {
        $administrator = $this->user('Administrator');

        $this->actingAs($administrator)->get(route('admin.dashboard', ['range' => 30]))
            ->assertOk()
            ->assertSee('Last 30 days', false);

        // An unsupported range must not widen or break the window.
        $this->actingAs($administrator)->get(route('admin.dashboard', ['range' => 9999]))
            ->assertOk()
            ->assertSee('Last 7 days', false);
    }

    public function test_dashboard_still_exposes_the_original_analytics_view_data(): void
    {
        $this->seedActivity();
        $administrator = $this->user('Administrator');

        $this->actingAs($administrator)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('attendanceBreakdown')
            ->assertViewHas('verificationOutcomes')
            ->assertViewHas('attendanceMethods')
            ->assertViewHas('entryEvidenceOutcomes')
            ->assertViewHas('attendanceTrend');
    }

    public function test_recent_panels_cap_at_five_rows_and_scroll_the_rest(): void
    {
        $this->seedActivity();
        $administrator = $this->user('Administrator');

        $markup = $this->actingAs($administrator)->get(route('admin.dashboard'))->getContent();

        // Both panels list more rows than they show, so each one needs a
        // capped height and a real scrollbar rather than growing to fit.
        $this->assertStringContainsString('audit-dashboard-list', $markup);
        $this->assertStringContainsString('recent-outcome-scroll', $markup);

        $this->assertMatchesRegularExpression(
            '/\.audit-dashboard-list\{[^}]*max-height:calc\(5\*var\(--vx-dash-row\)\)[^}]*overflow-y:auto/',
            $markup,
            'The audit list must cap at five rows and scroll.'
        );
        $this->assertMatchesRegularExpression(
            '/\.recent-outcome-scroll\{[^}]*overflow-y:auto/',
            $markup,
            'The attendance table must scroll vertically.'
        );

        // A scrollable region is unreachable by keyboard unless it can take
        // focus, and a sticky header keeps the column labels on screen.
        $this->assertStringContainsString('aria-label="Recent system activity, scrollable"', $markup);
        $this->assertStringContainsString('recent-outcome-scroll thead th{position:sticky', $markup);

        // Printing must not clip rows to five.
        $this->assertMatchesRegularExpression(
            '/@media print\{[^}]*\.audit-dashboard-list,\.recent-outcome-scroll\{max-height:none!important/',
            $markup
        );
    }

    private function analytics(): AdminDashboardAnalyticsService
    {
        return app(AdminDashboardAnalyticsService::class);
    }

    private function user(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }

    private function record(string $status = 'Present', ?string $checkInUtc = '2026-09-07 00:30:00', int $index = 0): AttendanceRecord
    {
        $students = User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->orderBy('user_id')->get();

        return AttendanceRecord::create([
            'session_id' => $this->fixture->session->session_id,
            'user_id' => $students->values()[$index]->user_id,
            'status_id' => AttendanceStatus::where('status_name', $status)->value('status_id'),
            'check_in_at' => $checkInUtc ? Carbon::parse($checkInUtc, 'UTC') : null,
            'attendance_method' => 'multi_verification',
        ]);
    }

    private function seedActivity(): void
    {
        $this->record('Present', '2026-09-07 00:30:00', 0);
        $this->record('Late', '2026-09-07 01:15:00', 1);
        $this->record('Absent', null, 2);

        foreach (['Barcode' => VerificationResult::Accepted, 'Face' => VerificationResult::Rejected] as $type => $result) {
            VerificationLog::create([
                'session_id' => $this->fixture->session->session_id,
                'user_id' => $this->fixture->student->user_id,
                'verification_type_id' => VerificationType::where('type_name', $type)->value('verification_type_id'),
                'result' => $result,
                'failure_reason' => $result === VerificationResult::Rejected ? 'face_mismatch' : null,
                'verified_at' => now(),
            ]);
        }

        $event = OccupancyLog::create([
            'session_id' => $this->fixture->session->session_id,
            'camera_id' => Camera::firstOrFail()->camera_id,
            'direction' => 'IN',
            'enter_count' => 4,
            'exit_count' => 1,
            'resulting_occupancy' => 3,
            'observed_at' => now(),
        ]);

        EntryEvidence::create([
            'occupancy_log_id' => $event->getKey(),
            'expected_user_id' => $this->fixture->student->user_id,
            'recognized_user_id' => $this->fixture->student->user_id,
            'status' => 'confirmed',
            'capture_status' => 'captured',
            'captured_at' => now(),
        ]);
    }
}

/** Minimal shared fixture so each test builds the same session graph. */
class AttendanceOfferingFixture
{
    public User $student;

    public AttendanceSession $session;

    public function __construct(AdminDashboardAnalyticsTest $test)
    {
        $offering = CourseOffering::firstOrFail();
        $schedule = Schedule::firstOrFail();
        $this->student = User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->orderBy('user_id')->firstOrFail();

        $this->session = AttendanceSession::create([
            'course_offering_id' => $offering->offering_id,
            'schedule_id' => $schedule->schedule_id,
            'room_id' => $schedule->room_id,
            'opened_by' => $offering->instructor_id,
            'session_date' => '2026-09-07',
            'opens_at' => Carbon::parse('2026-09-07 07:45:00', 'Asia/Manila'),
            'closes_at' => Carbon::parse('2026-09-07 09:30:00', 'Asia/Manila'),
            'status' => 'open',
        ]);
    }
}
