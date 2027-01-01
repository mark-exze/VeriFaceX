<?php

namespace App\Http\Requests\Biometrics;

use App\Services\Biometrics\FaceDescriptorValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class IdentifyFacesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $dimensions = (int) config('biometrics.descriptor_dimensions');

        return [
            'faces' => ['required', 'array', 'min:1', 'max:5'],
            'faces.*' => ['required', 'array:face_index,descriptor'],
            'faces.*.face_index' => ['required', 'integer', 'min:0', 'max:4', 'distinct'],
            'faces.*.descriptor' => ['required', 'array', "size:{$dimensions}"],
            'user_id' => ['prohibited'],
            'student_id' => ['prohibited'],
            'matched' => ['prohibited'],
            'first_name' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach ($this->input('faces', []) as $index => $face) {
                if (! FaceDescriptorValidator::isValid($face['descriptor'] ?? null)) {
                    $validator->errors()->add("faces.{$index}.descriptor", 'Each descriptor must contain exactly 128 finite numeric values.');
                }
            }
        });
    }
}
