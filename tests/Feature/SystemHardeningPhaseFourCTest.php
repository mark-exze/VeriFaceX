<?php

namespace Tests\Feature;

use App\Http\Middleware\AutoLoginDemo;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemHardeningPhaseFourCTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_web_responses_include_baseline_security_headers(): void
    {
        $this->get(route('landing'))->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_an_authenticated_account_is_signed_out_when_it_becomes_inactive(): void
    {
        $administrator = User::whereHas('role', fn ($query) => $query->where('role_name', 'Administrator'))->firstOrFail();
        $this->actingAs($administrator);
        $administrator->update(['status' => 'Inactive']);

        $this->get(route('admin.dashboard'))->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Your account is inactive. Please contact the Administrator.');
        $this->assertGuest();
    }

    public function test_inactive_api_session_receives_safe_unauthorized_response(): void
    {
        $instructor = User::whereHas('role', fn ($query) => $query->where('role_name', 'Instructor'))->firstOrFail();
        $this->actingAs($instructor);
        $instructor->update(['status' => 'Inactive']);

        $this->postJson(route('api.attendance.barcode'), [])->assertUnauthorized()
            ->assertExactJson(['message' => 'This account is inactive.'])
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertGuest();
    }

    public function test_removed_demo_and_legacy_biometric_endpoints_are_unavailable(): void
    {
        $this->assertFalse(class_exists(AutoLoginDemo::class));
        $this->postJson('/api/user/face-descriptor')->assertNotFound();
        $this->getJson('/api/attendance/descriptors')->assertNotFound();
        $this->postJson('/api/attendance/face')->assertNotFound();
    }

    public function test_role_middleware_does_not_trust_role_ids_from_requests(): void
    {
        $student = User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->firstOrFail();
        $administratorRole = Role::where('role_name', 'Administrator')->firstOrFail();

        $this->actingAs($student)->get(route('admin.operational-attention', ['role_id' => $administratorRole->role_id]))
            ->assertForbidden();
    }
}
