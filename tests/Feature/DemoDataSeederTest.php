<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Reporting\AdminDashboardAnalyticsService;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_is_comprehensive_and_idempotent(): void
    {
        $this->seed();
        $this->seed(DemoDataSeeder::class);

        $firstCounts = $this->demoCounts();

        $this->seed(DemoDataSeeder::class);

        $this->assertSame($firstCounts, $this->demoCounts());
        $this->assertGreaterThanOrEqual(3, $firstCounts['instructors']);
        $this->assertGreaterThanOrEqual(40, $firstCounts['students']);
        $this->assertGreaterThanOrEqual(9, $firstCounts['courses']);
        $this->assertGreaterThanOrEqual(9, $firstCounts['offerings']);
        $this->assertSame(1, $firstCounts['rooms']);
        $this->assertSame(2, $firstCounts['cameras']);
        $studentNames = DB::table('users')
            ->join('roles', 'roles.role_id', '=', 'users.role_id')
            ->where('roles.role_name', 'Student')
            ->where('users.email', 'like', 'demo.student.%')
            ->get(['first_name', 'middle_name', 'last_name'])
            ->map(fn ($student) => implode('|', [$student->first_name, $student->middle_name, $student->last_name]));
        $this->assertSame(40, $studentNames->unique()->count());
        $this->assertGreaterThan(0, $firstCounts['attendance_records']);
        $this->assertGreaterThan(0, $firstCounts['verification_logs']);
        $this->assertGreaterThan(0, $firstCounts['occupancy_logs']);
        $this->assertGreaterThan(0, $firstCounts['entry_evidences']);
        $this->assertDatabaseHas('users', ['email' => 'dev.admin@vsu.edu.ph']);
        $this->assertDatabaseHas('attendance_statuses', ['status_name' => 'Present']);
        $this->assertDatabaseHas('attendance_statuses', ['status_name' => 'Late']);
        $this->assertDatabaseHas('attendance_statuses', ['status_name' => 'Absent']);
        $this->assertDatabaseMissing('attendance_statuses', ['status_name' => 'Excused']);
        foreach (['Present', 'Late', 'Absent'] as $status) {
            $this->assertGreaterThan(0, DB::table('attendance_records')
                ->join('attendance_statuses', 'attendance_statuses.status_id', '=', 'attendance_records.status_id')
                ->where('attendance_statuses.status_name', $status)
                ->count());
        }
        foreach (['multi_verification', 'barcode', 'face', 'manual'] as $method) {
            $this->assertGreaterThan(0, DB::table('attendance_records')->where('attendance_method', $method)->count());
        }
        foreach (['accepted', 'rejected', 'error'] as $result) {
            $this->assertGreaterThan(0, DB::table('verification_logs')->where('result', $result)->count());
        }
        foreach (['scheduled', 'open', 'closed', 'cancelled'] as $status) {
            $this->assertGreaterThan(0, DB::table('attendance_sessions')->where('status', $status)->count());
        }
        foreach (['confirmed', 'mismatch', 'visual_only', 'capture_unavailable'] as $status) {
            $this->assertGreaterThan(0, DB::table('entry_evidences')->where('status', $status)->count());
        }
        $this->assertGreaterThan(0, DB::table('verification_logs')->whereNull('session_id')->count());
        $this->assertGreaterThan(0, DB::table('verification_logs')->where('failure_reason', 'face_mismatch')->count());

        $administrator = User::query()
            ->whereHas('role', fn ($roles) => $roles->where('role_name', 'Administrator'))
            ->firstOrFail();
        $this->actingAs($administrator)
            ->get(route('admin.students'))
            ->assertOk()
            ->assertSee('class="vx-pagination"', false)
            ->assertSee('Showing <strong>1</strong> to <strong>25</strong>', false)
            ->assertDontSee('pagination--tailwind');
    }

    public function test_demo_history_covers_every_dashboard_range_inside_campus_hours(): void
    {
        $this->seed();
        $this->seed(DemoDataSeeder::class);

        $analytics = app(AdminDashboardAnalyticsService::class);

        // The dashboard offers 7, 30, and 90 day tabs. A seeder that only
        // writes a week of history leaves the other two almost entirely empty,
        // which reads as a broken chart rather than a quiet campus.
        foreach (AdminDashboardAnalyticsService::RANGES as $days) {
            $summary = $analytics->summarize($days);

            $this->assertSame($days, $summary['range']['days']);
            $this->assertSame($days, $summary['attendance']['trend']->count());

            // Sunday has no classes; no other weekday may be empty.
            $unexpectedGaps = $summary['attendance']['trend']
                ->filter(fn ($day) => $day['total'] === 0)
                ->reject(fn ($day) => $day['weekday'] === 'Sun')
                ->count();
            $this->assertSame(0, $unexpectedGaps, "The {$days} day range should only be empty on Sundays.");

            $this->assertGreaterThan(0, $summary['verification']['total']);
            $this->assertGreaterThan(0, $summary['occupancy']['events']);
            $this->assertGreaterThan(0, $summary['attendance']['peakHours']->count());
            $this->assertGreaterThan(0, $summary['attendance']['records']);

            // A believable mix: mostly present, with late and absent both
            // present enough to be visible in a three-series chart.
            $breakdown = $summary['attendance']['breakdown'];
            $this->assertGreaterThan($breakdown['Late'], $breakdown['Present']);
            $this->assertGreaterThan(0, $breakdown['Late']);
            $this->assertGreaterThan(0, $breakdown['Absent']);
        }

        // Timestamps are stored in UTC and the dashboard converts them back to
        // the academic timezone. Writing a naive wall-clock time would put an
        // 8 AM class on the 4 PM bar instead.
        $hours = $analytics->summarize(90)['attendance']['peakHours']->pluck('hour');
        $this->assertNotEmpty($hours);
        foreach ($hours as $hour) {
            $this->assertGreaterThanOrEqual(7, $hour, 'Classes should not start before 7 AM campus time.');
            $this->assertLessThanOrEqual(17, $hour, 'Classes should not run past 5 PM campus time.');
        }
    }

    public function test_demo_history_spans_the_full_ninety_day_window(): void
    {
        $this->seed();
        $this->seed(DemoDataSeeder::class);

        $first = DB::table('attendance_sessions')->min('session_date');
        $last = DB::table('attendance_sessions')->max('session_date');
        $span = Carbon::parse($first)->diffInDays(Carbon::parse($last));

        // HISTORY_DAYS is 90, but sessions only land on meeting weekdays, so a
        // handful of days are legitimately empty. Anything much narrower than
        // the widest dashboard tab would leave it half blank.
        $this->assertGreaterThanOrEqual(80, $span, 'Demo sessions should span most of the 90 day window.');

        $analytics = app(AdminDashboardAnalyticsService::class);
        $week = $analytics->summarize(7);
        $term = $analytics->summarize(90);

        $this->assertGreaterThan($week['attendance']['records'], $term['attendance']['records']);
        $this->assertGreaterThan($week['verification']['total'], $term['verification']['total']);
        $this->assertGreaterThan($week['occupancy']['events'], $term['occupancy']['events']);
    }

    public function test_every_chart_series_carries_data_across_the_full_range(): void
    {
        $this->seed();
        $this->seed(DemoDataSeeder::class);

        $analytics = app(AdminDashboardAnalyticsService::class);

        foreach (AdminDashboardAnalyticsService::RANGES as $days) {
            $summary = $analytics->summarize($days);
            $label = "{$days} day range";

            // A chart series that is all zeros renders as a flat line, which
            // reads as "no activity" rather than "we did not record this".
            foreach (['present', 'late', 'absent'] as $series) {
                $this->assertGreaterThan(
                    0,
                    $summary['attendance']['trend']->sum($series),
                    "The attendance {$series} series is empty for the {$label}."
                );
            }
            foreach (['accepted', 'rejected', 'error'] as $series) {
                $this->assertGreaterThan(
                    0,
                    $summary['verification']['trend']->sum($series),
                    "The verification {$series} series is empty for the {$label}."
                );
            }
            foreach (['Confirmed', 'Mismatch', 'Visual Only', 'Unavailable'] as $outcome) {
                $this->assertGreaterThan(
                    0,
                    $summary['occupancy']['evidence'][$outcome] ?? 0,
                    "The {$outcome} evidence slice is empty for the {$label}."
                );
            }

            // Both capture channels and all four attendance methods should be
            // represented, otherwise the breakdowns silently drop categories.
            $this->assertCount(2, $summary['verification']['channels']->filter()->all());
            $this->assertCount(4, $summary['attendance']['methods']->filter()->all());

            // Off-schedule checks are reported per range. If every stray check
            // were written "now", this figure would be identical on all three
            // tabs and read as a metric that never updates.
            $this->assertGreaterThan(0, $summary['verification']['offSchedule'], "No off-schedule checks in the {$label}.");
            $this->assertGreaterThan(0, $summary['verification']['faceMismatches'], "No face mismatches in the {$label}.");
        }

        $offSchedule = array_map(
            fn (int $days) => $analytics->summarize($days)['verification']['offSchedule'],
            AdminDashboardAnalyticsService::RANGES
        );

        $this->assertSame($offSchedule, array_values(array_unique($offSchedule)), 'Off-schedule checks should differ per range, not be constant.');
        $this->assertGreaterThan($offSchedule[0], $offSchedule[2], 'The 90 day range should report more off-schedule checks than the 7 day range.');
    }

    /** @return array<string, int> */
    private function demoCounts(): array
    {
        return [
            'instructors' => DB::table('users')->join('roles', 'roles.role_id', '=', 'users.role_id')->where('roles.role_name', 'Instructor')->count(),
            'students' => DB::table('users')->join('roles', 'roles.role_id', '=', 'users.role_id')->where('roles.role_name', 'Student')->count(),
            'courses' => DB::table('courses')->count(),
            'rooms' => DB::table('rooms')->count(),
            'cameras' => DB::table('cameras')->count(),
            'offerings' => DB::table('course_offerings')->count(),
            'schedules' => DB::table('schedules')->count(),
            'enrollments' => DB::table('enrollments')->count(),
            'attendance_sessions' => DB::table('attendance_sessions')->count(),
            'attendance_records' => DB::table('attendance_records')->count(),
            'verification_logs' => DB::table('verification_logs')->count(),
            'occupancy_logs' => DB::table('occupancy_logs')->count(),
            'entry_evidences' => DB::table('entry_evidences')->count(),
        ];
    }
}
