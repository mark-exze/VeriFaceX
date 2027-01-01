<?php

namespace App\Rules;

use App\Services\Students\StudentDataSanitizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniversityId implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail(config('identity.university_id.message'));

            return;
        }

        if (! StudentDataSanitizer::isValidUniversityId($value)) {
            $fail(config('identity.university_id.message'));
        }
    }
}
