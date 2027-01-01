<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Biometrics\IdentifyFacesRequest;
use App\Services\Biometrics\FacialVerificationService;
use Illuminate\Http\JsonResponse;

class FacialIdentificationController extends Controller
{
    public function store(IdentifyFacesRequest $request, FacialVerificationService $service): JsonResponse
    {
        return response()->json([
            'success' => true,
            'matches' => $service->identify($request->validated('faces')),
        ]);
    }
}
