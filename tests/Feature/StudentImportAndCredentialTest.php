<?php

namespace Tests\Feature;

use App\Mail\TemporaryPasswordMail;
use App\Models\AcademicSection;
use App\Models\User;
use App\Services\Students\EmailDomainValidator;
use App\Services\Students\StudentCredentialPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class StudentImportAndCredentialTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mock(EmailDomainValidator::class, fn ($mock) => $mock->shouldReceive('accepts')->andReturnUsing(fn ($domain) => in_array($domain, ['gmail.com', 'vsu.edu.ph'], true)));
        $this->seed();
        $this->admin = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Administrator'))->firstOrFail();
        $this->actingAs($this->admin);
    }

    public function test_admin_imports_students_from_csv_with_generated_passwords_and_normalized_sections(): void
    {
        config()->set('mail.default', 'smtp');
        Mail::fake();

        $csv = implode("\n", [
            'Timestamp,university_id,first_name,middle_name,last_name,email,program,year_level,section',
            '8/26/2026 09:00:00,A23-01-00681,ANA,m,REYES,ANA.REYES@gmail.com,bsit,4,a',
            '8/26/2026 09:01:00,A23-01-00095,bEN,,sANTOS,BEN.SANTOS@gmail.com,BSIT,4,A',
        ]);

        $response = $this->post(route('admin.students.import'), [
            'student_file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
            'form_context' => 'import',
        ])->assertRedirect(route('admin.students'));

        $credentials = $response->getSession()->get('created_student_credentials');
        $this->assertCount(2, $credentials);
        $students = User::whereIn('university_id', ['A23-01-00681', 'A23-01-00095'])->with('academicSection')->get();
        $this->assertCount(2, $students);
        $this->assertSame(1, $students->pluck('academic_section_id')->unique()->count());
        $this->assertSame('BSIT', $students->first()->academicSection->program);
        $this->assertSame('A', $students->first()->academicSection->section);
        $this->assertSame(['Active'], $students->pluck('status')->unique()->values()->all());
        $this->assertSame('Ana', $students->firstWhere('university_id', 'A23-01-00681')->first_name);
        $this->assertSame('ana.reyes@gmail.com', $students->firstWhere('university_id', 'A23-01-00681')->email);
        $this->assertTrue(Hash::check($credentials[0]['temporary_password'], $students->firstWhere('university_id', $credentials[0]['university_id'])->password));
        $this->assertTrue(collect($credentials)->every(fn (array $credential) => $credential['email_sent']));
        Mail::assertSent(TemporaryPasswordMail::class, 2);
        Mail::assertSent(TemporaryPasswordMail::class, fn (TemporaryPasswordMail $mail) => $mail->hasTo('ana.reyes@gmail.com'));
        Mail::assertSent(TemporaryPasswordMail::class, fn (TemporaryPasswordMail $mail) => $mail->hasTo('ben.santos@gmail.com'));
        $this->post(route('logout'))->assertRedirect(route('login'));
        $invitation = Mail::sent(TemporaryPasswordMail::class)->first(fn ($mail) => $mail->universityId === 'A23-01-00095');
        $this->post(route('login'), ['login' => 'a23-01-00095', 'password' => $invitation->temporaryPassword])
            ->assertRedirect(route('student.dashboard'));
        $this->assertAuthenticatedAs($students->firstWhere('university_id', 'A23-01-00095'));
    }

    public function test_invalid_csv_reports_failure_and_preserves_successful_rows(): void
    {
        $csv = implode("\n", [
            'university_id,first_name,last_name,email,program,year_level,section',
            'A23-01-10001,Valid,Student,valid.student@gmail.com,BSIT,2,A',
            'A23-01-10002,Broken,Student,not-an-email,BSIT,2,A',
        ]);

        $this->from(route('admin.students'))->post(route('admin.students.import'), [
            'student_file' => UploadedFile::fake()->createWithContent('students.csv', $csv),
            'form_context' => 'import',
        ])->assertRedirect(route('admin.students'))->assertSessionHas('student_import_results');

        $this->assertTrue(User::where('university_id', 'A23-01-10001')->exists());
        $this->assertFalse(User::where('university_id', 'A23-01-10002')->exists());
    }

    public function test_admin_can_download_a_pdf417_for_a_student_only(): void
    {
        $student = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->firstOrFail();
        $instructor = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Instructor'))->firstOrFail();

        $this->get(route('admin.students.pdf417', $student))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="verifacex-'.$student->university_id.'-pdf417.pdf"');
        $this->get(route('admin.students.pdf417.preview', $student))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="verifacex-'.$student->university_id.'-pdf417.pdf"');
        $this->get(route('admin.students.pdf417', $instructor))->assertNotFound();
    }

    public function test_admin_can_view_a_students_barcode_page(): void
    {
        $student = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->firstOrFail();

        $this->get(route('admin.students.barcode', $student))
            ->assertOk()
            ->assertSee($student->full_name)
            ->assertSee($student->university_id)
            ->assertSee(route('admin.students.pdf417.preview', $student), false)
            ->assertSee(route('admin.students.pdf417', $student), false);
    }

    public function test_admin_can_bulk_advance_selected_students_using_a_normalized_section(): void
    {
        $students = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->limit(2)->get();
        $this->assertCount(2, $students);

        $this->put(route('admin.students.bulk-update'), [
            'student_ids' => $students->pluck('user_id')->all(),
            'program' => 'bsit',
            'year_level' => 4,
            'section' => 'a',
            'form_context' => 'bulk',
        ])->assertRedirect()->assertSessionHas('success');

        $updated = User::whereIn('user_id', $students->pluck('user_id'))->with('academicSection')->get();
        $this->assertSame(1, $updated->pluck('academic_section_id')->unique()->count());
        $this->assertSame('BSIT', $updated->first()->academicSection->program);
        $this->assertSame(4, $updated->first()->academicSection->year_level);
        $this->assertSame('A', $updated->first()->academicSection->section);
    }

    public function test_student_academic_controls_use_the_supported_dropdown_choices(): void
    {
        $response = $this->get(route('admin.students'))->assertOk();

        foreach (['studentAdd', 'studentEdit'] as $prefix) {
            $response
                ->assertSee('id="'.$prefix.'_program"', false)
                ->assertSee('id="'.$prefix.'_year_level"', false)
                ->assertSee('id="'.$prefix.'_section"', false);
        }

        $response
            ->assertSee('<option value="BSIT"', false)
            ->assertSee('>Year 5</option>', false)
            ->assertSee('>Section E</option>', false)
            ->assertDontSee('>Year 6</option>', false)
            ->assertDontSee('>Section F</option>', false);
    }

    public function test_bulk_academic_update_rejects_values_outside_the_supported_choices(): void
    {
        $student = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->firstOrFail();

        $this->from(route('admin.students'))->put(route('admin.students.bulk-update'), [
            'student_ids' => [$student->user_id],
            'program' => 'BSCS',
            'year_level' => 6,
            'section' => 'F',
            'form_context' => 'bulk',
        ])->assertRedirect(route('admin.students'))->assertSessionHasErrors(['program', 'year_level', 'section']);
    }

    public function test_admin_can_deactivate_selected_students_without_academic_inputs(): void
    {
        $students = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->limit(2)->get();
        $students->each->update(['status' => 'Active']);
        $academicSectionIds = $students->pluck('academic_section_id', 'user_id')->all();

        $this->confirmedMutation('PUT', route('admin.students.bulk-deactivate'), [
            'student_ids' => $students->pluck('user_id')->all(),
            'form_context' => 'bulk_deactivate',
        ])->assertRedirect()->assertSessionHas('success');

        $updated = User::whereIn('user_id', $students->pluck('user_id'))->get();
        $this->assertSame(['Inactive'], $updated->pluck('status')->unique()->values()->all());
        $this->assertSame($academicSectionIds, $updated->pluck('academic_section_id', 'user_id')->all());

        $this->confirmedMutation('PUT', route('admin.students.bulk-reactivate'), [
            'student_ids' => $students->pluck('user_id')->all(),
            'form_context' => 'bulk_reactivate',
        ])->assertRedirect()->assertSessionHas('success');

        $reactivated = User::whereIn('user_id', $students->pluck('user_id'))->get();
        $this->assertSame(['Active'], $reactivated->pluck('status')->unique()->values()->all());
        $this->assertSame($academicSectionIds, $reactivated->pluck('academic_section_id', 'user_id')->all());
    }

    public function test_bulk_deactivation_rejects_non_student_accounts(): void
    {
        $instructor = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Instructor'))->firstOrFail();

        $this->from(route('admin.students'))->put(route('admin.students.bulk-deactivate'), [
            'student_ids' => [$instructor->user_id],
            'form_context' => 'bulk_deactivate',
        ])->assertRedirect(route('admin.students'))->assertSessionHasErrors('student_ids');

        $this->assertNotSame('Inactive', $instructor->fresh()->status);
    }

    public function test_student_list_filters_by_academic_assignment_and_status(): void
    {
        $student = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))->firstOrFail();
        $otherStudent = User::whereHas('role', fn ($roles) => $roles->where('role_name', 'Student'))
            ->whereKeyNot($student->user_id)
            ->firstOrFail();
        $target = AcademicSection::create(['program' => 'BSIT', 'year_level' => 4, 'section' => 'A']);
        $other = AcademicSection::create(['program' => 'BSCS', 'year_level' => 3, 'section' => 'B']);
        $student->update(['academic_section_id' => $target->section_id, 'status' => 'Active']);
        $otherStudent->update(['academic_section_id' => $other->section_id, 'status' => 'Active']);

        $this->get(route('admin.students', [
            'program' => 'BSIT',
            'year_level' => 4,
            'section' => 'A',
            'status' => 'Active',
        ]))
            ->assertOk()
            ->assertSee($student->university_id)
            ->assertDontSee($otherStudent->university_id);
    }

    public function test_student_import_template_contains_the_required_columns(): void
    {
        $this->get(route('admin.students.import-template'))
            ->assertOk()
            ->assertSee('university_id,first_name,middle_name,last_name,email,program,year_level,section')
            ->assertDontSee(',status');
    }

    public function test_generated_pdf417_uses_a_wide_low_row_layout_for_camera_readability(): void
    {
        $barcode = new \TCPDF2DBarcode('A23-01-00681', StudentCredentialPdf::BARCODE_TYPE);
        $matrix = $barcode->getBarcodeArray();

        $this->assertLessThanOrEqual(24, $matrix['num_rows']);
        $this->assertGreaterThan($matrix['num_rows'] * 6, $matrix['num_cols']);
    }
}
