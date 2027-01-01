<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Occupancy\StoreEntryEvidenceRequest;
use App\Services\Occupancy\EntryEvidenceService;
use Illuminate\Http\JsonResponse;

class EntryEvidenceController extends Controller
{
    public function store(StoreEntryEvidenceRequest $request, EntryEvidenceService $service): JsonResponse
    {
        $evidence = $service->record($request->user(), $request->validated());

        return response()->json([
            'entry_evidence_id' => $evidence->entry_evidence_id,
            'status' => $evidence->status,
            'expected_user_id' => $evidence->expected_user_id,
            'recognized_user_id' => $evidence->recognized_user_id,
        ]);
    }
}
