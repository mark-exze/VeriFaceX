<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class LogoutExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_role_logout_invalidates_the_session_and_redirects_to_login(): void
    {
        $this->seed();
        foreach (['Administrator' => 'admin.dashboard', 'Instructor' => 'instructor.dashboard', 'Student' => 'student.dashboard'] as $role => $dashboard) {
            $user = User::whereHas('role', fn ($roles) => $roles->where('role_name', $role))->firstOrFail();
            $this->actingAs($user)->get(route($dashboard))->assertOk()
                ->assertHeader('Cache-Control', 'max-age=0, must-revalidate, no-store, private')
                ->assertSee('event.persisted', false);
            $this->post(route('logout'))->assertRedirect(route('login'));
            $this->assertGuest();
            $this->get(route($dashboard))->assertRedirect(route('login'));
        }
    }

    public function test_role_layouts_use_native_logout_form_submission(): void
    {
        $this->seed();
        $administrator = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Administrator'))->firstOrFail();

        $this->actingAs($administrator)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee("document.getElementById('logout-form').requestSubmit();", false);
    }

    public function test_admin_account_menu_exposes_logout_without_legacy_dropdown(): void
    {
        $this->seed();
        $administrator = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Administrator'))->firstOrFail();
        $response = $this->actingAs($administrator)->get(route('admin.dashboard'));

        $response->assertOk()
            ->assertSee('admin-account-menu', false)->assertSee('Super Administrator account menu')->assertSee('Logout')
            ->assertDontSee('toggleDropdown', false);
    }

    public function test_admin_profile_section_and_routes_are_removed(): void
    {
        $this->seed();
        $administrator = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Administrator'))->firstOrFail();

        $this->actingAs($administrator)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('My Profile')
            ->assertDontSee('ri-user-settings-line');

        $this->assertFalse(Route::has('admin.profile'));
        $this->assertFalse(Route::has('admin.profile.update'));
    }
}
