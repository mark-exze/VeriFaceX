<?php

namespace App\Services\Attendance;

final class AttendanceLiveness
{
    public const MODEL = 'anti-spoof-mn3-v1';

    public static function accepts(?array $challenge, array $evidence, int $candidateCount): bool
    {
        if ($challenge !== [self::MODEL] || ($evidence['model'] ?? null) !== self::MODEL) {
            return false;
        }
        $scores = $evidence['scores'] ?? null;
        if (! is_array($scores) || ! array_is_list($scores) || count($scores) !== $candidateCount || $candidateCount < 1 || $candidateCount > 5) {
            return false;
        }
        foreach ($scores as $score) {
            if (! is_numeric($score) || ! is_finite((float) $score) || $score < 0.90 || $score > 1) {
                return false;
            }
        }

        return true;
    }
}
