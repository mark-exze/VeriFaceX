<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Biometrics\VerifyFaceRequest;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\Biometrics\FacialVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FacialVerificationController extends Controller
{
    public function index(Request $request): View
    {
        $offerings = CourseOffering::query()
            ->when(! $request->user()->isAdministrator(), fn ($owned) => $owned->where('instructor_id', $request->user()->user_id))
            ->where('status', 'active')
            ->with([
                'course',
                'section',
                'enrollments' => fn ($query) => $query
                    ->where('status', 'active')
                    ->whereHas('student', fn ($student) => $student
                        ->where('status', 'Active')
                        ->whereHas('role', fn ($role) => $role->where('role_name', 'Student')))
                    ->with('student'),
            ])
            ->orderBy('offering_id')
            ->get();

        return view('instructor.facial-verification', [
            'offerings' => $offerings,
            'offeringOptions' => $offerings->map(fn (CourseOffering $offering): array => [
                'id' => $offering->offering_id,
                'label' => $offering->course->course_code.' — '.($offering->section?->section_name ?? 'No section'),
                'students' => $offering->enrollments->map(fn (Enrollment $enrollment): array => [
                    'id' => $enrollment->student->user_id,
                    'university_id' => $enrollment->student->university_id,
                    'name' => $enrollment->student->full_name,
                ])->values(),
            ])->values(),
            'modelPath' => config('biometrics.model_path'),
            'modelVersion' => config('biometrics.phase_2a_model_version'),
        ]);
    }

    public function verify(
        VerifyFaceRequest $request,
        User $student,
        FacialVerificationService $service,
    ): JsonResponse {
        $offering = CourseOffering::query()
            ->whereKey($request->integer('course_offering_id'))
            ->when(! $request->user()->isAdministrator(), fn ($owned) => $owned->where('instructor_id', $request->user()->user_id))
            ->where('status', 'active')
            ->firstOrFail();

        $activelyEnrolled = Enrollment::query()
            ->where('offering_id', $offering->offering_id)
            ->where('student_id', $student->user_id)
            ->where('status', 'active')
            ->exists();

        abort_unless($activelyEnrolled, 403, 'The selected Student is not actively enrolled in this offering.');

        $result = $service->verify($student, $request->validated('descriptor'));

        return response()->json([
            'success' => true,
            'matched' => $result->matched,
            'reason' => $result->reason,
            'student' => [
                'user_id' => $student->user_id,
                'university_id' => $student->university_id,
                'name' => $student->full_name,
            ],
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
