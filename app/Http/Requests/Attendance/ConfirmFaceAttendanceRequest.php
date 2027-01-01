<?php

namespace App\Http\Requests\Attendance;

use App\Services\Biometrics\FaceDescriptorValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ConfirmFaceAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'pending_token' => ['required', 'string', 'max:128'],
            'descriptor' => ['required_without:descriptors', 'array', 'size:128'],
            'descriptors' => ['required_without:descriptor', 'array', 'min:1', 'max:5'],
            'descriptors.*' => ['array', 'size:128'],
            'face_snapshots' => ['nullable', 'array', 'max:5'],
            'face_snapshots.*' => ['nullable', 'string', 'max:2800000', 'regex:/^data:image\/jpeg;base64,/'],
            'liveness' => ['nullable', 'array:model,scores'],
            'liveness.model' => ['required_with:liveness', 'in:anti-spoof-mn3-v1'],
            'liveness.scores' => ['required_with:liveness', 'array', 'min:1', 'max:5'],
            'liveness.scores.*' => ['numeric', 'between:0,1'],
            'user_id' => ['prohibited'],
            'student_id' => ['prohibited'],
            'session_id' => ['prohibited'],
            'device_id' => ['prohibited'],
            'result' => ['prohibited'],
            'matched' => ['prohibited'],
            'confidence' => ['prohibited'],
            'threshold' => ['prohibited'],
            'mask_detected' => ['prohibited'],
            'hat_detected' => ['prohibited'],
            'obstructed' => ['prohibited'],
            'quality_passed' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $descriptors = $this->filled('descriptors')
                ? $this->input('descriptors', [])
                : [$this->input('descriptor')];

            if (! is_array($descriptors) || collect($descriptors)->contains(
                fn ($descriptor): bool => ! FaceDescriptorValidator::isValid($descriptor)
            )) {
                $validator->errors()->add('descriptor', 'The descriptor must contain exactly 128 finite numeric values.');
            }

            $snapshots = $this->input('face_snapshots', []);
            if (is_array($snapshots) && $snapshots !== [] && count($snapshots) !== count($descriptors)) {
                $validator->errors()->add('face_snapshots', 'Face snapshots must correspond to the submitted face descriptors.');
            }
        });
    }
}
