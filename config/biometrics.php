<?php

return [
    'phone_enrollment' => env('PHONE_FACE_ENROLLMENT_ENABLED', false),
    'phase_2a_model_version' => 'vladmandic-face-api-1.7.15-face-recognition-v1',
    'descriptor_dimensions' => 128,
    'enrollment_template_count' => 1,
    'model_path' => '/models/face-api',

    // Conservative threshold to prevent one enrolled Student being accepted as another.
    'verification_threshold' => 0.48,
    // Open-set identification must be stricter than barcode-bound verification.
    'identification_threshold' => 0.45,
    'identification_margin' => 0.08,
    'pending_verification_ttl_seconds' => 90,
    'attendance_liveness_enabled' => env('ATTENDANCE_LIVENESS_ENABLED', true),
];
