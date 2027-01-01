<?php

namespace Tests\Feature;

use App\Models\FaceEmbedding;
use App\Models\User;
use App\Services\Hybrid\BiometricExchange;
use App\Services\Hybrid\SynchronizeBiometrics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BiometricSynchronizationTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private BiometricExchange $exchange;

    private string $checkpoint;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['deployment.mode' => 'cloud', 'hybrid.enabled' => true, 'hybrid.biometric_enabled' => true,
            'biometrics.phone_enrollment' => true, 'hybrid.station_id' => 'synthetic-station',
            'hybrid.biometric_secret' => str_repeat('synthetic-test-only-', 3), 'hybrid.cloud_url' => 'https://cloud.test']);
        $this->student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $this->student->update(['privacy_consent_at' => now(), 'privacy_consent_version' => '2026-09-05']);
        $this->exchange = app(BiometricExchange::class);
        $this->checkpoint = tempnam(sys_get_temp_dir(), 'vx-face-');
        unlink($this->checkpoint);
        config(['hybrid.biometric_state_path' => $this->checkpoint]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        foreach ([$this->checkpoint, $this->checkpoint.'.lock', $this->checkpoint.'.tmp'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        parent::tearDown();
    }

    private function templates(float $value = .01): array
    {
        return array_fill(0, 3, array_fill(0, 128, $value));
    }

    private function document(array $overrides = []): array
    {
        return array_replace(['nonce' => bin2hex(random_bytes(32)), 'identity' => $this->exchange->identity($this->student),
            'model' => config('biometrics.phase_2a_model_version'), 'base' => null, 'changed' => true, 'templates' => $this->templates()], $overrides);
    }

    private function signed(array $data, ?string $time = null, ?string $secret = null)
    {
        $body = json_encode(['payload' => $this->exchange->cipher()->encryptString(json_encode($data))]);
        $time ??= (string) now()->timestamp;
        $signature = hash_hmac('sha256', "POST\n".BiometricExchange::PATH."\n".$time."\n".hash('sha256', $body), $secret ?? config('hybrid.biometric_secret'));

        return $this->call('POST', 'https://localhost'.BiometricExchange::PATH, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HYBRID_STATION' => 'synthetic-station', 'HTTP_X_HYBRID_TIME' => $time,
            'HTTP_X_HYBRID_SIGNATURE' => $signature], $body);
    }

    public function test_phone_self_enrollment_is_opt_in_scoped_and_encrypted(): void
    {
        $page = $this->actingAs($this->student)->get(route('student.face-enrollment.show'))->assertOk()->assertSee('My Face Enrollment');
        if ($fixture = getenv('PHONE_ENROLLMENT_FIXTURE')) {
            file_put_contents($fixture, $page->getContent());
        }
        $payload = ['biometric_sync_consent' => true, 'model_version' => config('biometrics.phase_2a_model_version'), 'descriptors' => [$this->templates()[0]],
            'reference_image' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Y9Zl1sAAAAASUVORK5CYII='];
        $this->postJson(route('student.face-enrollment.store'), [...$payload, 'biometric_sync_consent' => false])->assertUnprocessable();
        $this->postJson(route('student.face-enrollment.store'), $payload)->assertOk();
        $this->assertCount(1, $this->exchange->snapshot($this->student));
        $this->assertStringContainsString('encrypted_template', DB::table('face_embeddings')->where('user_id', $this->student->getKey())->value('embedding_vector'));
        $this->postJson(route('student.face-enrollment.store'), [...$payload, 'descriptors' => [$this->templates(.02)[0]]])
            ->assertOk()->assertJsonPath('pending_approval', true);
        $this->assertEquals([$this->templates()[0]], $this->exchange->snapshot($this->student));
        config(['biometrics.phone_enrollment' => false]);
        $this->postJson(route('student.face-enrollment.store'), $payload)->assertForbidden();
        $this->get(route('student.face-enrollment.show'))->assertSee('Face enrollment at the laboratory');
    }

    public function test_phone_enrollment_requires_consent_and_student_role(): void
    {
        $this->student->update(['privacy_consent_at' => null]);
        $this->actingAs($this->student)->postJson(route('student.face-enrollment.store'), [
            'biometric_sync_consent' => true, 'model_version' => config('biometrics.phase_2a_model_version'), 'descriptors' => [$this->templates()[0]],
            'reference_image' => 'data:image/png;base64,AAAA'])->assertForbidden();
        $instructor = User::whereHas('role', fn ($q) => $q->where('role_name', 'Instructor'))->firstOrFail();
        $this->actingAs($instructor)->postJson(route('student.face-enrollment.store'), [])->assertForbidden();
    }

    public function test_signed_exchange_rejects_wrong_key_stale_replay_and_disabled_feature(): void
    {
        $data = $this->document();
        $this->signed($data, secret: str_repeat('wrong-', 10))->assertForbidden();
        $this->signed($data, (string) now()->subMinutes(2)->timestamp)->assertForbidden();
        $response = $this->signed($data)->assertOk();
        $this->assertArrayNotHasKey('templates', $response->json());
        $this->assertStringNotContainsString($this->student->email, $response->getContent());
        $this->signed($data)->assertConflict();
        $this->assertSame(3, FaceEmbedding::where('user_id', $this->student->getKey())->count());
        config(['hybrid.biometric_enabled' => false]);
        $this->signed($this->document())->assertNotFound();
    }

    public function test_identity_consent_and_payload_validation_prevent_wrong_student_changes(): void
    {
        $identity = $this->exchange->identity($this->student);
        $this->signed($this->document(['identity' => [...$identity, 'email' => 'other@example.test']]))->assertForbidden();
        $this->signed($this->document(['identity' => [...$identity, 'consent_version' => 'different']]))->assertForbidden();
        $this->signed($this->document(['templates' => [[1]]]))->assertUnprocessable();
        $this->signed($this->document(['model' => 'unknown']))->assertUnprocessable();
        $this->assertSame(0, FaceEmbedding::where('user_id', $this->student->getKey())->count());
    }

    public function test_cloud_change_is_returned_and_divergent_replacements_are_not_overwritten(): void
    {
        $this->exchange->replace($this->student, $this->templates(.02));
        $this->signed($this->document())->assertConflict();
        $response = $this->signed($this->document(['changed' => false]))->assertOk();
        $decoded = json_decode($this->exchange->cipher()->decryptString($response->json('payload')), true);
        $this->assertEquals($this->templates(.02), $decoded['templates']);
        $base = $this->exchange->revision($this->templates(.02));
        $this->signed($this->document(['base' => $base]))->assertOk();
        $this->assertEquals($this->templates(), $this->exchange->snapshot($this->student));
        $this->signed($this->document(['base' => $base]))->assertOk(); // Idempotent retry with a fresh nonce.
    }

    private function remote(array $templates): void
    {
        Http::swap(new Factory);
        Http::fake(function ($request) use ($templates) {
            $data = json_decode($this->exchange->cipher()->decryptString($request->data()['payload']), true);
            $response = ['nonce' => $data['nonce'], 'identity' => $data['identity'], 'templates' => $templates,
                'revision' => $this->exchange->revision($templates)];

            return Http::response(['payload' => $this->exchange->cipher()->encryptString(json_encode($response))]);
        });
    }

    public function test_local_pull_offline_recovery_and_encrypted_checkpoint(): void
    {
        config(['deployment.mode' => 'lab']);
        Http::fake(fn () => Http::failedConnection());
        $this->assertTrue(app(SynchronizeBiometrics::class)->run($this->exchange)['offline']);
        $this->remote($this->templates());
        $result = app(SynchronizeBiometrics::class)->run($this->exchange);
        $this->assertSame(1, $result['synchronized']);
        $this->assertEquals($this->templates(), $this->exchange->snapshot($this->student));
        $this->assertIsArray(json_decode(Crypt::decryptString(file_get_contents($this->checkpoint)), true));
        $this->assertStringNotContainsString($this->student->email, file_get_contents($this->checkpoint));
        $this->assertSame(1, app(SynchronizeBiometrics::class)->run($this->exchange)['synchronized']);
        $this->assertSame(3, FaceEmbedding::where('user_id', $this->student->getKey())->count());
    }

    public function test_local_push_contains_no_images_and_http_conflicts_preserve_templates(): void
    {
        config(['deployment.mode' => 'lab']);
        $this->exchange->replace($this->student, $this->templates());
        $this->remote($this->templates());
        app(SynchronizeBiometrics::class)->run($this->exchange);
        Http::assertSent(function ($request) {
            $data = json_decode($this->exchange->cipher()->decryptString($request->data()['payload']), true);

            return $data['changed'] === true && ! isset($data['reference_image']) && count($data['templates']) === 3;
        });
        Http::swap(new Factory);
        Http::fake(fn () => Http::response([], 409));
        $this->assertSame(1, app(SynchronizeBiometrics::class)->run($this->exchange)['conflicts']);
        $this->assertEquals($this->templates(), $this->exchange->snapshot($this->student));
    }

    public function test_local_concurrent_change_and_tampered_response_are_preserved(): void
    {
        config(['deployment.mode' => 'lab']);
        Http::fake(function ($request) {
            $data = json_decode($this->exchange->cipher()->decryptString($request->data()['payload']), true);
            $this->exchange->replace($this->student, $this->templates(.03));

            return Http::response(['payload' => $this->exchange->cipher()->encryptString(json_encode([
                'nonce' => $data['nonce'], 'identity' => $data['identity'], 'templates' => $this->templates(),
                'revision' => $this->exchange->revision($this->templates())]))]);
        });
        $this->assertSame(1, app(SynchronizeBiometrics::class)->run($this->exchange)['blocked']);
        $this->assertEquals($this->templates(.03), $this->exchange->snapshot($this->student));
        Http::swap(new Factory);
        Http::fake(fn () => Http::response(['payload' => 'tampered']));
        $this->assertSame(1, app(SynchronizeBiometrics::class)->run($this->exchange)['blocked']);
        $this->assertEquals($this->templates(.03), $this->exchange->snapshot($this->student));
    }

    public function test_removed_templates_are_not_silently_restored_and_keys_are_separate(): void
    {
        config(['deployment.mode' => 'lab']);
        $this->remote($this->templates());
        app(SynchronizeBiometrics::class)->run($this->exchange);
        FaceEmbedding::where('user_id', $this->student->getKey())->delete();
        $this->assertSame(1, app(SynchronizeBiometrics::class)->run($this->exchange)['conflicts']);
        config(['hybrid.secret' => config('hybrid.biometric_secret')]);
        $this->assertFalse(BiometricExchange::enabled());
    }
}
