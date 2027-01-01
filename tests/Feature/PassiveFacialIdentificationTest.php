<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\FaceEmbedding;
use App\Models\User;
use App\Models\VerificationLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PassiveFacialIdentificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_identity_thresholds_are_conservative(): void
    {
        $this->assertLessThanOrEqual(0.48, config('biometrics.verification_threshold'));
        $this->assertLessThan(config('biometrics.verification_threshold'), config('biometrics.identification_threshold'));
        $this->assertGreaterThanOrEqual(0.08, config('biometrics.identification_margin'));
    }

    public function test_instructor_can_identify_registered_faces_without_creating_attendance_activity(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');
        $students = User::query()
            ->whereHas('role', fn ($role) => $role->where('role_name', 'Student'))
            ->where('status', 'Active')
            ->take(2)
            ->get();
        $first = $students->firstOrFail();
        $second = $students->last();
        $this->template($first, $this->descriptor(0.01));
        $this->template($second, $this->descriptor(0.20));

        $response = $this->actingAs($instructor)->postJson(route('api.facial-identification.store'), [
            'faces' => [
                ['face_index' => 0, 'descriptor' => $this->descriptor(0.20)],
                ['face_index' => 1, 'descriptor' => $this->descriptor(0.01)],
                ['face_index' => 2, 'descriptor' => $this->descriptor(0.90)],
            ],
        ])->assertOk()
            ->assertJsonPath('matches.0.first_name', $second->first_name)
            ->assertJsonPath('matches.1.first_name', $first->first_name)
            ->assertJsonPath('matches.2.matched', false)
            ->assertJsonPath('matches.2.first_name', null)
            ->assertJsonMissingPath('embedding_vector')
            ->assertJsonMissingPath('descriptor')
            ->assertJsonMissingPath('distance');

        $this->assertStringNotContainsString('0.01', $response->getContent());
        $this->assertDatabaseCount(AttendanceRecord::class, 0);
        $this->assertDatabaseCount(VerificationLog::class, 0);
    }

    public function test_inactive_students_and_unknown_faces_are_not_named(): void
    {
        $this->seed();
        $student = $this->user('Student');
        $student->update(['status' => 'Inactive']);
        $this->template($student, $this->descriptor(0.01));

        $this->actingAs($this->user('Instructor'))->postJson(route('api.facial-identification.store'), [
            'faces' => [['face_index' => 0, 'descriptor' => $this->descriptor(0.01)]],
        ])->assertOk()
            ->assertJsonPath('matches.0.matched', false)
            ->assertJsonPath('matches.0.first_name', null);
    }

    public function test_ambiguous_face_is_not_named_even_when_nearest_template_is_under_threshold(): void
    {
        $this->seed();
        $instructor = $this->user('Instructor');
        $students = User::query()
            ->whereHas('role', fn ($role) => $role->where('role_name', 'Student'))
            ->where('status', 'Active')
            ->take(2)
            ->get();
        $this->template($students->firstOrFail(), $this->descriptor(0.10));
        $this->template($students->last(), $this->descriptor(0.105));

        $this->actingAs($instructor)->postJson(route('api.facial-identification.store'), [
            'faces' => [['face_index' => 0, 'descriptor' => $this->descriptor(0.102)]],
        ])->assertOk()
            ->assertJsonPath('matches.0.matched', false)
            ->assertJsonPath('matches.0.first_name', null);
    }

    public function test_identification_requires_instructor_and_strictly_validates_descriptors(): void
    {
        $this->seed();
        $payload = ['faces' => [['face_index' => 0, 'descriptor' => $this->descriptor(0.01)]]];

        $this->postJson(route('api.facial-identification.store'), $payload)->assertUnauthorized();
        $this->actingAs($this->user('Student'))->postJson(route('api.facial-identification.store'), $payload)->assertForbidden();
        $this->actingAs($this->user('Administrator'))->postJson(route('api.facial-identification.store'), $payload)->assertOk();

        $this->actingAs($this->user('Instructor'))
            ->postJson(route('api.facial-identification.store'), ['faces' => [['face_index' => 0, 'descriptor' => array_fill(0, 127, 0.01)]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('faces.0.descriptor');

        $this->postJson(route('api.facial-identification.store'), $payload + ['student_id' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('student_id');
    }

    private function user(string $role): User
    {
        return User::query()->whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }

    private function descriptor(float $value): array
    {
        return array_fill(0, 128, $value);
    }

    private function template(User $student, array $descriptor): void
    {
        FaceEmbedding::forceCreate([
            'user_id' => $student->user_id,
            'embedding_vector' => $descriptor,
            'model_version' => config('biometrics.phase_2a_model_version'),
        ]);
    }
}
