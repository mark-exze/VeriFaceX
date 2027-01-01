<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafeText implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail($this->message());

            return;
        }

        if (preg_match('/\p{C}/u', $value) === 1) {
            $fail($this->message());

            return;
        }

        if (str_contains($value, '<') || str_contains($value, '>')) {
            $fail($this->message());
        }
    }

    private function message(): string
    {
        return 'The :attribute may only contain plain text, without markup or control characters.';
    }
}
