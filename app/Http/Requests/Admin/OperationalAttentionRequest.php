<?php

namespace App\Http\Requests\Admin;

use App\Services\Occupancy\OperationalAttentionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OperationalAttentionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Administrator authorization is enforced by the route group.
    }

    public function rules(): array
    {
        return [
            'attention_status' => ['nullable', Rule::in(OperationalAttentionService::STATUSES)],
            'session_status' => ['nullable', Rule::in(['scheduled', 'open', 'closed', 'cancelled'])],
            'course_id' => ['nullable', 'integer', 'exists:courses,course_id'],
            'instructor_id' => ['nullable', 'integer', 'exists:users,user_id'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,room_id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ];
    }
}
