<?php

namespace Tests\Feature;

use App\Models\FaceEmbedding;
use App\Models\FaceImage;
use App\Models\FaceReenrollmentRequest;
use App\Models\SystemLog;
use App\Models\User;
use App\Services\Biometrics\FacialEnrollmentService;
use App\Services\Biometrics\FacialVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FacialEnrollmentPhaseTwoATest extends TestCase
{
    use RefreshDatabase;

    private User $administrator;

    private User $instructor;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->administrator = $this->userWithRole('Administrator');
        $this->instructor = $this->userWithRole('Instructor');
        $this->student = $this->userWithRole('Student');
    }

    public function test_facial_enrollment_routes_are_administrator_only(): void
    {
        $payload = $this->validPayload();

        $this->get(route('admin.face-enrollment'))->assertRedirect(route('login'));
        $this->postJson(route('admin.face-enrollment.store', $this->student), $payload)->assertUnauthorized();
        $this->actingAs($this->student)->get(route('admin.face-enrollment'))->assertForbidden();
        $this->postJson(route('admin.face-enrollment.store', $this->student), $payload)->assertForbidden();
        $this->actingAs($this->instructor)->postJson(route('admin.face-enrollment.store', $this->student), $payload)->assertForbidden();
        $this->actingAs($this->administrator)->get(route('admin.face-enrollment'))
            ->assertOk()
            ->assertSee('<dialog id="enrollModal" class="enrollment-scanner"', false)
            ->assertSee('Scan your face');
        $this->postJson(route('admin.face-enrollment.store', $this->student), $payload)->assertOk();
    }

    public function test_student_can_only_self_enroll_through_the_student_route(): void
    {
        $payload = $this->validPayload(0.025);

        $this->get(route('student.face-enrollment.show'))->assertRedirect(route('login'));
        $this->actingAs($this->administrator)->get(route('student.face-enrollment.show'))->assertForbidden();
        $this->actingAs($this->instructor)->postJson(route('student.face-enrollment.store'), $payload)->assertForbidden();

        $response = $this->actingAs($this->student)
            ->get(route('student.face-enrollment.show'))
            ->assertOk()
            ->assertSee('My Face Enrollment')
            ->assertSee('<dialog id="enrollModal" class="enrollment-scanner"', false)
            ->assertSee('Choose enrollment camera')
            ->assertSee('Scan your face')
            ->assertSee('I confirm that I am enrolling my own face')
            ->assertSee('capture is automatic')
            ->assertSee('id="captureSample" type="button" class="btn btn-primary" disabled hidden', false)
            ->assertDontSee('embedding_vector');

        $this->postJson(route('student.face-enrollment.store'), $payload)
            ->assertOk()
            ->assertJsonPath('university_id', $this->student->university_id)
            ->assertJsonPath('template_count', 1);

        $this->assertSame(1, FaceEmbedding::where('user_id', $this->student->user_id)->count());
        $this->assertSame(0, FaceEmbedding::where('user_id', $this->administrator->user_id)->count());
        $this->assertSame($this->student->user_id, SystemLog::latest('log_id')->firstOrFail()->user_id);
        $this->assertStringNotContainsString((string) $this->descriptor(value: 0.025)[0], $response->getContent());
    }

    public function test_student_reenrollment_waits_for_admin_approval_or_rejection(): void
    {
        $this->actingAs($this->student)
            ->postJson(route('student.face-enrollment.store'), $this->validPayload(0.01))
            ->assertOk()
            ->assertJsonMissingPath('pending_approval');

        $this->postJson(route('student.face-enrollment.store'), $this->validPayload(0.02))
            ->assertOk()
            ->assertJsonPath('pending_approval', true);

        $pending = FaceReenrollmentRequest::where('student_id', $this->student->user_id)->sole();
        $this->assertSame('pending', $pending->status);
        $this->assertSame(0.01, FaceEmbedding::where('user_id', $this->student->user_id)->firstOrFail()->embedding_vector[0]);
        $this->assertStringNotContainsString('0.02', DB::table('face_reenrollment_requests')->value('encrypted_descriptors'));
        $this->assertStringNotContainsString('data:image/png', DB::table('face_reenrollment_requests')->value('encrypted_reference_image'));
        $this->assertArrayNotHasKey('encrypted_reference_image', $pending->toArray());

        $approvalPage = $this->actingAs($this->administrator)
            ->get(route('admin.face-reenrollment-requests.index'))
            ->assertOk()
            ->assertSee($this->student->university_id)
            ->assertSee('Protected biometric review')
            ->assertDontSee('encrypted_descriptors');
        $approvalUrl = route('admin.face-reenrollment-requests.approve', $pending);
        $this->postJson($approvalUrl)->assertUnprocessable();
        $preview = $this->postJson(route('safeguards.preview'), ['url' => $approvalUrl, 'method' => 'POST', 'data' => []])
            ->assertOk()->assertJsonPath('plan.password_required', false)->json();
        if ($directory = getenv('FINAL_IMPROVEMENT_UI_FIXTURES')) {
            file_put_contents($directory.'/face-approval.html', $approvalPage->getContent());
            file_put_contents($directory.'/face-approval-preview.json', json_encode($preview));
        }
        $this->post($approvalUrl, ['deletion_token' => $preview['token']])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0.02, FaceEmbedding::where('user_id', $this->student->user_id)->firstOrFail()->embedding_vector[0]);
        $this->assertSame('approved', $pending->fresh()->status);
        $this->assertNull($pending->fresh()->encrypted_descriptors);
        $this->assertNull($pending->fresh()->encrypted_reference_image);

        $this->actingAs($this->student)->postJson(route('student.face-enrollment.store'), $this->validPayload(0.03))->assertJsonPath('pending_approval', true);
        $pending->refresh();
        $url = route('admin.face-reenrollment-requests.reject', $pending);
        $preview = $this->actingAs($this->administrator)->postJson(route('safeguards.preview'), [
            'method' => 'POST', 'url' => $url, 'data' => [],
        ])->assertOk()->assertJsonPath('plan.password_required', false);
        $this->post($url, ['deletion_token' => $preview->json('token')])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('rejected', $pending->fresh()->status);
        $this->assertNull($pending->fresh()->encrypted_reference_image);
        $this->assertSame(0.02, FaceEmbedding::where('user_id', $this->student->user_id)->firstOrFail()->embedding_vector[0]);
    }

    public function test_pending_replacement_has_private_new_photo_and_actual_template_similarity(): void
    {
        $this->actingAs($this->student)->postJson(route('student.face-enrollment.store'), $this->validPayload(0.01))->assertOk();
        $this->postJson(route('student.face-enrollment.store'), $this->validPayload(0.02))->assertOk();
        $pending = FaceReenrollmentRequest::where('student_id', $this->student->user_id)->sole();
        $imageUrl = route('admin.face-reenrollment-requests.reference-image', $pending);
        $this->get($imageUrl)->assertForbidden();
        $this->actingAs($this->instructor)->get($imageUrl)->assertForbidden();
        $this->actingAs($this->administrator)->get($imageUrl)->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('no-store', $this->get($imageUrl)->headers->get('Cache-Control'));
        $this->get(route('admin.face-reenrollment-requests.index'))->assertOk()
            ->assertDontSee('88.7% similarity')->assertSee('View new face')
            ->assertSee('Numerical similarity information is confidential')
            ->assertDontSee('data:image/png')->assertDontSee('embedding_vector');

        $this->confirmedMutation('POST', route('admin.face-reenrollment-requests.approve', $pending))->assertRedirect();
        $this->get($imageUrl)->assertNotFound();
        $this->assertNull($pending->fresh()->encrypted_reference_image);
        $this->assertNull($pending->fresh()->encrypted_descriptors);
        $this->get(route('admin.face-reenrollment-requests.index'))->assertSee('Temporary review data deleted')->assertDontSee('View new face');
    }

    public function test_rejected_photo_is_unavailable_and_invalid_image_preserves_pending_request(): void
    {
        $service = app(FacialEnrollmentService::class);
        $service->replaceTemplates($this->administrator, $this->student, $this->validPayload()['descriptors'], $this->referenceImage());
        $service->requestReplacement($this->student, $this->validPayload(0.02)['descriptors'], $this->referenceImage());
        $pending = FaceReenrollmentRequest::where('student_id', $this->student->user_id)->sole();
        $this->actingAs($this->student)->postJson(route('student.face-enrollment.store'), array_replace($this->validPayload(), ['reference_image' => 'invalid']))->assertUnprocessable();
        $this->assertSame(0.02, $pending->fresh()->encrypted_descriptors[0][0]);
        $this->actingAs($this->administrator)->confirmedMutation('POST', route('admin.face-reenrollment-requests.reject', $pending))->assertRedirect();
        $this->get(route('admin.face-reenrollment-requests.reference-image', $pending))->assertNotFound();
        $this->assertNull($service->replacementComparison($pending->fresh()));
        $this->assertNull($pending->fresh()->encrypted_descriptors);
    }

    public function test_replacement_comparison_requires_compatible_complete_templates_and_checks_every_sample(): void
    {
        $service = app(FacialEnrollmentService::class);
        $service->replaceTemplates($this->administrator, $this->student, $this->validPayload()['descriptors'], $this->referenceImage());
        $descriptors = array_fill(0, 3, $this->descriptor());
        $descriptors[2] = $this->descriptor(value: 0.2);
        $service->requestReplacement($this->student, $descriptors, $this->referenceImage());
        $pending = FaceReenrollmentRequest::where('student_id', $this->student->user_id)->sole();
        $this->assertFalse($service->replacementComparison($pending)['matched']);
        $pending->model_version = 'incompatible';
        $this->assertNull($service->replacementComparison($pending));
    }

    public function test_only_active_student_accounts_are_eligible(): void
    {
        $this->actingAs($this->administrator);
        $inactiveStudent = User::create([
            'university_id' => 'INACTIVE-FACE-STUDENT',
            'email' => 'inactive.face.student@gmail.com',
            'password' => 'secret123',
            'first_name' => 'Inactive',
            'last_name' => 'Student',
            'role_id' => $this->student->role_id,
            'status' => 'Inactive',
        ]);

        $this->postJson(route('admin.face-enrollment.store', $this->student), $this->validPayload())->assertOk();
        $this->postJson(route('admin.face-enrollment.store', $inactiveStudent), $this->validPayload())->assertUnprocessable()->assertJsonValidationErrors('student');
        $this->postJson(route('admin.face-enrollment.store', $this->instructor), $this->validPayload())->assertUnprocessable()->assertJsonValidationErrors('student');
        $this->postJson(route('admin.face-enrollment.store', $this->administrator), $this->validPayload())->assertUnprocessable()->assertJsonValidationErrors('student');
        $this->postJson('/admin/face-enrollment/999999', $this->validPayload())->assertNotFound();
    }

    public function test_descriptor_shape_values_and_model_version_are_strictly_validated(): void
    {
        $this->actingAs($this->administrator);
        $validDescriptor = $this->descriptor();
        $invalidPayloads = [
            'two descriptors' => ['descriptors' => [$validDescriptor, $validDescriptor]],
            'four descriptors' => ['descriptors' => [$validDescriptor, $validDescriptor, $validDescriptor, $validDescriptor]],
            'short descriptor' => ['descriptors' => [array_slice($validDescriptor, 0, 127)]],
            'oversized descriptor' => ['descriptors' => [[...$validDescriptor, 0.5]]],
            'nested value' => ['descriptors' => [$this->descriptor([0 => [0.1]])]],
            'string value' => ['descriptors' => [$this->descriptor([0 => '0.1'])]],
            'null value' => ['descriptors' => [$this->descriptor([0 => null])]],
            'boolean value' => ['descriptors' => [$this->descriptor([0 => true])]],
            'NaN string' => ['descriptors' => [$this->descriptor([0 => 'NaN'])]],
        ];

        foreach ($invalidPayloads as $label => $payload) {
            $response = $this->postJson(route('admin.face-enrollment.store', $this->student), [
                ...$payload,
                'model_version' => config('biometrics.phase_2a_model_version'),
                'reference_image' => $this->referenceImage(),
            ]);
            $response->assertUnprocessable();
            $this->assertSame(0, FaceEmbedding::where('user_id', $this->student->user_id)->count(), $label);
        }

        $this->postJson(route('admin.face-enrollment.store', $this->student), [
            'descriptors' => [$validDescriptor, $validDescriptor, $validDescriptor],
            'model_version' => 'unsupported-model',
            'reference_image' => $this->referenceImage(),
        ])->assertUnprocessable()->assertJsonValidationErrors('model_version');

        $invalidImage = $this->validPayload();
        $invalidImage['reference_image'] = 'data:image/png;base64,not-an-image';
        $this->postJson(route('admin.face-enrollment.store', $this->student), $invalidImage)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reference_image');
    }

    public function test_front_enrollment_does_not_require_blink_and_preserves_legacy_templates_until_review(): void
    {
        $legacy = array_fill(0, 3, $this->descriptor());
        app(FacialEnrollmentService::class)->replaceTemplates($this->administrator, $this->student, $legacy, $this->referenceImage());
        $this->assertCount(3, $this->student->fresh()->embeddings);
        $this->assertTrue(app(FacialVerificationService::class)->verify($this->student, $this->descriptor())->matched);
        $payload = $this->validPayload();
        unset($payload['blink_confirmed']);
        $this->actingAs($this->student)->postJson(route('student.face-enrollment.store'), $payload)
            ->assertOk()->assertJsonPath('pending_approval', true);
        $this->assertCount(3, $this->student->fresh()->embeddings);
        $this->assertDatabaseCount('face_reenrollment_requests', 1);
    }

    public function test_approval_timestamps_display_philippine_time_without_changing_stored_utc_values(): void
    {
        app(FacialEnrollmentService::class)->requestReplacement($this->student, $this->validPayload()['descriptors'], $this->referenceImage());
        $request = FaceReenrollmentRequest::where('student_id', $this->student->user_id)->sole();
        $request->update([
            'requested_at' => '2026-11-10 05:22:00',
            'reviewed_at' => '2026-11-10 23:33:00',
            'reviewed_by' => $this->administrator->user_id,
            'status' => 'approved',
            'encrypted_descriptors' => null,
            'encrypted_reference_image' => null,
        ]);
        $before = DB::table('face_reenrollment_requests')->where('request_id', $request->request_id)->first();

        $this->actingAs($this->administrator)->get(route('admin.face-reenrollment-requests.index'))
            ->assertOk()
            ->assertSee('Philippine time (UTC+08:00)')
            ->assertSee('Nov 10, 2026')
            ->assertSee('1:22 PM PHT')
            ->assertSee('Nov 11, 2026')
            ->assertSee('7:33 AM PHT')
            ->assertSee('datetime="2026-11-10T05:22:00+00:00"', false)
            ->assertDontSee('5:22 AM');

        $after = DB::table('face_reenrollment_requests')->where('request_id', $request->request_id)->first();
        $this->assertEquals($before, $after);
        $this->assertSame('UTC', config('app.timezone'));
    }

    public function test_success_stores_exactly_one_private_template_and_safe_audit_metadata(): void
    {
        $response = $this->actingAs($this->administrator)
            ->postJson(route('admin.face-enrollment.store', $this->student), $this->validPayload())
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('university_id', $this->student->university_id)
            ->assertJsonPath('template_count', 1)
            ->assertJsonPath('model_version', config('biometrics.phase_2a_model_version'));

        $templates = FaceEmbedding::where('user_id', $this->student->user_id)->get();
        $this->assertCount(1, $templates);
        $this->assertTrue($templates->every(fn ($template) => $template->model_version === config('biometrics.phase_2a_model_version')));
        $this->assertArrayNotHasKey('embedding_vector', $templates->first()->toArray());
        $this->assertStringNotContainsString('embedding_vector', $response->getContent());
        $this->assertStringNotContainsString((string) $this->descriptor()[0], $response->getContent());
        $this->assertSame(0, DB::table('face_images')->count());

        $log = SystemLog::where('action', 'facial_enrollment')->sole();
        $this->assertSame($this->administrator->user_id, $log->user_id);
        $this->assertStringContainsString('"target_student_id":'.$this->student->user_id, $log->description);
        $this->assertStringNotContainsString('embedding', $log->description);
        $this->assertStringNotContainsString((string) $this->descriptor()[0], $log->description);
    }

    public function test_reenrollment_replaces_templates_and_failed_validation_preserves_previous_rows(): void
    {
        config(['deployment.mode' => 'cloud', 'deployment.browser_monitoring' => true]);

        app('url')->forceScheme('https');

        $this->actingAs($this->administrator)
            ->postJson(route('admin.face-enrollment.store', $this->student), $this->validPayload(0.01))
            ->assertOk();
        $originalIds = FaceEmbedding::where('user_id', $this->student->user_id)->pluck('embedding_id');

        $this->confirmedMutation('POST', route('admin.face-enrollment.store', $this->student), $this->validPayload(0.02), true)->assertOk();
        $replacement = FaceEmbedding::where('user_id', $this->student->user_id)->get();
        $this->assertCount(1, $replacement);
        $this->assertEmpty($replacement->pluck('embedding_id')->intersect($originalIds));
        $this->assertSame(0.02, $replacement->first()->embedding_vector[0]);

        $replacementIds = $replacement->pluck('embedding_id')->all();
        $invalid = $this->validPayload(0.03);
        $invalid['descriptors'] = [];
        $this->confirmedMutation('POST', route('admin.face-enrollment.store', $this->student), $invalid, true)->assertUnprocessable();
        $this->assertSame($replacementIds, FaceEmbedding::where('user_id', $this->student->user_id)->pluck('embedding_id')->all());
    }

    public function test_failed_guard_audit_preserves_old_templates_and_reference_files(): void
    {
        Storage::fake('local');
        $this->actingAs($this->administrator)->postJson(route('admin.face-enrollment.store', $this->student), $this->validPayload())->assertOk();
        $oldIds = FaceEmbedding::where('user_id', $this->student->getKey())->pluck('embedding_id')->all();
        $path = 'face-images/synthetic-reference.jpg';
        Storage::disk('local')->put($path, 'Synthetic fixture');
        FaceImage::create(['user_id' => $this->student->getKey(), 'image_path' => $path, 'captured_at' => now(), 'expires_at' => now()->addDay()]);
        SystemLog::creating(function ($log) {
            if ($log->action === 'admin.face-enrollment.store') {
                throw new \RuntimeException('Synthetic guard audit failure');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->confirmedMutation('POST', route('admin.face-enrollment.store', $this->student), $this->validPayload(0.02), true);
            $this->fail('Expected audit failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic guard audit failure', $exception->getMessage());
        } finally {
            SystemLog::flushEventListeners();
        }
        $this->assertSame($oldIds, FaceEmbedding::where('user_id', $this->student->getKey())->pluck('embedding_id')->all());
        Storage::disk('local')->assertExists($path);
        $this->assertDatabaseHas('face_images', ['user_id' => $this->student->getKey(), 'image_path' => $path]);
    }

    public function test_enrolled_reference_image_is_not_stored_and_only_embeddings_are_kept(): void
    {
        $this->actingAs($this->administrator)
            ->postJson(route('admin.face-enrollment.store', $this->student), $this->validPayload())
            ->assertOk();

        $this->assertSame(0, FaceImage::where('user_id', $this->student->user_id)->count());
        $this->assertSame(1, FaceEmbedding::where('user_id', $this->student->user_id)->count());
    }

    public function test_admin_page_lists_only_active_students_without_exposing_embeddings(): void
    {
        FaceEmbedding::forceCreate([
            'user_id' => $this->student->user_id,
            'embedding_vector' => $this->descriptor(),
            'model_version' => config('biometrics.phase_2a_model_version'),
        ]);
        $inactiveStudent = User::create([
            'university_id' => 'HIDDEN-INACTIVE-STUDENT',
            'email' => 'hidden.inactive@gmail.com',
            'password' => 'secret123',
            'first_name' => 'Hidden',
            'last_name' => 'Inactive',
            'role_id' => $this->student->role_id,
            'status' => 'Inactive',
        ]);

        $response = $this->actingAs($this->administrator)->get(route('admin.face-enrollment'));
        $response->assertOk()
            ->assertSee($this->student->university_id)
            ->assertSee('BSIT-3A')
            ->assertSee('Re-enroll')
            ->assertSee('Consent prerequisite')
            ->assertDontSee($inactiveStudent->university_id)
            ->assertDontSee('embedding_vector')
            ->assertDontSee((string) $this->descriptor()[0]);

        User::whereHas('role', fn ($role) => $role->where('role_name', 'Student'))->update(['status' => 'Inactive']);
        $this->get(route('admin.face-enrollment'))->assertOk()->assertSee('No active Students found.');
    }

    public function test_unsafe_public_biometric_endpoints_are_unavailable(): void
    {
        $this->getJson('/api/attendance/descriptors')->assertNotFound();
        $this->postJson('/api/user/face-descriptor', ['descriptor' => $this->descriptor()])->assertNotFound();
        $this->postJson('/api/attendance/face', ['user_id' => $this->student->user_id])->assertNotFound();
    }

    public function test_local_model_assets_match_sha256_manifest_exactly(): void
    {
        $directory = public_path('models/face-api');
        $manifest = json_decode(file_get_contents($directory.'/sha256-manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        $expectedFiles = collect($manifest['files'])->keys()->sort()->values()->all();
        $actualFiles = collect(scandir($directory))
            ->reject(fn ($file) => in_array($file, ['.', '..', 'sha256-manifest.json'], true))
            ->sort()
            ->values()
            ->all();

        $this->assertSame('sha256', $manifest['algorithm']);
        $this->assertSame($expectedFiles, $actualFiles);
        foreach ($manifest['files'] as $file => $expectedHash) {
            $this->assertSame($expectedHash, hash_file('sha256', $directory.'/'.$file), $file);
        }
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }

    /** @return array<int, mixed> */
    private function descriptor(array $replacements = [], float $value = 0.01): array
    {
        return array_replace(array_fill(0, 128, $value), $replacements);
    }

    private function validPayload(float $value = 0.01): array
    {
        return [
            'descriptors' => [$this->descriptor(value: $value)],
            'model_version' => config('biometrics.phase_2a_model_version'),
            'reference_image' => $this->referenceImage(),
        ];
    }

    private function referenceImage(): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Zl1sAAAAASUVORK5CYII=';
    }
}
