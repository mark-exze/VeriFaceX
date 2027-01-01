<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BulkInstructorTest extends TestCase
{
    use RefreshDatabase;

    public function test_bulk_status_is_role_scoped_and_preserves_accounts(): void
    {
        $this->seed();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $teacher = User::whereHas('role', fn ($q) => $q->where('role_name', 'Instructor'))->firstOrFail();
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $url = route('admin.faculty.bulk-status');
        $this->actingAs($teacher)->putJson($url, ['instructor_ids' => [$teacher->user_id], 'status' => 'Inactive'])->assertForbidden();
        $this->actingAs($admin)->putJson($url, ['instructor_ids' => [$teacher->user_id, $student->user_id], 'status' => 'Inactive'])->assertUnprocessable();
        $this->assertSame('Active', $teacher->fresh()->status);
        $hash = $teacher->password;
        $this->confirmedMutation('PUT', $url, ['instructor_ids' => [$teacher->user_id], 'status' => 'Inactive'])->assertRedirect()->assertSessionHas('success');
        $this->assertSame('Inactive', $teacher->fresh()->status);
        $this->assertSame($hash, $teacher->fresh()->password);
        $this->confirmedMutation('PUT', $url, ['instructor_ids' => [$teacher->user_id], 'status' => 'Active'])->assertRedirect();
        $this->assertSame('Active', $teacher->fresh()->status);
        $this->putJson($url, ['instructor_ids' => [], 'status' => 'Inactive'])->assertUnprocessable();
    }
}
