<?php

namespace Tests\Feature;

use App\Models\PasswordChangeRequest;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordChangeApprovalPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::whereHas('role', fn ($role) => $role->where('role_name', 'Administrator'))->firstOrFail();
        $this->student = User::whereHas('role', fn ($role) => $role->where('role_name', 'Student'))->firstOrFail();
    }

    private function requestFor(User $student, string $status = 'pending'): PasswordChangeRequest
    {
        return $student->passwordChangeRequests()->create(['status' => $status, 'requested_at' => now()]);
    }

    public function test_page_lists_pending_requests_and_supports_status_and_student_search(): void
    {
        $pending = $this->requestFor($this->student);
        $this->requestFor($this->student, 'used');
        $response = $this->actingAs($this->admin)->get(route('admin.password-change-approvals.index'))
            ->assertOk()->assertSee('Password Approvals')->assertSee($this->student->university_id)
            ->assertViewHas('pendingCount', 1)->assertViewHas('requests', fn ($requests) => $requests->total() === 1 && $requests->first()->is($pending));
        $response->assertSee('Monitoring &amp; Records', false)->assertSee('data-confirm-title="Approve password change?"', false)
            ->assertSee('data-confirm-title="Reject password change?"', false)->assertSee('aria-label="Password request summary"', false)
            ->assertDontSee('class="alert alert-success"', false);
        if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
            file_put_contents($directory.'/password-approvals-pending.html', $response->getContent());
        }
        $this->get(route('admin.password-change-approvals.index', ['status' => 'used', 'search' => $this->student->university_id]))
            ->assertOk()->assertViewHas('requests', fn ($requests) => $requests->total() === 1 && $requests->first()->status === 'used');
        $empty = $this->get(route('admin.password-change-approvals.index', ['search' => 'NoSuchStudent999']))
            ->assertOk()->assertSee('No password change requests match these filters.');
        if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
            file_put_contents($directory.'/password-approvals-empty.html', $empty->getContent());
        }
    }

    public function test_individual_review_records_actor_and_does_not_overwrite_an_existing_decision(): void
    {
        $pending = $this->requestFor($this->student);
        $hash = $this->student->password;
        $this->actingAs($this->admin)->post(route('admin.password-change-approvals.approve', $pending))->assertRedirect();
        $this->assertSame('approved', $pending->fresh()->status);
        $this->assertSame($this->admin->getKey(), $pending->fresh()->reviewed_by);
        $this->assertNotNull($pending->fresh()->reviewed_at);
        $this->post(route('admin.password-change-approvals.reject', $pending))->assertRedirect();
        $this->assertSame('approved', $pending->fresh()->status);
        $this->assertSame(1, SystemLog::where('action', 'password-change-requests.approved')->count());
        $this->assertSame($hash, $this->student->fresh()->password);
        $second = $this->requestFor($this->student);
        $this->post(route('admin.password-change-approvals.reject', $second))->assertRedirect();
        $this->assertSame('rejected', $second->fresh()->status);
    }

    public function test_bulk_action_approves_all_pending_student_requests_only_and_empty_retry_is_safe(): void
    {
        $first = $this->requestFor($this->student);
        $second = $this->requestFor($this->student);
        $used = $this->requestFor($this->student, 'used');
        $invalid = $this->requestFor($this->admin);
        $this->actingAs($this->admin)->post(route('admin.password-change-approvals.approve-all'))->assertRedirect();
        $this->assertSame('approved', $first->fresh()->status);
        $this->assertSame('approved', $second->fresh()->status);
        $this->assertSame('used', $used->fresh()->status);
        $this->assertSame('pending', $invalid->fresh()->status);
        $this->post(route('admin.password-change-approvals.approve-all'))->assertRedirect();
        $this->assertSame(1, SystemLog::where('action', 'password-change-requests.approved')->count());
    }

    public function test_students_cannot_access_page_or_review_requests(): void
    {
        $pending = $this->requestFor($this->student);
        $this->actingAs($this->student)->get(route('admin.password-change-approvals.index'))->assertForbidden();
        $this->post(route('admin.password-change-approvals.approve', $pending))->assertForbidden();
        $this->post(route('admin.password-change-approvals.reject', $pending))->assertForbidden();
        $this->post(route('admin.password-change-approvals.approve-all'))->assertForbidden();
        $this->assertSame('pending', $pending->fresh()->status);
    }
}
