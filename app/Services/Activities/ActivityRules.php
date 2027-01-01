<?php

namespace App\Services\Activities;

use App\Models\User;
use Illuminate\Validation\ValidationException;

class ActivityRules
{
    public const NAMES = [1 => 'Enumeration', 2 => 'Puzzle', 3 => 'Shuffle'];

    public static function normalize(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\p{L}\p{N}\s]/u', ' ', mb_strtolower($value))));
    }

    public function validate(array $content): array
    {
        if (count($content) !== 3) {
            throw ValidationException::withMessages(['content' => 'Configure exactly three stages.']);
        }
        $result = [];
        foreach ([1, 2, 3] as $number) {
            $stage = $content[$number - 1] ?? [];
            $data = validator($stage, ['student_id' => 'required|integer', 'approved' => 'accepted', 'variants' => 'nullable|array|max:10', 'variants.*' => 'string|max:200', 'instructions' => 'required|string|max:2000', 'questions' => 'required|array|list|min:1|max:30', 'questions.*.prompt' => 'required|string|max:2000', 'questions.*.pattern' => ($number === 2 ? 'required' : 'nullable').'|string|max:200', 'questions.*.answers' => 'required|array|list|min:1|max:15', 'questions.*.answers.*' => 'required|array|min:1|max:10', 'questions.*.answers.*.*' => 'required|string|max:200', 'questions.*.ordered' => 'nullable|boolean'])->validate();
            $student = User::whereKey($data['student_id'])->where('status', 'Active')->whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->first();
            if (! $student) {
                throw ValidationException::withMessages(['content' => 'Select an active student and explicitly approve that identity for every stage.']);
            }
            $names = array_values(array_unique(array_map(self::normalize(...), [$student->full_name, ...($data['variants'] ?? [])])));
            $questions = [];
            foreach ($data['questions'] as $q) {
                $answers = array_map(fn ($variants) => array_values(array_unique(array_map(self::normalize(...), $variants))), $q['answers']);
                if (collect($answers)->flatten()->contains('') || ($number !== 1 && count($answers) !== 1)) {
                    throw ValidationException::withMessages(['content' => 'Use nonempty accepted answers; Puzzle and Shuffle each have one answer group.']);
                }
                if ($number === 2 && in_array(self::normalize($q['pattern']), $answers[0], true)) {
                    throw ValidationException::withMessages(['content' => 'Puzzle patterns must hide part of the answer.']);
                }
                if ($number === 3) {
                    $letters = preg_replace('/\s+/u', '', $answers[0][0]);
                    if (mb_strlen($letters) < 2 || count(array_unique(preg_split('//u', $letters, -1, PREG_SPLIT_NO_EMPTY))) < 2) {
                        throw ValidationException::withMessages(['content' => 'Shuffle answers need at least two different characters.']);
                    }
                }
                if ($number === 3) {
                    $this->scramble($answers[0][0], $answers[0]);
                }
                $questions[] = ['prompt' => $q['prompt'], 'pattern' => $q['pattern'] ?? '', 'answers' => $answers, 'ordered' => (bool) ($q['ordered'] ?? false)];
            }
            $result[] = ['student_id' => $student->user_id, 'university_id' => $student->university_id, 'names' => $names, 'variants' => $data['variants'] ?? [], 'approved' => true, 'instructions' => $data['instructions'], 'questions' => $questions];
        }

        return $result;
    }

    public function grade(array $questions, array $answers, int $number): int
    {
        $score = 0;
        foreach ($questions as $i => $q) {
            $given = array_map(self::normalize(...), $answers[$i] ?? []);
            $keys = $q['answers'];
            if (count($given) !== count($keys) || count(array_unique($given)) !== count($given) || in_array('', $given, true)) {
                continue;
            }
            if ($number !== 1 || $q['ordered']) {
                $correct = true;
                foreach ($keys as $j => $variants) {
                    if (! in_array($given[$j], $variants, true)) {
                        $correct = false;
                    }
                }
            } else {
                $correct = $this->match($given, $keys);
            }
            if ($correct) {
                $score += 2;
            }
        }

        return $score;
    }

    private function match(array $given, array $keys): bool
    {
        $assigned = [];
        $visit = function (int $answer, array &$seen) use (&$visit, &$assigned, $given, $keys): bool {
            foreach ($keys as $item => $variants) {
                if (isset($seen[$item]) || ! in_array($given[$answer], $variants, true)) {
                    continue;
                }$seen[$item] = true;
                if (! isset($assigned[$item]) || $visit($assigned[$item], $seen)) {
                    $assigned[$item] = $answer;

                    return true;
                }
            }

            return false;
        };
        foreach (array_keys($given) as $i) {
            $seen = [];
            if (! $visit($i, $seen)) {
                return false;
            }
        }

        return true;
    }

    public function scramble(string $answer, array $accepted = []): string
    {
        $accepted = array_unique([$answer, ...$accepted]);
        $letters = preg_split('//u', preg_replace('/\s+/u', '', $answer), -1, PREG_SPLIT_NO_EMPTY);
        $candidate = '';
        // Shuffle Unicode characters, then use a rotation as deterministic fallback.
        for ($i = 0; $i < 8; $i++) {
            shuffle($letters);
            $candidate = implode('', $letters);
            if (! in_array(self::normalize($candidate), $accepted, true)) {
                return $candidate;
            }
        }
        $original = preg_split('//u', preg_replace('/\s+/u', '', $answer), -1, PREG_SPLIT_NO_EMPTY);
        for ($i = 1; $i < count($original); $i++) {
            $candidate = implode('', [...array_slice($original, $i), ...array_slice($original, 0, $i)]);
            if (! in_array(self::normalize($candidate), $accepted, true)) {
                return $candidate;
            }
        }

        throw ValidationException::withMessages(['content' => 'Shuffle variants cover every available scramble. Use a longer term or fewer equivalent variants.']);
    }
}
