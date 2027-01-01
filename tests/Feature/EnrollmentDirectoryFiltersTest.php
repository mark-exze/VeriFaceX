<?php

namespace Tests\Feature;

use App\Models\AcademicSection;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\FaceEmbedding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentDirectoryFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_face_directory_filters_combine_and_preserve_pagination_state(): void
    {
        $this->seed();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $section = AcademicSection::create(['program' => 'FILTER', 'year_level' => 3, 'section' => 'Z']);
        $student->update(['academic_section_id' => $section->getKey()]);
        FaceEmbedding::forceCreate(['user_id' => $student->getKey(), 'embedding_vector' => array_fill(0, 128, 0.01), 'model_version' => config('biometrics.phase_2a_model_version')]);
        $filters = ['program' => 'FILTER', 'year_level' => 3, 'section_id' => $section->getKey(), 'enrollment' => 'enrolled', 'per_page' => 25];
        $page = $this->actingAs($admin)->get(route('admin.face-enrollment', $filters))->assertOk()
            ->assertSee('Filters')->assertSee('Clear filters')->assertSee($student->university_id)
            ->assertViewHas('students', fn ($students) => $students->total() === 1 && $students->perPage() === 25);
        if ($directory = getenv('ENROLLMENT_FILTER_FIXTURES')) {
            file_put_contents($directory.'/faces.html', $page->getContent());
        }
        $this->get(route('admin.face-enrollment', [...$filters, 'enrollment' => 'not_enrolled']))->assertOk()
            ->assertViewHas('students', fn ($students) => $students->total() === 0);
        $this->getJson(route('admin.face-enrollment', ['year_level' => 'invalid']))->assertUnprocessable();
        $this->getJson(route('admin.face-enrollment', ['enrollment' => 'invalid']))->assertUnprocessable();
    }

    public function test_instructor_can_enroll_another_program_and_year_without_changing_official_section(): void
    {
        $this->seed();
        $offering = CourseOffering::firstOrFail();
        $teacher = User::findOrFail($offering->instructor_id);
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $section = AcademicSection::create(['program' => 'CROSS', 'year_level' => 4, 'section' => 'Y']);
        $student->update(['academic_section_id' => $section->getKey()]);
        Enrollment::where('offering_id', $offering->getKey())->where('student_id', $student->getKey())->delete();
        $page = $this->actingAs($teacher)->get(route('instructor.class-roster', [$offering->getKey(), 'enroll' => 1]))
            ->assertOk()->assertViewHas('availableStudents', fn ($students) => $students->contains('user_id', $student->getKey()))
            ->assertSee('data-enrollment-option', false)->assertSee('CROSS');
        if ($directory = getenv('ENROLLMENT_FILTER_FIXTURES')) {
            file_put_contents($directory.'/course-enrollment.html', $page->getContent());
        }
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $this->actingAs($admin)->get(route('admin.teaching.enrollment', ['offering_id' => $offering->getKey()]))
            ->assertOk()->assertSee('data-enrollment-option', false)->assertSee('enrollmentSection', false);
        $this->actingAs($teacher);
        foreach ([1, 2] as $attempt) {
            $this->post(route('instructor.enrollment.enroll'), ['offering_id' => $offering->getKey(), 'student_ids' => [$student->getKey()]])
                ->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame(1, Enrollment::where('offering_id', $offering->getKey())->where('student_id', $student->getKey())->count());
        $this->assertSame($section->getKey(), $student->fresh()->academic_section_id);
        $this->postJson(route('instructor.enrollment.enroll'), ['offering_id' => $offering->getKey(), 'student_ids' => [$teacher->getKey()]])->assertUnprocessable();
    }
}
