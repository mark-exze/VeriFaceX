<?php

namespace App\Http\Requests\Student;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AttendanceHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The Student route group is the authorization boundary.
        return true;
    }

    public function rules(): array
    {
        return [
            'offering_id' => ['nullable', 'integer', Rule::exists('course_offerings', 'offering_id')],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'status' => ['nullable', 'string', Rule::exists('attendance_statuses', 'status_name')],
            'activity' => ['nullable', 'string', Rule::in(['barcode', 'face', 'entry', 'exit', 'attendance', 'verification'])],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }
}
