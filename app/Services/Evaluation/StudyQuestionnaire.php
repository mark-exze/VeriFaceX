<?php

namespace App\Services\Evaluation;

use Illuminate\Support\Facades\Schema;

final class StudyQuestionnaire
{
    public const VERSION = 'verifacex-iso25010-2023-selected-v1';

    public const SCALE = [1 => 'Strongly disagree', 2 => 'Disagree', 3 => 'Neutral', 4 => 'Agree', 5 => 'Strongly agree'];

    public const GROUPS = [
        'functional_suitability' => ['label' => 'Functional Suitability', 'items' => [
            'fs_completeness' => ['subcharacteristic' => 'Functional completeness', 'text' => 'The functions available to my role cover the attendance tasks I need to perform.'],
            'fs_correctness' => ['subcharacteristic' => 'Functional correctness', 'text' => 'The attendance results I checked matched what actually happened during my use of VeriFaceX.'],
            'fs_appropriateness' => ['subcharacteristic' => 'Functional appropriateness', 'text' => 'VeriFaceX helps me complete my attendance tasks without unnecessary steps.'],
        ]],
        'performance_efficiency' => ['label' => 'Performance Efficiency', 'items' => [
            'pe_time' => ['subcharacteristic' => 'Time behaviour', 'text' => 'VeriFaceX responds promptly when I perform the attendance tasks available to my role.'],
            'pe_resources' => ['subcharacteristic' => 'Resource utilization', 'text' => 'While using VeriFaceX, I can continue using my usual applications without noticeable device slowdown.'],
        ]],
        'interaction_capability' => ['label' => 'Interaction Capability', 'items' => [
            'ic_learnability' => ['subcharacteristic' => 'Learnability', 'text' => 'I could learn how to complete my attendance tasks using the guidance provided.'],
            'ic_operability' => ['subcharacteristic' => 'Operability', 'text' => 'The controls and navigation make my attendance tasks easy to carry out.'],
            'ic_error_protection' => ['subcharacteristic' => 'User error protection', 'text' => 'When I make an input or capture mistake, VeriFaceX clearly explains how to correct it before continuing.'],
        ]],
        'security' => ['label' => 'Security', 'items' => [
            'se_confidentiality' => ['subcharacteristic' => 'Confidentiality', 'text' => 'The information I can view is limited to what I need for my authorized role.'],
            'se_integrity' => ['subcharacteristic' => 'Integrity', 'text' => 'VeriFaceX prevents me from changing attendance information that I am not authorized to edit.'],
            'se_authenticity' => ['subcharacteristic' => 'Authenticity', 'text' => 'VeriFaceX requires me to verify my identity before accepting an identity-dependent action.'],
            'se_accountability' => ['subcharacteristic' => 'Accountability', 'text' => 'The activity or attendance records available to me identify whose action was recorded.'],
        ]],
    ];

    public static function ready(): bool
    {
        return Schema::hasColumn('software_evaluations', 'instrument_response');
    }

    public static function items(): array
    {
        $items = [];
        foreach (self::GROUPS as $group) {
            $items += $group['items'];
        }

        return $items;
    }

    public static function scores(array $ratings): array
    {
        $scores = [];
        foreach (self::GROUPS as $key => $group) {
            $values = array_filter(array_intersect_key($ratings, $group['items']), fn ($value) => is_numeric($value) && $value >= 1 && $value <= 5);
            $scores[$key] = $values ? array_sum($values) / count($values) : null;
        }

        return $scores;
    }

    public static function overall(array $scores): ?float
    {
        $rated = array_filter($scores, fn ($score) => $score !== null);

        return $rated ? array_sum($rated) / count($rated) : null;
    }
}
