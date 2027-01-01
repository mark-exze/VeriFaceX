<?php

namespace Tests\Feature;

use App\Mail\TemporaryPasswordMail;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounts\TemporaryPasswordDelivery;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AccountEmailDeliveryTest extends TestCase
{
    public function test_generated_password_symbols_are_displayed_without_entity_text(): void
    {
        foreach (str_split('!@#$%&*') as $symbol) {
            $password = 'Synthetic'.$symbol.'Pass123';
            $mail = new TemporaryPasswordMail('Preview Student', 'Student', 'A23-01-00212', $password, 'https://portal.example.test/login');
            $document = new \DOMDocument;
            @$document->loadHTML($mail->render());
            $this->assertStringContainsString($password, $document->textContent);
            $mail->assertSeeInText($password);
        }
    }

    private function recipient(): User
    {
        $user = new User(['first_name' => 'Preview', 'last_name' => 'Student', 'email' => 'preview@example.test', 'university_id' => 'A23-01-00212']);
        $user->setRelation('role', new Role(['role_name' => 'Student']));

        return $user;
    }

    public function test_message_contains_html_and_plain_text_instructions(): void
    {
        $mail = new TemporaryPasswordMail('Preview Student', 'Student', 'A23-01-00212', 'Demo-Only-123!', 'https://portal.example.test/login');
        $mail->assertSeeInHtml('Your VeriFaceX account is ready');
        $mail->assertSeeInHtml('https://portal.example.test/login');
        $mail->assertSeeInText('A23-01-00212');
        $mail->assertSeeInText('Demo-Only-123!');
        $mail->assertSeeInText('Set a new password');
        $mail->assertSeeInText('do not share or forward');
        file_put_contents(storage_path('framework/testing/account-email-preview.html'), $mail->render());
    }

    public function test_log_and_log_fallback_do_not_receive_credentials(): void
    {
        Mail::fake();
        foreach (['log', 'array', 'failover'] as $mailer) {
            config(['mail.default' => $mailer]);
            $this->assertFalse(app(TemporaryPasswordDelivery::class)->send($this->recipient(), 'Demo-Only-123!'));
        }
        Mail::assertNothingSent();
    }

    public function test_smtp_delivery_is_addressed_to_the_account_owner(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp']);
        $this->assertTrue(app(TemporaryPasswordDelivery::class)->send($this->recipient(), 'Demo-Only-123!'));
        Mail::assertSent(TemporaryPasswordMail::class, fn ($mail) => $mail->hasTo('preview@example.test') && $mail->universityId === 'A23-01-00212');
    }

    public function test_transport_error_does_not_log_the_password_or_exception_message(): void
    {
        config(['mail.default' => 'smtp']);
        Mail::shouldReceive('to')->once()->andReturnSelf();
        Mail::shouldReceive('send')->once()->andThrow(new \RuntimeException('secret SMTP body Demo-Only-123!'));
        Log::shouldReceive('warning')->once()->with('Account email transport failed.', \Mockery::on(fn ($context) => ! str_contains(json_encode($context), 'Demo-Only-123!')));
        $this->assertFalse(app(TemporaryPasswordDelivery::class)->send($this->recipient(), 'Demo-Only-123!'));
    }
}
