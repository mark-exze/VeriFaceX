<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFacialEnrollmentRequest;
use App\Models\User;
use App\Services\Biometrics\FacialEnrollmentService;
use App\Services\Hybrid\BiometricExchange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class FaceEnrollmentController extends Controller
{
    public function show(Request $request): View
    {
        if (config('deployment.mode') === 'cloud' && ! BiometricExchange::phoneEnabled()) {
            return view('shared.lab-enrollment-notice');
        }

        $student = $request->user()->loadCount('embeddings')->load('faceReenrollmentRequest');

        return view('student.face-enrollment', [
            'student' => $student,
            'modelVersion' => config('biometrics.phase_2a_model_version'),
            'modelPath' => config('biometrics.model_path'),
        ]);
    }

    public function store(StoreFacialEnrollmentRequest $request, FacialEnrollmentService $service): JsonResponse
    {
        return DB::transaction(function () use ($request, $service): JsonResponse {
            $student = User::whereKey($request->user()->getKey())->lockForUpdate()->firstOrFail();
            if (config('deployment.mode') === 'cloud') {
                abort_unless(app(BiometricExchange::class)->eligible($student), 403, 'Complete biometric consent before enrollment.');
            }

            if ($student->embeddings()->exists()) {
                return response()->json($service->requestReplacement(
                    $student,
                    $request->validated('descriptors'),
                    $request->validated('reference_image'),
                ));
            }

            return response()->json($service->replaceTemplates(
                $student,
                $student,
                $request->validated('descriptors'),
                $request->validated('reference_image'),
            ));
        });
    }
}
