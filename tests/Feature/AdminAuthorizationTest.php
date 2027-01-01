<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function userWithRole(string $roleName): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $roleName))->firstOrFail();
    }

    public function test_unauthenticated_user_is_redirected_from_admin_routes(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_student_and_instructor_are_forbidden_from_admin_routes(): void
    {
        $this->actingAs($this->userWithRole('Student'))->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($this->userWithRole('Instructor'))->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_administrator_can_access_admin_routes(): void
    {
        $this->actingAs($this->userWithRole('Administrator'))->get(route('admin.dashboard'))->assertOk();
    }

    public function test_second_administrator_login_is_blocked_and_reported(): void
    {
        $administrator = $this->userWithRole('Administrator');
        $administrator->update(['password' => 'Synthetic-Admin-123!']);
        DB::table('sessions')->insert([
            'id' => 'other-browser',
            'user_id' => $administrator->getKey(),
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);

        $this->from(route('login'))->withHeader('User-Agent', 'Synthetic browser')
            ->post(route('login'), ['login' => $administrator->email, 'password' => 'Synthetic-Admin-123!'])
            ->assertRedirect(route('login'))->assertSessionHas('error');
        $this->assertGuest();
        $this->assertDatabaseHas('sessions', ['id' => 'other-browser']);
        $this->assertDatabaseHas('student_notifications', [
            'user_id' => $administrator->getKey(),
            'kind' => 'security',
            'title' => 'Second administrator sign-in blocked',
        ]);
    }

    public function test_expired_administrator_session_allows_a_new_login(): void
    {
        $administrator = $this->userWithRole('Administrator');
        $administrator->update(['password' => 'Synthetic-Admin-123!']);
        DB::table('sessions')->insert([
            'id' => 'closed-browser',
            'user_id' => $administrator->getKey(),
            'payload' => '',
            'last_activity' => now()->subSeconds(min(config('session.administrator_heartbeat_timeout'), config('session.lifetime') * 60) + 1)->timestamp,
        ]);

        $this->post(route('login'), ['login' => $administrator->email, 'password' => 'Synthetic-Admin-123!'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($administrator);
    }

    public function test_admin_crud_routes_use_route_middleware_as_authorization_boundary(): void
    {
        $payload = ['course_code' => 'IT 498', 'course_title' => 'Restricted Course', 'units' => 3, 'lecture_hours' => 2, 'laboratory_hours' => 3, 'year_level' => 4, 'term' => 'First Semester'];

        $this->actingAs($this->userWithRole('Student'))->post(route('admin.courses.store'), $payload)->assertForbidden();
        $this->assertDatabaseMissing('courses', ['course_code' => 'IT 498']);

        $this->actingAs($this->userWithRole('Administrator'))->post(route('admin.courses.store'), $payload)->assertRedirect();
        $this->assertDatabaseHas('courses', ['course_code' => 'IT 498']);
    }

    public function test_dashboard_uses_frozen_schema_course_code(): void
    {
        Course::create(['course_code' => 'IT 499', 'course_title' => 'Dashboard Compatibility']);

        $this->actingAs($this->userWithRole('Administrator'))
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('IT 499');
    }
}
