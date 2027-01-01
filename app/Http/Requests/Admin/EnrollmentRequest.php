<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class EnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['offering_id' => ['required', 'exists:course_offerings,offering_id'], 'student_id' => ['required', 'exists:users,user_id']];
    }
}
