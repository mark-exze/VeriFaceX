<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ScheduleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['schedule_type' => $this->input('schedule_type', 'Lecture')]);
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'offering_id' => ['required', 'exists:course_offerings,offering_id'],
            'room_id' => ['required', 'exists:rooms,room_id'],
            'day_of_week' => ['required', Rule::in(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'])],
            'schedule_type' => ['required', Rule::in(['Lecture', 'Laboratory'])],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
        ];
    }
}
