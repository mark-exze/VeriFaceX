<?php

namespace App\Http\Requests\Admin;

use App\Rules\SecurePassword;
use Illuminate\Foundation\Http\FormRequest;

class ResetManagedUserPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'temporary_password' => ['required', 'string', 'confirmed', new SecurePassword],
        ];
    }
}
