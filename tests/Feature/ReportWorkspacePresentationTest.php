<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportWorkspacePresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_reports_share_title_tabs_metrics_and_explicit_print_scope(): void
    {
        $this->seed();
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail());
        foreach (['attendance' => 4, 'sessions' => null, 'audit' => 6] as $type => $metricCount) {
            $response = $this->get(route('admin.reports', ['report' => $type]))->assertOk()
                ->assertSee('VeriFaceX Reports')->assertSee('Home')->assertSee('report-content--'.$type)
                ->assertSee('Print includes this page only')->assertSee('Generated:')
                ->assertSee('name="report" value="'.$type.'"', false)
                ->assertDontSee('monitoring-metrics');
            $html = $response->getContent();
            if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
                file_put_contents($directory.'/admin-reports-'.$type.'-layout.html', $html);
            }
            preg_match('/<nav class="report-tabs.*?<\/nav>/s', $html, $navigation);
            $this->assertSame(3, substr_count($navigation[0], '<a '));
            $this->assertSame(1, substr_count($navigation[0], 'aria-current="page"'));
            $this->assertSame(1, substr_count($html, 'class="report-metrics"'));
            if ($metricCount) {
                $this->assertCount($metricCount, $response->viewData('metrics'));
            }
        }
        $css = file_get_contents(resource_path('css/admin-reports.css'));
        $this->assertStringContainsString('@media print', $css);
        $this->assertStringContainsString('repeat(6,minmax(0,1fr))', $css);
    }
}
