<?php

namespace App\Services\Biometrics;

use App\Models\FaceEmbedding;
use App\Models\FaceImage;
use App\Models\FaceReenrollmentRequest;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class FacialEnrollmentService
{
    public function requestReplacement(User $student, array $descriptors, string $referenceImage): array
    {
        return DB::transaction(function () use ($student, $descriptors, $referenceImage): array {
            $student = $this->activeStudent($student, true);
            $this->decodeReferenceImage($referenceImage);
            $modelVersion = (string) config('biometrics.phase_2a_model_version');

            FaceReenrollmentRequest::updateOrCreate(
                ['student_id' => $student->user_id],
                [
                    'encrypted_descriptors' => array_values($descriptors),
                    'encrypted_reference_image' => $referenceImage,
                    'model_version' => $modelVersion,
                    'status' => 'pending',
                    'reviewed_by' => null,
                    'requested_at' => now(),
                    'reviewed_at' => null,
                ],
            );
            $this->audit($student, 'facial_reenrollment_requested', $student, count($descriptors), $modelVersion);

            return [
                'success' => true,
                'pending_approval' => true,
                'university_id' => $student->university_id,
                'student_name' => $student->full_name,
                'template_count' => count($descriptors),
                'model_version' => $modelVersion,
            ];
        });
    }

    /** A distance-derived review score, rather than a probability of identity. */
    public function replacementComparison(FaceReenrollmentRequest $request): ?array
    {
        if ($request->status !== 'pending' || $request->model_version !== config('biometrics.phase_2a_model_version')) {
            return null;
        }

        $descriptors = $request->encrypted_descriptors;
        $templates = $request->student->embeddings
            ->where('model_version', $request->model_version)
            ->filter(fn (FaceEmbedding $template): bool => FaceDescriptorValidator::isValid($template->embedding_vector));
        if (! is_array($descriptors) || ! in_array(count($descriptors), [1, 3], true) || $templates->isEmpty()) {
            return null;
        }

        $verification = app(FacialVerificationService::class);
        $distances = [];
        foreach ($descriptors as $descriptor) {
            if (! FaceDescriptorValidator::isValid($descriptor)) {
                return null;
            }
            $distances[] = $templates->min(fn (FaceEmbedding $template): float => $verification->euclideanDistance($descriptor, $template->embedding_vector));
        }

        return [
            'percentage' => round(max(0, min(1, 1 - array_sum($distances) / count($distances))) * 100, 1),
            'matched' => max($distances) <= (float) config('biometrics.verification_threshold'),
        ];
    }

    public function approveReplacement(User $administrator, FaceReenrollmentRequest $request): array
    {
        return DB::transaction(function () use ($administrator, $request): array {
            $this->activeStudent($request->student, true);
            $pending = FaceReenrollmentRequest::whereKey($request->request_id)->lockForUpdate()->firstOrFail();
            if ($pending->status !== 'pending' || ! is_array($pending->encrypted_descriptors) || ! is_string($pending->encrypted_reference_image)) {
                throw ValidationException::withMessages(['request' => 'This re-enrollment request is no longer pending.']);
            }

            $result = $this->replaceTemplates($administrator, $pending->student, $pending->encrypted_descriptors, $pending->encrypted_reference_image);
            $pending->update(['status' => 'approved', 'reviewed_by' => $administrator->user_id, 'reviewed_at' => now(), 'encrypted_descriptors' => null, 'encrypted_reference_image' => null]);

            return $result;
        });
    }

    public function rejectReplacement(User $administrator, FaceReenrollmentRequest $request): void
    {
        DB::transaction(function () use ($administrator, $request): void {
            User::whereKey($request->student_id)->lockForUpdate()->firstOrFail();
            $pending = FaceReenrollmentRequest::whereKey($request->request_id)->where('status', 'pending')->lockForUpdate()->firstOrFail();
            $pending->update(['status' => 'rejected', 'reviewed_by' => $administrator->user_id, 'reviewed_at' => now(), 'encrypted_descriptors' => null, 'encrypted_reference_image' => null]);
            $this->audit($administrator, 'facial_reenrollment_rejected', $pending->student, 0, $pending->model_version);
        });
    }

    /**
     * @param  array<int, array<int, int|float>>  $descriptors
     * @return array{success: true, university_id: string, student_name: string, template_count: int, model_version: string}
     */
    public function replaceTemplates(User $actor, User $selectedUser, array $descriptors, string $referenceImage): array
    {
        $this->activeStudent($selectedUser);
        $modelVersion = (string) config('biometrics.phase_2a_model_version');
        $this->decodeReferenceImage($referenceImage);

        $oldPaths = [];
        $result = DB::transaction(function () use ($actor, $selectedUser, $descriptors, $modelVersion, &$oldPaths): array {
            $student = $this->activeStudent($selectedUser, true);

            $previousCount = FaceEmbedding::where('user_id', $student->user_id)->count();
            $oldPaths = FaceImage::where('user_id', $student->user_id)->pluck('image_path')->all();
            FaceEmbedding::where('user_id', $student->user_id)->delete();
            FaceImage::where('user_id', $student->user_id)->delete();

            foreach ($descriptors as $descriptor) {
                FaceEmbedding::forceCreate([
                    'user_id' => $student->user_id,
                    'embedding_vector' => array_values($descriptor),
                    'model_version' => $modelVersion,
                ]);
            }

            $templateCount = FaceEmbedding::where('user_id', $student->user_id)->count();
            $this->audit($actor, $previousCount > 0 ? 'facial_reenrollment' : 'facial_enrollment', $student, $templateCount, $modelVersion);

            return [
                'success' => true,
                'university_id' => $student->university_id,
                'student_name' => $student->full_name,
                'template_count' => $templateCount,
                'model_version' => $modelVersion,
            ];
        });

        DB::afterCommit(fn () => Storage::disk('local')->delete($oldPaths));

        return $result;
    }

    /** @return array{0: string, 1: string} */
    public function decodeReferenceImage(string $dataUrl): array
    {
        if (! preg_match('/^data:(image\/(?:jpeg|png|webp));base64,([A-Za-z0-9+\/=\r\n]+)$/', $dataUrl, $matches)) {
            throw ValidationException::withMessages(['reference_image' => 'The reference image must be a JPEG, PNG, or WebP camera image.']);
        }

        $bytes = base64_decode($matches[2], true);
        if ($bytes === false || strlen($bytes) === 0 || strlen($bytes) > 1_000_000) {
            throw ValidationException::withMessages(['reference_image' => 'The reference image is invalid or exceeds 1 MB.']);
        }

        $details = @getimagesizefromstring($bytes);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if ($details === false || ! isset($allowed[$details['mime']]) || $details['mime'] !== $matches[1] || $details[0] > 1024 || $details[1] > 1024) {
            throw ValidationException::withMessages(['reference_image' => 'The reference image content or dimensions are invalid.']);
        }

        return [$bytes, $allowed[$details['mime']]];
    }

    private function activeStudent(User $selectedUser, bool $lock = false): User
    {
        $query = User::query()->whereKey($selectedUser->user_id)->where('status', 'Active')
            ->whereHas('role', fn ($role) => $role->where('role_name', 'Student'));
        $student = ($lock ? $query->lockForUpdate() : $query)->first();
        if (! $student || (config('hybrid.enabled') && ! $student->privacy_consent_at)) {
            throw ValidationException::withMessages(['student' => 'Facial enrollment is limited to active Student accounts.']);
        }

        return $student;
    }

    private function audit(User $actor, string $action, User $student, int $templateCount, string $modelVersion): void
    {
        SystemLog::create([
            'user_id' => $actor->user_id,
            'action' => $action,
            'description' => json_encode(['target_student_id' => $student->user_id, 'template_count' => $templateCount, 'model_version' => $modelVersion], JSON_THROW_ON_ERROR),
            'ip_address' => request()->ip(),
            'timestamp' => now(),
        ]);
    }
}
