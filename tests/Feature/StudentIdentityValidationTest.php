<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Students\EmailDomainValidator;
use App\Services\Students\StudentDataSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentIdentityValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->mock(EmailDomainValidator::class, fn ($mock) => $mock->shouldReceive('accepts')->andReturnUsing(fn ($domain) => in_array($domain, ['gmail.com', 'vsu.edu.ph', 'outlook.com', 'googlemail.com'], true)));

        $admin = User::factory()->create([
            'role_id' => Role::firstOrCreate(['role_name' => 'Administrator'])->role_id,
        ]);
        $this->student = User::factory()->create([
            'university_id' => 'A23-01-00681',
            'email' => 'existing@gmail.com',
        ]);
        $this->actingAs($admin);
    }

    private function payload(): array
    {
        return [
            'university_id' => 'A26-02-12345',
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'email' => 'ana.reyes@gmail.com',
            'program' => 'BSIT',
            'year_level' => 3,
            'section' => 'A',
        ];
    }

    public static function invalidIdentities(): array
    {
        return [
            'wrong prefix' => ['university_id', 'B26-02-12345'],
            'long final group' => ['university_id', 'A26-02-123456'],
            'letter in numeric group' => ['university_id', 'A26-02-1234B'],
            'embedded newline' => ['university_id', "A26-02-12345\nignored"],
            'script injection' => ['university_id', "A26-02-12345' OR 1=1 --"],
            'markup' => ['university_id', '<b>A26-02-12345</b>'],
            'ID array' => ['university_id', ['A26-02-12345']],
            'spaced email' => ['email', 'juan delacruz@vsu.edu.ph'],
            'trailing punctuation' => ['university_id', 'A26-02-12345!'],
            'missing at sign' => ['email', 'not-an-email'],
            'missing local part' => ['email', '@gmail.com'],
            'missing domain' => ['email', 'student@'],
            'single-label domain' => ['email', 'student@localhost'],
            'missing domain suffix' => ['email', 'student@'],
            'two at signs' => ['email', 'student@@gmail.com'],
            'consecutive dots' => ['email', 'student..name@gmail.com'],
            'leading dot' => ['email', '.student@gmail.com'],
            'email array' => ['email', ['student@gmail.com']],
        ];
    }

    #[DataProvider('invalidIdentities')]
    public function test_create_and_edit_reject_malformed_identity_without_saving_or_sending_mail(string $field, mixed $value): void
    {
        $payload = [...$this->payload(), $field => $value];
        $original = $this->student->fresh()->getAttributes();
        $count = User::count();

        $this->postJson(route('admin.students.store'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->putJson(route('admin.students.update', $this->student), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertSame($count, User::count());
        $this->assertSame($original, $this->student->fresh()->getAttributes());
        Mail::assertNothingSent();
    }

    public static function rejectedEmailDomains(): array
    {
        return [['ana@nonexistent.invalid'], ['ana@vsu.edu.ph.evil.test']];
    }

    #[DataProvider('rejectedEmailDomains')]
    public function test_only_permitted_email_domains_are_accepted(string $email): void
    {
        $this->postJson(route('admin.students.store'), [...$this->payload(), 'email' => $email])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email')
            ->assertSee(config('identity.email_domain_message'));

        $this->assertSame(2, User::count());
        Mail::assertNothingSent();
    }

    public static function normalizedIdentities(): array
    {
        return [
            'separators' => ['university_id', 'a26 / 2 _ 12345', 'A26-02-12345'],
            'short block' => ['university_id', 'a26-2-12345', 'A26-02-12345'],
            'compact ID' => ['university_id', 'A260212345', 'A26-02-12345'],
            'other provider' => ['email', 'Ana@Outlook.com', 'ana@outlook.com'],
            'lowercase prefix' => ['university_id', 'a26-02-12345', 'A26-02-12345'],
            'padded with spaces' => ['university_id', '  A26-02-12345  ', 'A26-02-12345'],
            'spaced hyphens' => ['university_id', 'A26 - 02 - 12345', 'A26-02-12345'],
            'full-width digits' => ['university_id', 'A２６-02-１２３４５', 'A26-02-12345'],
            'unicode dash' => ['university_id', "A26\u{2013}02\u{2013}12345", 'A26-02-12345'],
            'uppercase email' => ['email', 'Ana.Reyes@GMail.com', 'ana.reyes@gmail.com'],
            'padded email' => ['email', "  juan.delacruz@vsu.edu.ph\t", 'juan.delacruz@vsu.edu.ph'],
        ];
    }

    #[DataProvider('normalizedIdentities')]
    public function test_near_miss_input_is_normalized_and_saved(string $field, string $input, string $expected): void
    {
        $this->post(route('admin.students.store'), [...$this->payload(), $field => $input])
            ->assertRedirect(route('admin.students'))->assertSessionHasNoErrors();

        $stored = User::where('university_id', $this->payload()['university_id'])->firstOrFail();
        $this->assertSame($expected, $stored->{$field});
    }

    public static function notNormalizableIdentities(): array
    {
        return [
            'script injection' => ['a26-02-12345\' or \'1\'=\'1'],
            'markup' => ['<b>a26-02-12345</b>'],
            'embedded newline' => ["a26-02-12345\ndrop table users"],
            'too long' => ['A26-02-123456'],
        ];
    }

    #[DataProvider('notNormalizableIdentities')]
    public function test_input_that_cannot_be_reduced_to_the_format_is_rejected(string $input): void
    {
        $this->postJson(route('admin.students.store'), [...$this->payload(), 'university_id' => $input])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('university_id')
            ->assertSee(config('identity.university_id.message'));

        $this->assertDatabaseMissing('users', ['university_id' => $input]);
    }

    public function test_sanitizer_folds_lookalike_characters(): void
    {
        $this->assertSame('A26-02-12345', StudentDataSanitizer::universityId('Ａ２６－０２－１２３４５'));
        $this->assertSame('A26-02-12345', StudentDataSanitizer::universityId("a26\u{2010}02\u{FF0D}12345"));
        $this->assertSame('ana@gmail.com', StudentDataSanitizer::email("  Ana@GMail.COM \r\n"));
        $this->assertTrue(StudentDataSanitizer::isValidUniversityId('A26-02-12345'));
        $this->assertFalse(StudentDataSanitizer::isValidUniversityId('A26-02-1234'));
    }

    public function test_names_are_stripped_of_markup_and_control_characters(): void
    {
        $sanitized = StudentDataSanitizer::sanitize([
            'first_name' => "<b>ana</b>\u{0007}  marie",
            'middle_name' => 'de la  cruz',
            'last_name' => "o'neil\u{200B}",
        ]);

        $this->assertSame('Ana Marie', $sanitized['first_name']);
        $this->assertSame('De La Cruz', $sanitized['middle_name']);
        $this->assertSame("O'neil", $sanitized['last_name']);
    }

    public function test_valid_ids_and_email_aliases_can_be_created_and_edited(): void
    {
        $payload = [...$this->payload(), 'email' => 'Ana.Reyes+class@vsu.edu.ph'];

        $this->post(route('admin.students.store'), $payload)
            ->assertRedirect(route('admin.students'))->assertSessionHasNoErrors();
        $created = User::where('university_id', $payload['university_id'])->firstOrFail();
        $this->assertSame('ana.reyes+class@vsu.edu.ph', $created->email);

        $this->put(route('admin.students.update', $created), $payload)
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($payload['university_id'], $created->fresh()->university_id);

        $this->put(route('admin.students.update', $created), [
            ...$payload, 'university_id' => 'A26-02-12346', 'email' => 'ana.reyes@gmail.com',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('ana.reyes@gmail.com', $created->fresh()->email);
        $this->assertSame('A26-02-12346', $created->fresh()->university_id);
    }

    public function test_valid_but_duplicate_identity_is_rejected(): void
    {
        $payload = [
            ...$this->payload(),
            'university_id' => 'a23-1-681',
            'email' => $this->student->email,
        ];

        $this->postJson(route('admin.students.store'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['university_id', 'email']);

        $other = User::factory()->create(['university_id' => 'A26-02-99999']);
        $this->putJson(route('admin.students.update', $other), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors(['university_id', 'email']);
        $this->assertSame('A26-02-99999', $other->fresh()->university_id);
        Mail::assertNothingSent();
    }

    public static function invalidImportIdentities(): array
    {
        return [
            'disallowed domain' => ['A26-02-12346', 'second@nonexistent.invalid', 'working mail domain'],
            'incomplete email' => ['A26-02-12346', 'second@gmail', 'valid email address'],
            'malformed email' => ['A26-02-12346', 'second@@gmail.com', 'valid email address'],
        ];
    }

    #[DataProvider('invalidImportIdentities')]
    public function test_import_rejects_invalid_identity_and_reports_row_failure(string $id, string $email, string $message): void
    {
        $csv = implode("\n", [
            'university_id,first_name,last_name,email,program,year_level,section',
            'A26-02-12345,Ana,Reyes,ana@gmail.com,BSIT,3,A',
            "{$id},Ben,Santos,{$email},BSIT,3,A",
        ]);
        $count = User::count();

        $this->postJson(route('admin.students.import'), [
            'student_file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
        ])->assertRedirect()->assertSessionHas('student_import_results', fn ($rows) => $rows[1]['status'] === 'failed' && str_contains($rows[1]['detail'], $message));

        $this->assertSame($count + 1, User::count());
        $this->assertDatabaseHas('users', ['university_id' => 'A26-02-12345']);
        Mail::assertNothingSent();
    }
}
