<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SecurePassword implements ValidationRule
{
    public const COMMON_PASSWORDS = ['password', 'password123', 'admin123', 'student123', 'welcome123', 'qwerty123', 'letmein123'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $password = (string) $value;

        if (strlen($password) < 8) {
            $fail('The :attribute must be at least 8 characters.');
        }
        if (! preg_match('/[A-Z]/', $password)) {
            $fail('The :attribute must contain at least one uppercase letter.');
        }
        if (! preg_match('/[0-9]/', $password)) {
            $fail('The :attribute must contain at least one number.');
        }
        if (! preg_match('/[^A-Za-z0-9]/', $password)) {
            $fail('The :attribute must contain at least one symbol.');
        }

        $normalized = strtolower(preg_replace('/[^a-z0-9]/i', '', $password));
        if (in_array($normalized, self::COMMON_PASSWORDS, true)) {
            $fail('The :attribute is too common. Choose a less predictable password.');
        }
    }
}
