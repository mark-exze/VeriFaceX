<?php

namespace App\Http\Requests\Instructor;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAttendanceSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'course_offering_id' => ['required', 'exists:course_offerings,offering_id'],
            'schedule_id' => ['nullable', 'exists:schedules,schedule_id'],
            'room_id' => ['required', 'exists:rooms,room_id'],
            'session_date' => ['required', 'date'],
            'opens_at' => ['required', 'date'],
            'status' => ['required', Rule::in(['scheduled', 'open'])],
        ];
    }
}
