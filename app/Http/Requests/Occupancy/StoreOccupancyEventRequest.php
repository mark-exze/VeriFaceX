<?php

namespace App\Http\Requests\Occupancy;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOccupancyEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'attendance_session_id' => ['nullable', 'integer', 'exists:attendance_sessions,session_id'],
            'camera_id' => ['required', 'integer', 'exists:cameras,camera_id'],
            'direction' => ['required', Rule::in(['IN', 'OUT'])],
            'instructor_id' => ['prohibited'],
            'room_id' => ['prohibited'],
            'current_occupancy' => ['prohibited'],
            'resulting_occupancy' => ['prohibited'],
            'user_id' => ['prohibited'],
            'student_id' => ['prohibited'],
            'track_id' => ['prohibited'],
            'descriptor' => ['prohibited'],
            'image' => ['prohibited'],
            'video' => ['prohibited'],
            'face_data' => ['prohibited'],
        ];
    }
}
