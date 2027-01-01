<?php

namespace App\Http\Requests\Occupancy;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEntryEvidenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, ['Instructor', 'Administrator'], true);
    }

    public function rules(): array
    {
        return [
            'occupancy_log_id' => ['required', 'integer', 'exists:occupancy_logs,id'],
            'capture_status' => ['required', Rule::in(['captured', 'body_only', 'no_face', 'ambiguous', 'model_unavailable', 'capture_failed'])],
            'descriptor' => ['required_if:capture_status,captured', 'nullable', 'array', 'size:128'],
            'descriptor.*' => ['numeric', 'between:-2,2'],
            'snapshot' => ['required_if:capture_status,captured,body_only,ambiguous', 'nullable', 'string', 'max:3000000'],
            'face_count' => ['required', 'integer', 'between:0,20'],
        ];
    }
}
