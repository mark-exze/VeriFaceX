<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeroNavigationAlignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_and_academics_wrap_breadcrumbs_consistently(): void
    {
        $this->seed();
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail());
        foreach (['admin.dashboard', 'admin.academics'] as $route) {
            $html = $this->get(route($route))->assertOk()->getContent();
            $this->assertMatchesRegularExpression('/<div class="admin-navigation-row">\\s*<nav class="admin-breadcrumbs"/', $html);
            $this->assertStringContainsString('vx-page-hero', $html);
        }
    }
}
