<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SharedFilterBehaviorTest extends TestCase
{
    use RefreshDatabase;

    public function test_rendered_filter_pages_across_roles(): void
    {
        $this->seed();
        $pages = [
            'Administrator' => ['admin.students', 'admin.faculty', 'admin.schedules', 'admin.enrollments', 'admin.attendance-logs', 'admin.verification-activity', 'admin.reports'],
            'Instructor' => ['instructor.attendance-sessions.index'],
            'Student' => ['student.attendance.history'],
        ];
        foreach ($pages as $role => $routes) {
            $this->actingAs(User::whereHas('role', fn ($q) => $q->where('role_name', $role))->firstOrFail());
            foreach ($routes as $route) {
                $response = $this->get(route($route))->assertOk()->assertSee('data-filter-panel', false);
                if ($directory = getenv('FILTER_UI_SNAPSHOTS')) {
                    file_put_contents($directory.'/'.$route.'.html', $response->getContent());
                }
            }
        }
    }

    public function test_empty_filters_are_not_marked_applied_and_real_filters_keep_collapsed_controls(): void
    {
        $this->seed();
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail());
        $empty = $this->get(route('admin.schedules', ['status' => '', 'room_id' => '']))->assertOk()->getContent();
        $this->assertStringNotContainsString('vx-filter-applied', preg_replace('/<style\b[^>]*>.*?<\/style>/s', '', $empty));
        $this->get(route('admin.schedules', ['status' => 'Active']))->assertOk()->assertSee('vx-filter-applied')->assertDontSee('data-filter-panel  open', false);
    }

    public function test_end_only_dates_work_and_reversed_ranges_are_rejected(): void
    {
        $this->seed();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $this->actingAs($admin);
        foreach (['admin.attendance-logs', 'admin.verification-activity'] as $route) {
            $this->getJson(route($route, ['date_to' => '2026-11-08']))->assertOk();
            $this->getJson(route($route, ['date_from' => '2026-11-09', 'date_to' => '2026-11-08']))->assertUnprocessable();
        }
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail());
        $this->getJson(route('student.attendance.history', ['date_to' => '2026-11-08']))->assertOk();
    }
}
