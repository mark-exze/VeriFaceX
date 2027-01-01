<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordResetPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_shared_account_reset_has_accessible_fields_and_scoped_layout(): void
    {
        $this->seed();
        $this->actingAs(User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail());
        foreach (['students', 'faculty'] as $page) {
            $response = $this->get(route('admin.'.$page))->assertOk()
                ->assertSee('password-reset-dialog')->assertSee('aria-describedby="passwordResetDescription"', false)
                ->assertSee('for="resetTemporaryPassword"', false)->assertSee('for="resetConfirmPassword"', false)
                ->assertSee('password-visibility-reset')->assertDontSee('Close password reset')->assertSee('>Cancel</button>', false);
            if ($directory = getenv('PASSWORD_UI_SNAPSHOTS')) {
                file_put_contents($directory.'/'.$page.'.html', $response->getContent());
            }
        }
    }
}
