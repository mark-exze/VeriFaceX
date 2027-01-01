<?php

namespace App\Http\Middleware;

use App\Models\SystemLog;
use App\Models\User;
use App\Services\Security\DestructiveActionGuard;
use App\Services\Security\RecordArchiveService;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class GuardDestructiveActions
{
    public function handle(Request $request, Closure $next): Response
    {
        RecordArchiveService::validateReferences($request);
        $guard = app(DestructiveActionGuard::class);
        if ($request->isMethodSafe() || ! $guard->supports($request)) {
            return $next($request);
        }
        // Persist attempts outside the mutation transaction, including with database cache.
        $initial = DB::transaction(fn () => $guard->describe($request));
        if ($initial && $initial['password_required']) {
            $key = 'destructive-password:'.$request->user()->getKey();
            abort_if(RateLimiter::tooManyAttempts($key, 5), 429, 'Too many password attempts. Try again in one minute.');
            RateLimiter::hit($key, 60);
        }

        return DB::transaction(function () use ($request, $next, $guard) {
            $plan = $guard->describe($request);
            if ($plan === null) {
                if ($request->filled('deletion_token')) {
                    throw ValidationException::withMessages(['deletion_token' => 'This action has changed. Refresh and review a new confirmation.']);
                }

                return $next($request);
            }
            $guard->verifyToken($request, $plan);
            if ($plan['password_required']) {
                $password = $request->input('current_password');
                $actor = User::findOrFail($request->user()->getKey());
                if (! is_string($password) || strlen($password) > 1024 || ! Hash::check($password, $actor->password)) {
                    throw ValidationException::withMessages(['current_password' => 'Enter your current account password.']);
                }
            }
            if ($plan['confirmation_phrase'] !== null && $request->input('deletion_confirmation') !== $plan['confirmation_phrase']) {
                throw ValidationException::withMessages(['deletion_confirmation' => 'Type '.$plan['confirmation_phrase'].' to confirm this action.']);
            }
            // Credentials are consumed here and never reach controllers, audit hooks or flashed input.
            $request->request->remove('current_password');
            if ($request->isJson()) {
                $request->json()->remove('current_password');
            }
            $response = $next($request);
            $failed = $response->getStatusCode() >= 400 || ($request->hasSession()
                && array_intersect(['error', 'errors'], $request->session()->get('_flash.new', [])));
            if ($failed) {
                if ($request->expectsJson() && $response instanceof RedirectResponse) {
                    throw ValidationException::withMessages(['action' => $request->session()->get('error', 'The action could not be completed. Refresh and review the records.')]);
                }
                throw new HttpResponseException($response);
            }
            if (! $failed) {
                SystemLog::create([
                    'user_id' => $request->user()->getKey(),
                    'action' => $plan['action'],
                    'description' => json_encode([
                        'operation' => $plan['title'],
                        'entity' => $plan['entity'],
                        'ids' => $plan['ids'],
                        'affected_records' => $plan['count'],
                        'related_counts' => $plan['related'],
                        'related_effects' => $plan['related_effects'],
                    ], JSON_THROW_ON_ERROR),
                    'ip_address' => $request->ip(),
                    'timestamp' => now(),
                ]);
                $request->attributes->set('destructive_audited', true);
                if ($plan['password_required']) {
                    RateLimiter::clear('destructive-password:'.$request->user()->getKey());
                }
            }

            if ($request->expectsJson() && $response instanceof RedirectResponse) {
                return response()->json(['redirect' => $response->getTargetUrl()]);
            }

            return $response;
        });
    }
}
