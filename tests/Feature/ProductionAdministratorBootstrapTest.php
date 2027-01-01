<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Production\InitialAdministrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProductionAdministratorBootstrapTest extends TestCase
{
    use RefreshDatabase;

    private function attributes(): array
    {
        return ['email' => 'pilot-admin@example.test', 'university_id' => 'PILOT-ADMIN',
            'first_name' => 'Pilot', 'last_name' => 'Administrator',
            'password_plain' => 'Synthetic-Only-42!Password'];
    }

    public function test_creates_role_and_hashed_account_once(): void
    {
        $service = app(InitialAdministrator::class);
        $this->assertTrue($service->create($this->attributes()));
        $user = User::firstOrFail();
        $hash = $user->password;
        $this->assertTrue(Hash::check($this->attributes()['password_plain'], $hash));
        $this->assertSame('Administrator', $user->role);
        $this->assertSame('Active', $user->status);
        $this->assertFalse($service->create(array_replace($this->attributes(), ['password_plain' => 'Different-Only-77!Password'])));
        $this->assertSame($hash, $user->fresh()->password);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('roles', 1);
    }

    public function test_reuses_role_and_preserves_other_accounts(): void
    {
        Role::create(['role_name' => 'Administrator']);
        $role = Role::create(['role_name' => 'Instructor']);
        $other = User::factory()->create(['role_id' => $role->role_id]);
        $before = $other->fresh()->getRawOriginal();
        $roleCount = Role::count();
        $this->assertTrue(app(InitialAdministrator::class)->create($this->attributes()));
        $this->assertSame($before, $other->fresh()->getRawOriginal());
        $this->assertDatabaseCount('roles', $roleCount);
    }

    public function test_inactive_administrator_is_never_overwritten(): void
    {
        $role = Role::create(['role_name' => 'Administrator']);
        $user = User::factory()->create(['role_id' => $role->role_id, 'status' => 'Inactive']);
        $before = $user->fresh()->getRawOriginal();
        $roleCount = Role::count();
        $this->assertFalse(app(InitialAdministrator::class)->create([]));
        $this->assertSame($before, $user->fresh()->getRawOriginal());
    }

    public function test_conflicting_identity_does_not_create_role_or_change_user(): void
    {
        $role = Role::create(['role_name' => 'Instructor']);
        $user = User::factory()->create(['role_id' => $role->role_id, 'email' => $this->attributes()['email']]);
        $before = $user->fresh()->getRawOriginal();
        $roleCount = Role::count();
        try {
            app(InitialAdministrator::class)->create($this->attributes());
            $this->fail('Expected conflict');
        } catch (\RuntimeException) {
            $this->assertSame($before, $user->fresh()->getRawOriginal());
            $this->assertDatabaseCount('roles', $roleCount);
            $this->assertDatabaseCount('users', 1);
        }
    }

    public function test_weak_password_changes_nothing(): void
    {
        try {
            app(InitialAdministrator::class)->create(array_replace($this->attributes(), ['password_plain' => 'weak']));
            $this->fail('Expected validation failure');
        } catch (ValidationException) {
            $this->assertDatabaseCount('roles', 0);
            $this->assertDatabaseCount('users', 0);
        }
    }

    public function test_failed_user_insert_rolls_back_new_role(): void
    {
        User::creating(fn () => throw new \RuntimeException('Synthetic insert failure'));
        try {
            app(InitialAdministrator::class)->create($this->attributes());
            $this->fail('Expected insertion failure');
        } catch (\RuntimeException) {
            $this->assertDatabaseCount('roles', 0);
            $this->assertDatabaseCount('users', 0);
        } finally {
            User::flushEventListeners();
        }
    }

    public function test_command_refuses_nonproduction_even_when_enabled(): void
    {
        putenv('BOOTSTRAP_ADMIN_ENABLED=true');
        try {
            $this->artisan('deployment:bootstrap-admin --confirm')->assertExitCode(1);
            $this->assertDatabaseCount('users', 0);
        } finally {
            putenv('BOOTSTRAP_ADMIN_ENABLED');
        }
    }
}
