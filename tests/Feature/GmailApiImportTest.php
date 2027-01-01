<?php

namespace Tests\Feature;

use App\Mail\Transport\GmailApiTransport;
use App\Models\User;
use App\Services\Accounts\TemporaryPasswordDelivery;
use App\Services\Students\EmailDomainValidator;
use App\Services\Students\StudentSpreadsheetImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class GmailApiImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['mail.default' => 'gmail_api', 'services.gmail' => ['client_id' => 'fake-client', 'client_secret' => 'fake-secret', 'refresh_token' => 'fake-refresh', 'sender_email' => 'sender@example.test'], 'mail.from.address' => 'sender@example.test']);
        $this->mock(EmailDomainValidator::class, fn ($m) => $m->shouldReceive('accepts')->andReturn(true));
    }

    private function file(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('students.csv', "university_id,first_name,last_name,email,program,year_level,section\nA26-01-90001,Test,Student,student@example.test,BSIT,1,A");
    }

    public function test_acceptance_preserves_mime_and_reimport_does_not_resend(): void
    {
        $this->fakeSend(['id' => 'gmail-accepted']);
        $import = app(StudentSpreadsheetImporter::class);
        $created = $import->import($this->file());
        $this->assertSame('accepted_unconfirmed', $created[0]['email_status']);
        $hash = User::first()->password;
        $this->assertSame([], $import->import($this->file()));
        $this->assertSame($hash, User::first()->password);
        Http::assertSentCount(2);
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/messages/send')) {
                return false;
            }
            $raw = quoted_printable_decode(base64_decode(strtr($request['raw'], '-_', '+/')));

            return str_contains($raw, 'text/html') && str_contains($raw, 'text/plain')
                && str_contains($raw, 'https://verifacex.codeuplabs.com') && ! str_contains($raw, 'Content-ID:') && str_contains($raw, 'A26-01-90001')
                && $request->hasHeader('Authorization', 'Bearer fake-access');
        });
    }

    private function fakeSend(array $body, int $status = 200): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-access', 'token_type' => 'Bearer', 'expires_in' => 3600, 'scope' => 'https://www.googleapis.com/auth/gmail.send']),
            'gmail.googleapis.com/*' => Http::response($body, $status),
        ]);
    }

    public function test_rejections_and_ambiguous_outcomes_never_automatically_resend(): void
    {
        foreach ([400, 403, 429, 500, 503, 200] as $status) {
            app('mail.manager')->purge('gmail_api');
            $this->fakeSend([], $status);
            $user = User::factory()->create();
            $this->assertFalse(app(TemporaryPasswordDelivery::class)->send($user, 'SyntheticPassword!'));
            Http::assertSentCount(2);
        }
    }

    public function test_network_timeout_is_not_retried(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake-access', 'token_type' => 'Bearer', 'expires_in' => 3600]),
            'gmail.googleapis.com/*' => Http::failedConnection(),
        ]);
        $result = app(StudentSpreadsheetImporter::class)->import($this->file());
        $this->assertSame('not_accepted_or_unknown', $result[0]['email_status']);
        Http::assertSentCount(2);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_revoked_or_missing_oauth_never_submits_message(): void
    {
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'SECRET'], 400)]);
        $result = app(StudentSpreadsheetImporter::class)->import($this->file());
        $this->assertFalse($result[0]['email_sent']);
        Http::assertSentCount(1);
        app('mail.manager')->purge('gmail_api');
        config(['services.gmail.refresh_token' => '']);
        Http::fake();
        $this->assertFalse(app(TemporaryPasswordDelivery::class)->send(User::first(), 'SyntheticPassword!'));
        Http::assertNothingSent();
    }

    public function test_explicit_401_refreshes_once_and_success_tokens_are_reused(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::sequence()
                ->push(['access_token' => 'expired', 'token_type' => 'Bearer', 'expires_in' => 3600])
                ->push(['access_token' => 'fresh', 'token_type' => 'Bearer', 'expires_in' => 3600]),
            'gmail.googleapis.com/*' => Http::sequence()->push([], 401)->push(['id' => 'one'])->push(['id' => 'two']),
        ]);
        $user = User::factory()->create();
        $delivery = app(TemporaryPasswordDelivery::class);
        $this->assertTrue($delivery->send($user, 'SyntheticPassword!'));
        $this->assertTrue($delivery->send($user, 'SyntheticPassword!'));
        Http::assertSentCount(5);
    }

    public function test_sender_mismatch_and_broader_scopes_fail_closed(): void
    {
        config(['mail.from.address' => 'unapproved@example.test']);
        Http::fake();
        $result = app(StudentSpreadsheetImporter::class)->import($this->file());
        $this->assertFalse($result[0]['email_sent']);
        Http::assertNothingSent();
        config(['mail.from.address' => 'sender@example.test']);
        app('mail.manager')->purge('gmail_api');
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'fake', 'token_type' => 'Bearer', 'expires_in' => 3600, 'scope' => 'https://mail.google.com/'])]);
        $this->assertFalse(app(TemporaryPasswordDelivery::class)->send(User::first(), 'SyntheticPassword!'));
        Http::assertSentCount(1);
    }

    public function test_locally_expired_tokens_are_refreshed_before_next_send(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'short', 'token_type' => 'Bearer', 'expires_in' => 1]),
            'gmail.googleapis.com/*' => Http::response(['id' => 'accepted']),
        ]);
        $delivery = app(TemporaryPasswordDelivery::class);
        $user = User::factory()->create();
        $this->assertTrue($delivery->send($user, 'SyntheticPassword!'));
        $this->assertTrue($delivery->send($user, 'SyntheticPassword!'));
        Http::assertSentCount(4);
    }

    public function test_exceptions_never_include_provider_bodies_tokens_or_invitation(): void
    {
        $this->fakeSend(['error' => ['message' => 'fake-refresh SyntheticPassword!']], 503);
        $transport = new GmailApiTransport;
        try {
            $transport->send((new Email)->from('sender@example.test')->to('student@example.test')->text('SyntheticPassword!'));
            $this->fail('Expected sanitized exception.');
        } catch (TransportException $exception) {
            $this->assertStringNotContainsString('fake-refresh', $exception->getMessage());
            $this->assertStringNotContainsString('SyntheticPassword!', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
    }
}
