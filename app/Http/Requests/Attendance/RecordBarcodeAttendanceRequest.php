<?php

namespace App\Http\Requests\Attendance;

use Illuminate\Foundation\Http\FormRequest;

class RecordBarcodeAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'session_id' => ['nullable', 'required_without_all:device_id,room_id', 'integer', 'exists:attendance_sessions,session_id'],
            'barcode' => ['required', 'string', 'max:512'],
            'device_id' => ['nullable', 'required_without_all:session_id,room_id', 'integer', 'exists:devices,device_id'],
            'room_id' => ['nullable', 'required_without_all:session_id,device_id', 'integer', 'exists:rooms,room_id'],
            'user_id' => ['prohibited'],
            'student_id' => ['prohibited'],
        ];
    }
}
