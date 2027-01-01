<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonitoringWorkspacePresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_monitoring_destinations_share_navigation_and_context_even_without_observations(): void
    {
        $this->seed();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $this->actingAs($admin);
        $destinations = ['admin.face-enrollment', 'admin.face-reenrollment-requests.index', 'admin.password-change-approvals.index', 'admin.live-monitoring.index', 'admin.attendance-logs', 'admin.verification-activity', 'admin.occupancy-logs'];
        foreach ($destinations as $route) {
            $response = $this->get(route($route, $route === 'admin.reports' ? ['report' => 'audit'] : []))->assertOk();
            $html = $response->getContent();
            $document = new DOMDocument;
            $previous = libxml_use_internal_errors(true);
            $document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $xpath = new DOMXPath($document);
            $this->assertCount(1, $xpath->query('//nav[@aria-label="Monitoring and record sections"]'), $route);
            $this->assertCount(7, $xpath->query('//nav[@aria-label="Monitoring and record sections"]/a'), $route);
            $this->assertCount(1, $xpath->query('//nav[@aria-label="Monitoring and record sections"]/a[@aria-current="page"]'), $route);
            $this->assertCount(1, $xpath->query('//h1'), $route);
            $this->assertCount(1, $xpath->query('//nav[@aria-label="Breadcrumb"]//a[@href="'.route('admin.operations').'"]'), $route);
            $this->assertStringContainsString('monitoring-workspace', $html);
            $this->assertCount(1, $xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " monitoring-content-panel ")]'), $route);
            $this->assertCount(1, $xpath->query('//nav[@aria-label="Monitoring and record sections"]/following-sibling::*[1][contains(@class,"monitoring-content-panel")]'), $route);
            $this->assertCount(0, $xpath->query('//nav[@aria-label="Monitoring and record sections"]/a[contains(.,"Operational Attention") or contains(.,"System Activity")]'), $route);
            $this->assertStringNotContainsString('Back to Dashboard</span>', $html);
            if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
                file_put_contents($directory.'/monitoring-'.str_replace('.', '-', $route).'.html', $html);
            }
        }
        $this->get(route('admin.reports', ['report' => 'audit']))->assertOk()->assertSee('System Audit Trail')->assertDontSee('aria-label="Monitoring and record sections"', false);
        $response = $this->get(route('admin.operations'))->assertOk()->assertSee('Monitoring &amp; Records', false);
        if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
            file_put_contents($directory.'/monitoring-overview.html', $response->getContent());
        }
        $this->assertSame(7, substr_count($response->getContent(), 'class="hub-card"'));
    }

    public function test_capture_controls_and_privacy_safeguards_remain_available(): void
    {
        $this->seed();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $this->actingAs($admin)->get(route('admin.face-enrollment'))->assertOk()
            ->assertSee('Consent prerequisite')->assertSee('approved external process')
            ->assertSee('data-pose-step="0"', false)->assertSee('data-pose-step="1"', false)->assertSee('data-pose-step="2"', false)
            ->assertSee('id="enrollmentVideo"', false)->assertSee('aria-live="polite"', false);
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $this->actingAs($student)->get(route('admin.face-enrollment'))->assertForbidden();
        $this->get(route('admin.operational-attention'))->assertForbidden();
    }
}
