<?php

namespace App\Http\Requests\Admin;

use App\Enums\CourseOfferingStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CourseOfferingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'course_id' => ['required', Rule::exists('courses', 'course_id')->where('status', 'Active')],
            'instructor_id' => ['required', 'exists:users,user_id'],
            'section_id' => ['nullable', 'exists:academic_sections,section_id'],
            'semester' => ['required', 'string', 'max:50'],
            'academic_year' => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'status' => ['required', Rule::enum(CourseOfferingStatus::class)],
        ];
    }
}
