<?php

namespace App\Rules;

use App\Services\Students\EmailDomainValidator;
use App\Services\Students\StudentDataSanitizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class InstitutionalEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! StudentDataSanitizer::isValidEmail($value)) {
            $fail('Enter a valid email address, such as juan.delacruz@gmail.com.');

            return;
        }

        $domain = mb_substr(strrchr($value, '@') ?: '', 1, null, 'UTF-8');

        if (! app(EmailDomainValidator::class)->accepts($domain)) {
            $fail(config('identity.email_domain_message'));
        }
    }
}
