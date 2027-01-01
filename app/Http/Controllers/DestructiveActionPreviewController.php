<?php

namespace App\Http\Controllers;

use App\Services\Security\DestructiveActionGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class DestructiveActionPreviewController extends Controller
{
    public function __invoke(Request $request, DestructiveActionGuard $guard): JsonResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2048'],
            'method' => ['required', 'in:POST,PUT,PATCH,DELETE'],
            'data' => ['present', 'array:student_ids,instructor_ids,status,remove_ids,offering_id,record_ids'],
        ]);
        // Match a local route only. Never dispatch a client-provided URL.
        $path = parse_url($data['url'], PHP_URL_PATH);
        abort_unless(is_string($path) && str_starts_with($path, '/') && ! str_starts_with($path, '//'), 422);
        $probe = Request::create($path, $data['method'], $data['data']);
        $route = Route::getRoutes()->match($probe);
        $probe->setRouteResolver(fn () => $route);
        $probe->setUserResolver(fn () => $request->user());
        $plan = DB::transaction(fn () => $guard->describe($probe));
        if ($plan === null) {
            return response()->json(['required' => false]);
        }
        $token = $guard->token($plan, $request->user());
        unset($plan['digest']);

        return response()->json(['required' => true, 'plan' => $plan, 'token' => $token])->header('Cache-Control', 'no-store');
    }
}
