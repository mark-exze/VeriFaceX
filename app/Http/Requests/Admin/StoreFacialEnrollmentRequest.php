<?php

namespace App\Http\Requests\Admin;

use App\Services\Biometrics\FaceDescriptorValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreFacialEnrollmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The Administrator route group is the authorization boundary.
        return true;
    }

    public function rules(): array
    {
        $templateCount = (int) config('biometrics.enrollment_template_count');
        $dimensions = (int) config('biometrics.descriptor_dimensions');

        return [
            'model_version' => ['required', 'string', Rule::in([config('biometrics.phase_2a_model_version')])],
            'descriptors' => ['required', 'array', "size:{$templateCount}"],
            'descriptors.*' => ['required', 'array', "size:{$dimensions}"],
            'reference_image' => ['required', 'string', 'max:1500000'],
            'biometric_sync_consent' => $this->routeIs('student.face-enrollment.store') && config('deployment.mode') === 'cloud'
                ? ['required', 'accepted']
                : ['sometimes', 'accepted'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach ($this->input('descriptors', []) as $sampleIndex => $descriptor) {
                if (! is_array($descriptor)) {
                    continue;
                }

                if (! FaceDescriptorValidator::isValid($descriptor)) {
                    $validator->errors()->add(
                        "descriptors.{$sampleIndex}",
                        'Every descriptor must contain exactly 128 finite numeric values.'
                    );
                }
            }
        });
    }
}
