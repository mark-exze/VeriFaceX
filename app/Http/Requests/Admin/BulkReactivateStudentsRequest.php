<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkReactivateStudentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'distinct', Rule::exists('users', 'user_id')],
        ];
    }

    public function messages(): array
    {
        return [
            'student_ids.required' => 'Select at least one inactive student to reactivate.',
            'student_ids.min' => 'Select at least one inactive student to reactivate.',
        ];
    }
}
