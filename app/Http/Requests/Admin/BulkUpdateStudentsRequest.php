<?php

namespace App\Http\Requests\Admin;

use App\Services\Students\StudentDataSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkUpdateStudentsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(StudentDataSanitizer::sanitize($this->only(['program', 'section'])));
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['integer', 'distinct', Rule::exists('users', 'user_id')],
            'program' => ['required', Rule::in(['BSIT'])],
            'year_level' => ['required', 'integer', 'between:1,5'],
            'section' => ['required', Rule::in(range('A', 'E'))],
        ];
    }

    public function messages(): array
    {
        return [
            'student_ids.required' => 'Select at least one student to update.',
            'student_ids.min' => 'Select at least one student to update.',
        ];
    }
}
