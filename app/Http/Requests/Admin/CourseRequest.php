<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'course_code' => ['required', 'string', 'max:50', Rule::unique('courses', 'course_code')->ignore($this->route('id'), 'course_id')],
            'course_title' => ['required', 'string', 'max:255'],
            'units' => ['required', 'integer', 'between:1,30'],
            'lecture_hours' => ['required', 'integer', 'between:0,30'],
            'laboratory_hours' => ['required', 'integer', 'between:0,30'],
            'year_level' => ['required', 'integer', 'between:1,4'],
            'term' => ['required', Rule::in(['First Semester', 'Second Semester', 'Summer'])],
        ];
    }
}
