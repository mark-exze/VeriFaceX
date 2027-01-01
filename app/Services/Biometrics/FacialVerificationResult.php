<?php

namespace App\Services\Biometrics;

final readonly class FacialVerificationResult
{
    public function __construct(
        public bool $matched,
        public ?string $reason,
        public ?float $bestDistance,
        public float $threshold,
        public int $templateCount,
        public string $modelVersion,
        public ?int $candidateIndex = null,
    ) {}

    /** @return array{matched: bool, reason: string|null, best_distance: float|null, threshold: float, template_count: int, model_version: string} */
    public function toArray(): array
    {
        return [
            'matched' => $this->matched,
            'reason' => $this->reason,
            'best_distance' => $this->bestDistance,
            'threshold' => $this->threshold,
            'template_count' => $this->templateCount,
            'model_version' => $this->modelVersion,
            'candidate_index' => $this->candidateIndex,
        ];
    }
}
