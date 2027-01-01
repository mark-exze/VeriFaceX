<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Students\EmailDomainValidator;
use App\Services\Students\StudentSpreadsheetImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ResendImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['mail.default' => 'resend_https', 'services.resend.key' => 'synthetic-key', 'mail.from.address' => 'sender@example.test']);
        $this->mock(EmailDomainValidator::class, fn ($m) => $m->shouldReceive('accepts')->andReturn(true));
    }

    private function file(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('students.csv', "university_id,first_name,last_name,email,program,year_level,section\nA26-01-90001,Test,Student,student@example.test,BSIT,1,A");
    }

    public function test_acceptance_and_repeated_import_preserve_account_and_send_once(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'fake-id'])]);
        $import = app(StudentSpreadsheetImporter::class);
        $created = $import->import($this->file());
        $this->assertSame('accepted_unconfirmed', $created[0]['email_status']);
        $hash = User::first()->password;
        $this->assertSame([], $import->import($this->file()));
        $this->assertSame('skipped', $import->report[0]['status']);
        $this->assertSame($hash, User::first()->password);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r['html'], 'Your VeriFaceX account is ready') && str_contains($r['text'], 'A26-01-90001') && str_contains($r['html'], 'https://verifacex.codeuplabs.com/images/verifacex-official.png') && empty($r['attachments']));
    }

    public function test_retries_use_identical_key_and_payload(): void
    {
        Http::fake(['api.resend.com/*' => Http::sequence()->push([], 503)->push(['id' => 'accepted'])]);
        $result = app(StudentSpreadsheetImporter::class)->import($this->file());
        $this->assertTrue($result[0]['email_sent']);
        $requests = Http::recorded()->pluck(0);
        $this->assertCount(2, $requests);
        $this->assertSame($requests[0]->header('Idempotency-Key'), $requests[1]->header('Idempotency-Key'));
        $this->assertSame($requests[0]->data(), $requests[1]->data());
    }

    public function test_rejection_keeps_account_without_duplicate_retry_on_reimport(): void
    {
        Http::fake(['api.resend.com/*' => Http::response([], 403)]);
        $import = app(StudentSpreadsheetImporter::class);
        $result = $import->import($this->file());
        $this->assertFalse($result[0]['email_sent']);
        $this->assertDatabaseCount('users', 1);
        $this->assertSame([], $import->import($this->file()));
        Http::assertSentCount(1);
    }

    public function test_missing_key_does_not_make_request(): void
    {
        config(['services.resend.key' => '']);
        Http::fake();
        $result = app(StudentSpreadsheetImporter::class)->import($this->file());
        $this->assertFalse($result[0]['email_sent']);
        Http::assertNothingSent();
    }

    public function test_exhausted_retries_are_bounded_and_remain_unconfirmed(): void
    {
        Http::fake(['api.resend.com/*' => Http::response([], 503)]);
        $result = app(StudentSpreadsheetImporter::class)->import($this->file());
        $this->assertSame('not_accepted_or_unknown', $result[0]['email_status']);
        Http::assertSentCount(3);
        $keys = Http::recorded()->map(fn ($pair) => $pair[0]->header('Idempotency-Key')[0]);
        $this->assertCount(1, $keys->unique());
        $this->assertDatabaseCount('users', 1);
    }

    public function test_duplicate_rows_in_same_file_send_once(): void
    {
        Http::fake(['api.resend.com/*' => Http::response(['id' => 'fake-id'])]);
        $file = $this->file();
        $csv = file_get_contents($file->getRealPath());
        $row = explode("\n", $csv)[1];
        $import = app(StudentSpreadsheetImporter::class);
        $result = $import->import(UploadedFile::fake()->createWithContent('repeat.csv', $csv."\n".$row));
        $this->assertCount(1, $result);
        $this->assertSame('skipped', $import->report[1]['status']);
        Http::assertSentCount(1);
    }
}
