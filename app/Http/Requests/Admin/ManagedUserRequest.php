<?php

namespace App\Http\Requests\Admin;

use App\Rules\InstitutionalEmail;
use App\Rules\SafeText;
use App\Rules\UniversityId;
use App\Services\Students\StudentDataSanitizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ManagedUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $fields = ['first_name', 'middle_name', 'last_name', 'email', 'program', 'section'];
        if ($this->routeIs('admin.students.*')) {
            $fields[] = 'university_id';
        }

        $normalizable = array_intersect_key($this->all(), array_flip($fields));

        $this->merge(StudentDataSanitizer::sanitize($normalizable));
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('id');
        $isStudent = $this->routeIs('admin.students.*');

        return [
            'university_id' => [
                'bail',
                'required',
                'string',
                ...($isStudent ? [new UniversityId] : ['max:255', new SafeText]),
                Rule::unique('users', 'university_id')->ignore($id, 'user_id'),
            ],
            'first_name' => ['bail', 'required', 'string', 'max:255', new SafeText],
            'last_name' => ['bail', 'required', 'string', 'max:255', new SafeText],
            'middle_name' => ['nullable', 'string', 'max:255', new SafeText],
            'email' => ['bail', 'required', 'string', 'email:filter', 'max:255', new InstitutionalEmail, Rule::unique('users', 'email')->ignore($id, 'user_id')],
            'status' => ['nullable', Rule::in(['Active', 'Inactive'])],
            'program' => [$isStudent ? ['bail', 'required', 'string', 'max:255', new SafeText] : 'prohibited', Rule::in(['BSIT'])],
            'year_level' => [$isStudent ? 'required' : 'prohibited', 'integer', 'between:1,5'],
            'section' => [$isStudent ? ['bail', 'required', 'string', 'max:2', new SafeText] : 'prohibited', Rule::in(range('A', 'E'))],
            'temporary_password' => 'prohibited',
        ];
    }
}
