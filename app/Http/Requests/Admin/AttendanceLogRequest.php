<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttendanceLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Administrator authorization is enforced by the route group.
        return true;
    }

    public function rules(): array
    {
        return [
            'offering_id' => ['nullable', 'integer', Rule::exists('course_offerings', 'offering_id')],
            'student_id' => ['nullable', 'integer', Rule::exists('users', 'user_id')],
            'status' => ['nullable', 'string', Rule::exists('attendance_statuses', 'status_name')],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ];
    }
}
