<?php

namespace App\Services\Hybrid;

use App\Models\FaceEmbedding;
use App\Models\SystemLog;
use App\Models\User;
use App\Services\Biometrics\FaceDescriptorValidator;
use Illuminate\Encryption\Encrypter;

final class BiometricExchange
{
    public const PATH = '/api/hybrid/biometrics';

    public static function enabled(): bool
    {
        return config('hybrid.enabled') && config('hybrid.biometric_enabled')
            && config('hybrid.station_id') && strlen((string) config('hybrid.biometric_secret')) >= 32
            && ! hash_equals((string) config('hybrid.secret'), (string) config('hybrid.biometric_secret'));
    }

    public static function phoneEnabled(): bool
    {
        return (self::enabled() || config('deployment.browser_monitoring')) && config('biometrics.phone_enrollment');
    }

    public function cipher(): Encrypter
    {
        return new Encrypter(hash('sha256', 'VeriFaceX biometric exchange v1\0'.config('hybrid.biometric_secret'), true), 'AES-256-CBC');
    }

    public function eligible(User $student): bool
    {
        return $student->status === 'Active' && $student->role === 'Student'
            && $student->privacy_consent_at && $student->privacy_consent_version;
    }

    public function identity(User $student): array
    {
        return ['university_id' => $student->university_id, 'email' => $student->email,
            'consent_version' => $student->privacy_consent_version];
    }

    public function snapshot(User $student): array
    {
        $rows = FaceEmbedding::where('user_id', $student->getKey())->orderBy('embedding_id')->get();
        abort_if($rows->contains(fn ($row) => $row->model_version !== config('biometrics.phase_2a_model_version')), 409, 'model_review_required');
        $templates = $rows->map(fn ($row) => $row->embedding_vector)->all();
        $this->validateTemplates($templates);

        return $templates;
    }

    public function validateTemplates(mixed $templates): void
    {
        abort_unless(is_array($templates) && array_is_list($templates) && in_array(count($templates), [0, 1, 3], true), 422, 'invalid_templates');
        foreach ($templates as $template) {
            abort_unless(FaceDescriptorValidator::isValid($template), 422, 'invalid_templates');
        }
    }

    public function revision(array $templates): string
    {
        // Numeric values survive JSON's integer/float normalization across installations.
        return hash('sha256', json_encode([config('biometrics.phase_2a_model_version'), $templates], JSON_THROW_ON_ERROR));
    }

    public function replace(User $student, array $templates): void
    {
        $this->validateTemplates($templates);
        abort_if($templates === [], 409, 'empty_templates_not_propagated');
        FaceEmbedding::where('user_id', $student->getKey())->delete();
        foreach ($templates as $template) {
            FaceEmbedding::forceCreate(['user_id' => $student->getKey(), 'embedding_vector' => $template,
                'model_version' => config('biometrics.phase_2a_model_version')]);
        }
        SystemLog::create(['user_id' => $student->getKey(), 'action' => 'biometric_templates_synchronized',
            'description' => 'Approved templates synchronized by authenticated laboratory station; no image transferred.',
            'timestamp' => now()]);
    }
}
