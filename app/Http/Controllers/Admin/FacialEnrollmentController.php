<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreFacialEnrollmentRequest;
use App\Models\AcademicSection;
use App\Models\User;
use App\Services\Biometrics\FacialEnrollmentService;
use App\Services\Security\RecordArchiveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FacialEnrollmentController extends Controller
{
    public function index(Request $request): View
    {
        if (config('deployment.mode') === 'cloud' && ! config('deployment.browser_monitoring')) {
            return view('shared.lab-enrollment-notice');
        }

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'program' => ['nullable', 'string', 'max:100'],
            'year_level' => ['nullable', 'integer', 'between:1,10'],
            'section_id' => ['nullable', 'integer', 'exists:academic_sections,section_id'],
            'enrollment' => ['nullable', Rule::in(['enrolled', 'not_enrolled'])],

        ]);
        $search = trim($filters['search'] ?? '');
        $students = RecordArchiveService::exclude(User::query(), 'users', 'user_id')
            ->where('status', 'Active')
            ->whereHas('role', fn ($role) => $role->where('role_name', 'Student'))
            ->with('academicSection')
            ->withCount('embeddings')
            ->withExists('faceImages')
            ->when(filled($filters['program'] ?? null), fn ($query) => $query->whereHas('academicSection', fn ($section) => $section->where('program', $filters['program'])))
            ->when(filled($filters['year_level'] ?? null), fn ($query) => $query->whereHas('academicSection', fn ($section) => $section->where('year_level', $filters['year_level'])))
            ->when(filled($filters['section_id'] ?? null), fn ($query) => $query->where('academic_section_id', $filters['section_id']))
            ->when(($filters['enrollment'] ?? null) === 'enrolled', fn ($query) => $query->whereHas('embeddings'))
            ->when(($filters['enrollment'] ?? null) === 'not_enrolled', fn ($query) => $query->whereDoesntHave('embeddings'))
            ->when($search !== '', fn ($query) => $query->where(function ($students) use ($search): void {
                $students->where('university_id', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%");
            }))
            ->orderBy('last_name')
            ->orderBy('first_name')->orderBy('user_id')
            ->paginate(\App\Support\PageSize::resolve(15))
            ->withQueryString();

        return view('admin.face-enrollment', [
            'students' => $students,
            'modelVersion' => config('biometrics.phase_2a_model_version'),
            'modelPath' => config('biometrics.model_path'),
            'sections' => AcademicSection::orderBy('program')->orderBy('year_level')->orderBy('section')->get(),
        ]);
    }

    public function store(
        StoreFacialEnrollmentRequest $request,
        User $student,
        FacialEnrollmentService $service,
    ): JsonResponse {
        $result = $service->replaceTemplates(
            $request->user(),
            $student,
            $request->validated('descriptors'),
            $request->validated('reference_image'),
        );

        return response()->json($result);
    }
}
