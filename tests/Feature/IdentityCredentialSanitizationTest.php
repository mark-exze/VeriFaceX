<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Students\EmailDomainValidator;
use App\Services\Students\StudentDataSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IdentityCredentialSanitizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(EmailDomainValidator::class, fn ($mock) => $mock->shouldReceive('accepts')->andReturnUsing(fn ($domain) => in_array($domain, ['gmail.com', 'vsu.edu.ph', 'outlook.com'], true)));
        Role::firstOrCreate(['role_name' => 'Student']);
        Role::firstOrCreate(['role_name' => 'Instructor']);
    }

    public static function signInIdentifiers(): array
    {
        return [
            'padded student id' => ['  A23-01-00681  '],
            'short block' => ['a23-1-681'],
            'compact student id' => ['A230100681'],
            'lowercase student id' => ['a23-01-00681'],
            'spaced student id' => ['A23 - 01 - 00681'],
            'full-width student id' => ['A２３-０１-００６８１'],
            'padded email' => ["  existing@gmail.com\t"],
            'uppercase email' => ['Existing@Gmail.COM'],
        ];
    }

    #[DataProvider('signInIdentifiers')]
    public function test_sign_in_resolves_a_normalized_credential(string $credential): void
    {
        $student = $this->student();

        $this->post(route('login'), ['login' => $credential, 'password' => 'password'])
            ->assertRedirect();

        $this->assertAuthenticatedAs($student);
    }

    public static function rejectedSignInCredentials(): array
    {
        return [
            'markup' => ['<script>alert(1)</script>'],
            'angle brackets' => ['A23-01-00681<'],
            'overlong credential' => [str_repeat('a', 300)],
            'newline smuggling' => ["existing@gmail.com\r\nX-Admin: true"],
        ];
    }

    #[DataProvider('rejectedSignInCredentials')]
    public function test_sign_in_rejects_credentials_that_carry_markup_or_excess_length(string $credential): void
    {
        $this->post(route('login'), ['login' => $credential, 'password' => 'password'])
            ->assertSessionHasErrors('login');

        $this->assertGuest();
    }

    public static function selfServiceEmails(): array
    {
        return [
            'gmail' => ['ana.reyes@gmail.com'],
            'vsu' => ['ana.reyes@vsu.edu.ph'],
            'outlook' => ['ana.reyes@outlook.com'],
        ];
    }

    #[DataProvider('selfServiceEmails')]
    public function test_a_student_cannot_edit_their_account_email(string $email): void
    {
        $student = $this->student();
        $this->actingAs($student);

        $this->post(route('student.profile'), ['email' => $email])
            ->assertStatus(405);

        $this->assertSame('existing@gmail.com', $student->fresh()->email);
    }

    public function test_student_profile_updates_are_not_exposed(): void
    {
        $student = $this->student();
        $this->actingAs($student);

        $this->post(route('student.profile'), ['email' => 'ana.reyes@nonexistent.invalid'])
            ->assertStatus(405);

        $this->assertSame('existing@gmail.com', $student->fresh()->email);
    }

    public function test_the_model_normalizes_identity_attributes_on_every_write_path(): void
    {
        $student = User::create([
            'university_id' => ' a26-02-12345 ',
            'email' => '  Ana.Reyes@GMail.com ',
            'password' => Hash::make('password'),
            'first_name' => '<b>ana</b>',
            'last_name' => 'reyes',
            'role_id' => Role::where('role_name', 'Student')->value('role_id'),
        ]);

        $this->assertSame('A26-02-12345', $student->fresh()->university_id);
        $this->assertSame('ana.reyes@gmail.com', $student->fresh()->email);
    }

    public function test_sanitizer_never_persists_an_unreduced_identifier(): void
    {
        $this->assertSame('A26-02-12345', StudentDataSanitizer::universityId('A26-02-12345'));
        $this->assertSame('A26-02-12345', StudentDataSanitizer::universityId("\u{200B}A26-02-12345\u{200B}"));
        $this->assertSame('A26-02-12345', StudentDataSanitizer::universityId('A26-0٢-12345'));
        $this->assertSame('BSIT', StudentDataSanitizer::sanitize(['program' => 'B.S.I.T.'])['program']);
        $this->assertSame('A', StudentDataSanitizer::sanitize(['section' => ' a '])['section']);
        $this->assertSame('Section A', StudentDataSanitizer::sanitize(['section' => 'Section A'])['section']);
    }

    public function test_safe_id_correction_and_invalid_values(): void
    {
        foreach (['a23-01-00212', 'A23-1-00212', ' A23 - 1 - 212 ', 'A230100212', ' a23 / 1 _ 212 ', 'A23--01..00212', 'A023-001-000212', 'A23 1 212', 'A2301-00212'] as $input) {
            $this->assertSame('A23-01-00212', StudentDataSanitizer::universityId($input));
        }
        foreach (['A23-111-00212', 'A23-1-123456', 'A231212', 'A23-1-212<script>'] as $input) {
            $this->assertFalse(StudentDataSanitizer::isValidUniversityId(StudentDataSanitizer::universityId($input)));
        }
        $this->assertFalse(StudentDataSanitizer::isValidEmail(StudentDataSanitizer::email('bad address@gmail.com')));
    }

    private function student(): User
    {
        return User::factory()->create([
            'university_id' => 'A23-01-00681',
            'email' => 'existing@gmail.com',
            'role_id' => Role::where('role_name', 'Student')->value('role_id'),
            'status' => 'Active',
        ]);
    }
}
