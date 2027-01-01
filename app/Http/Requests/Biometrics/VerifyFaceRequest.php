<?php

namespace App\Http\Requests\Biometrics;

use App\Services\Biometrics\FaceDescriptorValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class VerifyFaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Instructor role middleware plus controller domain checks form the authorization boundary.
        return true;
    }

    public function rules(): array
    {
        $dimensions = (int) config('biometrics.descriptor_dimensions');

        return [
            'course_offering_id' => ['required', 'integer', 'exists:course_offerings,offering_id'],
            'descriptor' => ['required', 'array', "size:{$dimensions}"],
            'result' => ['prohibited'],
            'confidence' => ['prohibited'],
            'matched' => ['prohibited'],
            'threshold' => ['prohibited'],
            'user_id' => ['prohibited'],
            'student_id' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! FaceDescriptorValidator::isValid($this->input('descriptor'))) {
                $validator->errors()->add('descriptor', 'The descriptor must contain exactly 128 finite numeric values.');
            }
        });
    }
}
