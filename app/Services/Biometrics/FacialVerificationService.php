<?php

namespace App\Services\Biometrics;

use App\Models\FaceEmbedding;
use App\Models\User;
use Illuminate\Support\Collection;

final class FacialVerificationService
{
    /** @return array{matched:bool,user_id:?int,first_name:?string,distance:?float,model_version:string,reason:?string} */
    public function identifyOneForEntryEvidence(array $descriptor): array
    {
        $threshold = (float) config('biometrics.identification_threshold', 0.45);
        $minimumMargin = (float) config('biometrics.identification_margin', 0.08);
        $modelVersion = (string) config('biometrics.phase_2a_model_version');
        $templates = FaceEmbedding::query()
            ->where('model_version', $modelVersion)
            ->whereHas('user', fn ($query) => $query->where('status', 'Active')
                ->whereHas('role', fn ($role) => $role->where('role_name', 'Student')))
            ->with('user:user_id,first_name')
            ->get(['embedding_id', 'user_id', 'embedding_vector', 'model_version'])
            ->filter(fn (FaceEmbedding $template): bool => FaceDescriptorValidator::isValid($template->embedding_vector));
        $match = $this->closestRegisteredStudent($descriptor, $templates);
        $matched = $match !== null && $match['distance'] <= $threshold
            && ($match['runner_up_distance'] === null || $minimumMargin <= $match['runner_up_distance'] - $match['distance']);

        return [
            'matched' => $matched,
            'user_id' => $matched ? $match['student']->user_id : null,
            'first_name' => $matched ? $match['student']->first_name : null,
            'distance' => $match['distance'] ?? null,
            'model_version' => $modelVersion,
            'reason' => $matched ? null : 'no_confident_match',
        ];
    }

    /**
     * @param  array<int, array{face_index:int, descriptor:array<int, mixed>}>  $faces
     * @return array<int, array{face_index:int, matched:bool, first_name:?string}>
     */
    public function identify(array $faces): array
    {
        $threshold = (float) config('biometrics.identification_threshold', 0.45);
        $minimumMargin = (float) config('biometrics.identification_margin', 0.08);
        $modelVersion = (string) config('biometrics.phase_2a_model_version');
        $templates = FaceEmbedding::query()
            ->where('model_version', $modelVersion)
            ->whereHas('user', fn ($query) => $query
                ->where('status', 'Active')
                ->whereHas('role', fn ($role) => $role->where('role_name', 'Student')))
            ->with('user:user_id,first_name')
            ->get(['embedding_id', 'user_id', 'embedding_vector', 'model_version'])
            ->filter(fn (FaceEmbedding $template): bool => FaceDescriptorValidator::isValid($template->embedding_vector));

        return collect($faces)->map(function (array $face) use ($templates, $threshold, $minimumMargin): array {
            $match = $this->closestRegisteredStudent($face['descriptor'], $templates);
            $matched = $match !== null
                && $match['distance'] <= $threshold
                && ($match['runner_up_distance'] === null
                    || $minimumMargin <= $match['runner_up_distance'] - $match['distance']);

            return [
                'face_index' => $face['face_index'],
                'matched' => $matched,
                'first_name' => $matched ? $match['student']->first_name : null,
            ];
        })->values()->all();
    }

    /** @param array<int, array<int, mixed>> $liveDescriptors */
    public function verifyBestCandidate(User $student, array $liveDescriptors): FacialVerificationResult
    {
        $results = collect($liveDescriptors)
            ->map(function (array $descriptor, int $index) use ($student): FacialVerificationResult {
                $result = $this->verify($student, $descriptor);

                return new FacialVerificationResult(
                    $result->matched,
                    $result->reason,
                    $result->bestDistance,
                    $result->threshold,
                    $result->templateCount,
                    $result->modelVersion,
                    $index,
                );
            });

        return $results
            ->sortBy(fn (FacialVerificationResult $result): array => [
                $result->matched ? 0 : 1,
                $result->bestDistance ?? INF,
            ])
            ->first();
    }

    /** @param array<int, mixed> $liveDescriptor */
    public function verify(User $student, array $liveDescriptor): FacialVerificationResult
    {
        $threshold = (float) config('biometrics.verification_threshold');
        $modelVersion = (string) config('biometrics.phase_2a_model_version');

        if (! FaceDescriptorValidator::isValid($liveDescriptor)) {
            return $this->result(false, 'malformed_live_descriptor', null, $threshold, 0, $modelVersion);
        }

        if (! $student->role()->where('role_name', 'Student')->exists()) {
            return $this->result(false, 'non_student_account', null, $threshold, 0, $modelVersion);
        }

        if ($student->status !== 'Active') {
            return $this->result(false, 'inactive_student', null, $threshold, 0, $modelVersion);
        }

        // This query is deliberately scoped to the barcode-identified target Student only.
        $templates = $this->templatesFor($student);

        if ($templates->isEmpty()) {
            return $this->result(false, 'no_enrollment', null, $threshold, 0, $modelVersion);
        }

        $compatibleTemplates = $this->compatibleTemplates($templates, $modelVersion);

        if ($compatibleTemplates->isEmpty()) {
            return $this->result(false, 'incompatible_templates', null, $threshold, 0, $modelVersion);
        }

        $bestDistance = $compatibleTemplates
            ->map(fn (FaceEmbedding $template): float => $this->euclideanDistance($liveDescriptor, $template->embedding_vector))
            ->min();
        $matched = $bestDistance <= $threshold;

        return $this->result(
            $matched,
            $matched ? null : 'face_mismatch',
            $bestDistance,
            $threshold,
            $compatibleTemplates->count(),
            $modelVersion,
        );
    }

    public function compatibleTemplateCount(User $student): int
    {
        return $this->compatibleTemplates(
            $this->templatesFor($student),
            (string) config('biometrics.phase_2a_model_version'),
        )->count();
    }

    private function templatesFor(User $student)
    {
        return FaceEmbedding::query()
            ->where('user_id', $student->user_id)
            ->get(['embedding_id', 'embedding_vector', 'model_version']);
    }

    private function compatibleTemplates($templates, string $modelVersion)
    {
        return $templates
            ->where('model_version', $modelVersion)
            ->filter(fn (FaceEmbedding $template): bool => FaceDescriptorValidator::isValid($template->embedding_vector));
    }

    /**
     * @param  array<int, int|float>  $first
     * @param  array<int, int|float>  $second
     */
    public function euclideanDistance(array $first, array $second): float
    {
        $sum = 0.0;

        foreach ($first as $index => $value) {
            $difference = $value - $second[$index];
            $sum += $difference ** 2;
        }

        return sqrt($sum);
    }

    /**
     * @param  Collection<int, FaceEmbedding>  $templates
     * @return array{student:User, distance:float, runner_up_distance:?float}|null
     */
    private function closestRegisteredStudent(array $descriptor, Collection $templates): ?array
    {
        if (! FaceDescriptorValidator::isValid($descriptor) || $templates->isEmpty()) {
            return null;
        }

        $rankedStudents = $templates
            ->groupBy('user_id')
            ->map(function (Collection $studentTemplates) use ($descriptor): array {
                $template = $studentTemplates->first();

                return [
                    'student' => $template->user,
                    'distance' => $studentTemplates
                        ->map(fn (FaceEmbedding $candidate): float => $this->euclideanDistance($descriptor, $candidate->embedding_vector))
                        ->min(),
                ];
            })
            ->sortBy('distance')
            ->values();

        $match = $rankedStudents->first();

        return $match && $match['student'] ? [
            'student' => $match['student'],
            'distance' => $match['distance'],
            'runner_up_distance' => $rankedStudents->get(1)['distance'] ?? null,
        ] : null;
    }

    private function result(
        bool $matched,
        ?string $reason,
        ?float $distance,
        float $threshold,
        int $templateCount,
        string $modelVersion,
    ): FacialVerificationResult {
        return new FacialVerificationResult($matched, $reason, $distance, $threshold, $templateCount, $modelVersion);
    }
}
