<?php

namespace Tests\Feature;

use App\Mail\TemporaryPasswordMail;
use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class LoginNavigationBrandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_and_all_portals_load_shared_password_and_navigation_controls(): void
    {
        $this->seed();
        $directory = getenv('BRANDING_UI_SNAPSHOTS');
        $response = $this->get(route('login'))->assertOk()->assertSee('password-fields')->assertDontSee('onclick="togglePassword()"', false);
        if ($directory) {
            file_put_contents($directory.'/login.html', $response->getContent());
        }
        foreach (['Administrator' => ['admin.reports', 'admin'], 'Instructor' => ['instructor.profile', 'instructor'], 'Student' => ['student.profile', 'student']] as $role => [$route, $name]) {
            $user = User::whereHas('role', fn ($q) => $q->where('role_name', $role))->firstOrFail();
            $response = $this->actingAs($user)->get(route($route))->assertOk()
                ->assertSee('password-fields')->assertSee('dashboard-return');
            if ($directory) {
                file_put_contents($directory.'/'.$name.'.html', $response->getContent());
            }
        }
    }

    public function test_account_email_uses_official_https_logo_and_meaningful_alternative_text(): void
    {
        $mail = new TemporaryPasswordMail('Preview Student', 'Student', 'A26-01-90001', 'Synthetic-Only-123!', 'https://verifacex.codeuplabs.com/login');
        $mail->assertSeeInHtml('https://verifacex.codeuplabs.com/images/verifacex-official.png');
        $mail->assertSeeInHtml('VeriFaceX logo');
        $mail->assertSeeInText('https://verifacex.codeuplabs.com/login');
        $html = $mail->render();
        $this->assertStringNotContainsString('cid:', $html);
        $this->assertStringNotContainsString('localhost', $html);
        $this->assertFileExists(public_path('images/verifacex-official.png'));
    }

    public function test_production_urls_use_configured_origin_and_signatures_remain_valid(): void
    {
        config(['app.url' => 'https://verifacex.codeuplabs.com']);
        $this->app->instance('env', 'production');
        (new AppServiceProvider($this->app))->boot();
        $this->assertSame('https://verifacex.codeuplabs.com/login', route('login'));
        $signed = URL::temporarySignedRoute('login', now()->addMinutes(30), ['token' => 'synthetic-token']);
        $this->assertStringStartsWith('https://verifacex.codeuplabs.com/login?', $signed);
        $this->assertTrue(URL::hasValidSignature(Request::create($signed)));
        $this->assertFalse(URL::hasValidSignature(Request::create(str_replace('synthetic-token', 'tampered-token', $signed))));
    }
}
