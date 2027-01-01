<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FaceReenrollmentRequest;
use App\Services\Biometrics\FacialEnrollmentService;
use App\Services\Hybrid\BiometricExchange;
use App\Support\PageSize;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class FaceReenrollmentRequestController extends Controller
{
    public function index(FacialEnrollmentService $service): View
    {
        if (config('deployment.mode') === 'cloud' && ! BiometricExchange::phoneEnabled()) {
            return view('shared.lab-enrollment-notice');
        }

        $requests = FaceReenrollmentRequest::with(['student.academicSection', 'student.embeddings', 'reviewer'])->latest('requested_at')->paginate(PageSize::resolve(20));
        $comparisons = $requests->getCollection()->mapWithKeys(function ($request) use ($service) {
            $comparison = $service->replacementComparison($request);

            return [$request->request_id => $comparison === null ? null : ['matched' => $comparison['matched']]];
        });

        return view('admin.face-reenrollment-requests', compact('requests', 'comparisons'));
    }

    public function approve(Request $request, FaceReenrollmentRequest $reenrollmentRequest, FacialEnrollmentService $service): RedirectResponse
    {
        $service->approveReplacement($request->user(), $reenrollmentRequest);

        return back()->with('success', 'Face re-enrollment approved and active templates replaced.');
    }

    public function referenceImage(FaceReenrollmentRequest $reenrollmentRequest, FacialEnrollmentService $service): Response
    {
        abort_if(config('deployment.mode') === 'cloud' && ! BiometricExchange::phoneEnabled(), 404);
        abort_unless($reenrollmentRequest->status === 'pending' && is_string($reenrollmentRequest->encrypted_reference_image), 404);
        [$bytes, $extension] = $service->decodeReferenceImage($reenrollmentRequest->encrypted_reference_image);

        return response($bytes, 200, [
            'Content-Type' => match ($extension) {
                'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'
            },
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function reject(Request $request, FaceReenrollmentRequest $reenrollmentRequest, FacialEnrollmentService $service): RedirectResponse
    {
        $service->rejectReplacement($request->user(), $reenrollmentRequest);

        return back()->with('success', 'Face re-enrollment request rejected. Existing templates remain active.');
    }
}
