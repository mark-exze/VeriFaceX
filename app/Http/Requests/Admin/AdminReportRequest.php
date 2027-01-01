<?php

namespace App\Http\Requests\Admin;

use App\Enums\AttendanceMethod;
use App\Services\Reporting\SystemAuditTrailService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The Administrator route group is the authorization boundary.
        return true;
    }

    public function rules(): array
    {
        return [
            'report' => ['nullable', Rule::in(['attendance', 'sessions', 'audit'])],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'course_id' => ['nullable', 'integer', Rule::exists('courses', 'course_id')],
            'offering_id' => ['nullable', 'integer', Rule::exists('course_offerings', 'offering_id')],
            'instructor_id' => ['nullable', 'integer', Rule::exists('users', 'user_id')],
            'student_id' => ['nullable', 'integer', Rule::exists('users', 'user_id')],
            'attendance_status' => ['nullable', 'string', Rule::exists('attendance_statuses', 'status_name')],
            'attendance_method' => ['nullable', Rule::enum(AttendanceMethod::class)],
            'session_status' => ['nullable', Rule::in(['scheduled', 'open', 'closed', 'cancelled'])],
            'audit_category' => ['nullable', Rule::in(array_keys(SystemAuditTrailService::CATEGORIES))],
            'audit_user_id' => ['nullable', 'integer', Rule::exists('users', 'user_id')],
            'audit_action' => ['nullable', 'string', 'max:100'],
            'audit_search' => ['nullable', 'string', 'max:100'],
        ];
    }
}
