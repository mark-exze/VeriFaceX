<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\FaceEmbedding;
use App\Models\SystemLog;
use App\Models\User;
use App\Models\VerificationLog;
use App\Services\Biometrics\FacialVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacialVerificationPhaseTwoBTest extends TestCase
{
    use RefreshDatabase;

    private User $administrator;

    private User $instructor;

    private User $student;

    private CourseOffering $offering;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->administrator = $this->userWithRole('Administrator');
        $this->instructor = $this->userWithRole('Instructor');
        $this->student = $this->userWithRole('Student');
        $this->offering = CourseOffering::where('instructor_id', $this->instructor->user_id)->firstOrFail();
    }

    public function test_euclidean_math_identical_known_case_and_closest_template_selection(): void
    {
        $service = app(FacialVerificationService::class);
        $zero = $this->descriptor(0.0);
        $known = $zero;
        $known[0] = 3.0;
        $known[1] = 4.0;

        $this->assertSame(0.0, $service->euclideanDistance($zero, $zero));
        $this->assertSame(5.0, $service->euclideanDistance($zero, $known));

        $this->storeTemplates($this->student, [
            $this->descriptor(0.20),
            $this->descriptor(0.02),
            $this->descriptor(0.10),
        ]);
        $result = $service->verify($this->student, $this->descriptor(0.01));

        $this->assertTrue($result->matched);
        $this->assertEqualsWithDelta(sqrt(128 * (0.01 ** 2)), $result->bestDistance, 0.0000001);
        $this->assertSame(3, $result->templateCount);
    }

    public function test_configured_threshold_controls_match_and_mismatch(): void
    {
        $this->storeTemplates($this->student, array_fill(0, 3, $this->descriptor(0.0)));
        $service = app(FacialVerificationService::class);

        $atThreshold = $this->descriptor(0.0);
        $atThreshold[0] = (float) config('biometrics.verification_threshold');
        $match = $service->verify($this->student, $atThreshold);
        $mismatch = $service->verify($this->student, $this->descriptor(0.10));

        $this->assertTrue($match->matched);
        $this->assertSame((float) config('biometrics.verification_threshold'), $match->threshold);
        $this->assertFalse($mismatch->matched);
        $this->assertSame('face_mismatch', $mismatch->reason);
        $this->assertGreaterThan($mismatch->threshold, $mismatch->bestDistance);
    }

    public function test_templates_from_other_students_never_influence_target_comparison(): void
    {
        $otherStudent = User::whereHas('role', fn ($role) => $role->where('role_name', 'Student'))
            ->where('user_id', '!=', $this->student->user_id)
            ->firstOrFail();
        $live = $this->descriptor(0.0);
        $this->storeTemplates($this->student, array_fill(0, 3, $this->descriptor(0.10)));
        $this->storeTemplates($otherStudent, array_fill(0, 3, $live));

        $result = app(FacialVerificationService::class)->verify($this->student, $live);

        $this->assertFalse($result->matched);
        $this->assertSame('face_mismatch', $result->reason);
        $this->assertEqualsWithDelta(sqrt(128 * (0.10 ** 2)), $result->bestDistance, 0.0000001);
    }

    public function test_student_eligibility_and_missing_enrollment_reasons_fail_safely(): void
    {
        $service = app(FacialVerificationService::class);
        $descriptor = $this->descriptor();

        $this->assertSame('no_enrollment', $service->verify($this->student, $descriptor)->reason);

        $this->student->update(['status' => 'Inactive']);
        $this->assertSame('inactive_student', $service->verify($this->student->fresh(), $descriptor)->reason);
        $this->assertSame('non_student_account', $service->verify($this->instructor, $descriptor)->reason);
        $this->assertSame('malformed_live_descriptor', $service->verify($this->instructor, array_slice($descriptor, 0, 127))->reason);
    }

    public function test_incompatible_and_malformed_stored_templates_are_not_compared(): void
    {
        FaceEmbedding::forceCreate([
            'user_id' => $this->student->user_id,
            'embedding_vector' => $this->descriptor(),
            'model_version' => 'unsupported-model',
        ]);
        $service = app(FacialVerificationService::class);
        $this->assertSame('incompatible_templates', $service->verify($this->student, $this->descriptor())->reason);

        FaceEmbedding::where('user_id', $this->student->user_id)->delete();
        FaceEmbedding::forceCreate([
            'user_id' => $this->student->user_id,
            'embedding_vector' => [0.1],
            'model_version' => config('biometrics.phase_2a_model_version'),
        ]);
        $this->assertSame('incompatible_templates', $service->verify($this->student, $this->descriptor())->reason);

        FaceEmbedding::forceCreate([
            'user_id' => $this->student->user_id,
            'embedding_vector' => $this->descriptor(),
            'model_version' => config('biometrics.phase_2a_model_version'),
        ]);
        $result = $service->verify($this->student, $this->descriptor());
        $this->assertTrue($result->matched);
        $this->assertSame(1, $result->templateCount);
    }

    public function test_routes_require_instructor_role_and_owned_offering(): void
    {
        $this->storeTemplates($this->student, array_fill(0, 3, $this->descriptor()));
        $payload = $this->payload();

        $this->get(route('instructor.facial-verification'))->assertRedirect(route('login'));
        $this->postJson(route('api.facial-verification.verify', $this->student), $payload)->assertUnauthorized();
        $this->actingAs($this->student)->get(route('instructor.facial-verification'))->assertForbidden();
        $this->postJson(route('api.facial-verification.verify', $this->student), $payload)->assertForbidden();
        $this->actingAs($this->administrator)->postJson(route('api.facial-verification.verify', $this->student), $payload)->assertOk();

        $this->actingAs($this->instructor)->get(route('instructor.facial-verification'))->assertOk();
        $this->postJson(route('api.facial-verification.verify', $this->student), $payload)->assertOk()->assertJsonPath('matched', true);

        $otherInstructor = $this->createInstructor('FACE-OTHER');
        $otherOffering = $this->createOffering($otherInstructor, 'IT FACE 2B');
        $this->postJson(route('api.facial-verification.verify', $this->student), $this->payload(['course_offering_id' => $otherOffering->offering_id]))->assertNotFound();
    }

    public function test_student_must_be_actively_enrolled_and_arbitrary_users_never_match(): void
    {
        $this->storeTemplates($this->student, array_fill(0, 3, $this->descriptor()));
        Enrollment::where('offering_id', $this->offering->offering_id)->where('student_id', $this->student->user_id)->update(['status' => 'dropped']);

        $this->actingAs($this->instructor)
            ->postJson(route('api.facial-verification.verify', $this->student), $this->payload())
            ->assertForbidden();

        Enrollment::forceCreate([
            'offering_id' => $this->offering->offering_id,
            'student_id' => $this->administrator->user_id,
            'enrolled_at' => now(),
            'status' => 'active',
        ]);
        $this->postJson(route('api.facial-verification.verify', $this->administrator), $this->payload())
            ->assertOk()
            ->assertJsonPath('matched', false)
            ->assertJsonPath('reason', 'non_student_account');
    }

    public function test_endpoint_strictly_validates_live_descriptor_values(): void
    {
        $this->actingAs($this->instructor);
        $valid = $this->descriptor();
        $invalid = [
            array_slice($valid, 0, 127),
            [...$valid, 0.1],
            array_replace($valid, [0 => '0.1']),
            array_replace($valid, [0 => true]),
            array_replace($valid, [0 => null]),
            array_replace($valid, [0 => [0.1]]),
            array_replace($valid, [0 => 'Infinity']),
            array_combine(range(1, 128), $valid),
        ];

        foreach ($invalid as $descriptor) {
            $this->postJson(route('api.facial-verification.verify', $this->student), $this->payload(['descriptor' => $descriptor]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('descriptor');
        }

        $this->postJson(route('api.facial-verification.verify', $this->student), $this->payload([
            'matched' => true,
            'threshold' => 99,
            'user_id' => $this->administrator->user_id,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['matched', 'threshold', 'user_id']);
    }

    public function test_response_and_activity_are_private_and_do_not_write_attendance_data(): void
    {
        $descriptor = $this->descriptor(0.012345);
        $this->storeTemplates($this->student, array_fill(0, 3, $descriptor));
        $systemLogCount = SystemLog::count();

        $response = $this->actingAs($this->instructor)
            ->postJson(route('api.facial-verification.verify', $this->student), $this->payload(['descriptor' => $descriptor]))
            ->assertOk()
            ->assertJsonPath('matched', true)
            ->assertJsonMissingPath('best_distance')
            ->assertJsonMissingPath('threshold')
            ->assertJsonMissingPath('descriptor')
            ->assertJsonMissingPath('embedding_vector');

        $this->assertStringNotContainsString('0.012345', $response->getContent());
        $this->assertSame($systemLogCount, SystemLog::count());
        $this->assertSame(0, VerificationLog::count());
        $this->assertSame(0, AttendanceRecord::count());
    }

    public function test_demo_lists_only_owned_offerings_and_active_enrolled_students(): void
    {
        $otherInstructor = $this->createInstructor('FACE-UI');
        $otherOffering = $this->createOffering($otherInstructor, 'HIDDEN FACE COURSE');
        Enrollment::where('offering_id', $this->offering->offering_id)->where('student_id', $this->student->user_id)->update(['status' => 'dropped']);
        $visibleStudent = User::whereHas('role', fn ($role) => $role->where('role_name', 'Student'))
            ->where('user_id', '!=', $this->student->user_id)
            ->firstOrFail();

        $response = $this->actingAs($this->instructor)->get(route('instructor.facial-verification'));
        $response->assertOk()
            ->assertSee('<h1 id="facialVerificationPageTitle">Facial Verification</h1>', false)
            ->assertDontSee('Facial Verification Demo')
            ->assertSee('This does not record attendance.')
            ->assertSee('Local YOLO mask/headwear detection rejects obstructed captures before facial comparison.')
            ->assertSee('It does not provide liveness detection.')
            ->assertSee($this->offering->course->course_code)
            ->assertSee($visibleStudent->university_id)
            ->assertDontSee($this->student->university_id)
            ->assertDontSee($otherOffering->course->course_code)
            ->assertSee(config('biometrics.model_path'), false)
            ->assertSee(config('biometrics.phase_2a_model_version'), false)
            ->assertDontSee('embedding_vector');
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }

    /** @return array<int, float> */
    private function descriptor(float $value = 0.01): array
    {
        return array_fill(0, 128, $value);
    }

    /** @param array<int, array<int, float>> $descriptors */
    private function storeTemplates(User $student, array $descriptors): void
    {
        foreach ($descriptors as $descriptor) {
            FaceEmbedding::forceCreate([
                'user_id' => $student->user_id,
                'embedding_vector' => $descriptor,
                'model_version' => config('biometrics.phase_2a_model_version'),
            ]);
        }
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'course_offering_id' => $this->offering->offering_id,
            'descriptor' => $this->descriptor(),
        ], $overrides);
    }

    private function createInstructor(string $universityId): User
    {
        return User::create([
            'university_id' => $universityId,
            'email' => strtolower($universityId).'@gmail.com',
            'password' => 'secret123',
            'first_name' => 'Other',
            'last_name' => 'Instructor',
            'role_id' => $this->instructor->role_id,
            'status' => 'Active',
        ]);
    }

    private function createOffering(User $instructor, string $courseCode): CourseOffering
    {
        $course = Course::create(['course_code' => $courseCode, 'course_title' => 'Facial Verification Course']);

        return CourseOffering::create([
            'course_id' => $course->course_id,
            'instructor_id' => $instructor->user_id,
            'section_id' => $this->offering->section_id,
            'semester' => 'First Semester',
            'academic_year' => '2026-2027',
            'status' => 'active',
        ]);
    }
}
