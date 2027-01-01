<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StudentPasswordChangeWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_temporary_password_change_then_admin_approved_later_change(): void
    {
        $this->seed();
        $student = $this->student();
        $admin = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Administrator'))->firstOrFail();

        $this->actingAs($student)->post(route('student.profile.change-password'), [
            'current_password' => 'TempPass1!',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ])->assertSessionHasErrors('password');

        $this->post(route('student.profile.change-password'), [
            'current_password' => 'TempPass1!',
            'password' => 'BetterPass2!',
            'password_confirmation' => 'BetterPass2!',
        ])->assertRedirect();
        $this->assertTrue(Hash::check('BetterPass2!', $student->fresh()->password));
        $this->assertFalse($student->fresh()->must_change_password);

        $this->post(route('student.profile.change-password'), [
            'current_password' => 'BetterPass2!',
            'password' => 'AnotherPass3!',
            'password_confirmation' => 'AnotherPass3!',
        ])->assertForbidden();

        $this->post(route('student.profile.password-change-request'))->assertRedirect();
        $request = $student->passwordChangeRequests()->where('status', 'pending')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.students.password-request.approve', $student))->assertRedirect();
        $this->assertSame('approved', $request->fresh()->status);

        $this->actingAs($student)->post(route('student.profile.change-password'), [
            'current_password' => 'BetterPass2!',
            'password' => 'AnotherPass3!',
            'password_confirmation' => 'AnotherPass3!',
        ])->assertRedirect();
        $this->assertTrue(Hash::check('AnotherPass3!', $student->fresh()->password));
        $this->assertSame('used', $request->fresh()->status);
    }

    public function test_first_change_without_temporary_flag_bypasses_approval_and_closes_old_pending_request(): void
    {
        $this->seed();
        $student = $this->student();
        $student->update(['must_change_password' => false]);
        $pending = $student->passwordChangeRequests()->create(['status' => 'pending', 'requested_at' => now()]);
        $this->actingAs($student)->get(route('student.profile'))
            ->assertOk()->assertSee('Your first password change does not require Administrator approval.')
            ->assertSee('name="current_password"', false)->assertDontSee('Request pending');
        $this->post(route('student.profile.password-change-request'))->assertUnprocessable();
        $payload = ['current_password' => 'TempPass1!', 'password' => 'BetterPass2!', 'password_confirmation' => 'BetterPass2!'];
        $this->post(route('student.profile.change-password'), [...$payload, 'current_password' => 'Incorrect1!'])
            ->assertSessionHasErrors('current_password');
        $this->assertNull($student->fresh()->password_changed_at);
        $this->assertSame('pending', $pending->fresh()->status);
        $this->post(route('student.profile.change-password'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('BetterPass2!', $student->fresh()->password));
        $this->assertNotNull($student->fresh()->password_changed_at);
        $this->assertSame('used', $pending->fresh()->status);
        $this->post(route('student.profile.change-password'), [...$payload, 'current_password' => 'BetterPass2!'])->assertForbidden();
    }

    public function test_password_form_explains_validation_failure_and_success_without_flashing_passwords(): void
    {
        $this->seed();
        $student = $this->student();
        $this->actingAs($student);
        $form = $this->get(route('student.profile'))->assertOk()->assertSee('data-password-rule="uppercase"', false)
            ->assertSee('data-password-rule="uncommon"', false)->assertSee('passwordMatch');
        $payload = ['current_password' => 'WrongCurrent1!', 'password' => 'BetterPass2!', 'password_confirmation' => 'BetterPass2!'];
        $this->from(route('student.profile'))->post(route('student.profile.change-password'), $payload)
            ->assertRedirect(route('student.profile').'#passwordSecurity')->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('TempPass1!', $student->fresh()->password));
        foreach (array_keys($payload) as $key) {
            $this->assertNull(session()->getOldInput($key));
        }
        $failed = $this->get(route('student.profile'))->assertOk()->assertSee('Password was not changed')
            ->assertSee('Your current password is incorrect. No changes were made.');
        $this->post(route('student.profile.change-password'), [...$payload, 'current_password' => 'TempPass1!'])
            ->assertRedirect(route('student.profile').'#passwordSecurity')->assertSessionHas('password_change_success');
        $success = $this->get(route('student.profile'))->assertOk()->assertSee('Password changed successfully')
            ->assertSee('Use your new password the next time you sign in.')->assertDontSee('Password was not changed');
        if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
            file_put_contents($directory.'/student-password-form.html', $form->getContent());
            file_put_contents($directory.'/student-password-error.html', $failed->getContent());
            file_put_contents($directory.'/student-password-success.html', $success->getContent());
        }
    }

    private function student(): User
    {
        return User::create([
            'university_id' => 'PASSWORD-STUDENT',
            'email' => 'password.student@gmail.com',
            'password' => 'TempPass1!',
            'must_change_password' => true,
            'first_name' => 'Password',
            'last_name' => 'Student',
            'role_id' => Role::where('role_name', 'Student')->firstOrFail()->role_id,
            'status' => 'Active',
        ]);
    }
}
