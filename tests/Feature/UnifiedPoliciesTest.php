<?php

namespace Tests\Feature;

use Tests\TestCase;

class UnifiedPoliciesTest extends TestCase
{
    public function test_signin_refinement_preserves_form_and_branding(): void
    {
        $response = $this->get(route('login'))->assertOk()->assertSee('login-brand')->assertSee('signin-symbol')
            ->assertSee('autocomplete="username"', false)->assertSee('autocomplete="current-password"', false)
            ->assertSee('id="loginForm"', false)->assertSee('Consent-based biometric enrollment');
        if ($fixture = getenv('SIGNIN_FIXTURE')) {
            file_put_contents($fixture, $response->getContent());
        }
    }

    public function test_public_policy_pages_share_footer_and_current_workflow_content(): void
    {
        foreach (['privacy' => 'Privacy Policy', 'terms' => 'Terms of Use'] as $route => $title) {
            $response = $this->get(route($route))->assertOk()->assertSee($title)
                ->assertSee('vx-system-footer')->assertSee(route('privacy'), false)->assertSee(route('terms'), false)
                ->assertSee('November 8, 2026')->assertDontSee('support@vsu.edu.ph');
            $response->assertSee('data-policy-dialog="privacy"', false)->assertSee('data-policy-dialog="terms"', false)
                ->assertSee('dialog.showModal()', false)->assertSee('id="vx-policy-privacy"', false)->assertDontSee('vx-footer-mark');
            if ($directory = getenv('POLICY_FIXTURE_DIR')) {
                file_put_contents($directory.'/'.$route.'.html', $response->getContent());
            }
        }
        $this->get(route('privacy'))->assertSee('raw face images are not synchronized')->assertSee('Archive is recoverable');
        $this->get(route('terms'))->assertSee('does not by itself confirm laboratory delivery')->assertDontSee('irrevocably');
    }

    public function test_portals_login_and_landing_reuse_one_footer(): void
    {
        foreach (['layouts/admin', 'layouts/instructor', 'layouts/student', 'login', 'welcome'] as $view) {
            $source = file_get_contents(resource_path('views/'.$view.'.blade.php'));
            $this->assertSame(1, substr_count($source, '<x-system-footer'), $view);
        }
        $this->get(route('landing'))->assertOk()->assertSee('vx-landing-footer')->assertSee('Contact &amp; Policies', false)
            ->assertSee('BS Information Technology Capstone Project')->assertSee('data-policy-dialog="privacy"', false)
            ->assertSee('id="vx-policy-terms"', false)->assertDontSee('vx-system-footer');
    }
}
