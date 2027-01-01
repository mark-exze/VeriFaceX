<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && strcasecmp((string) $user->status, 'Active') !== 0) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'This account is inactive.'], 401);
            }

            return redirect()->route('login')->with('error', 'Your account is inactive. Please contact the Administrator.');
        }

        if ($user?->isAdministrator() && config('session.driver') === 'database') {
            $active = DB::connection(config('session.connection'))
                ->table(config('session.table'))
                ->where('id', $request->session()->getId())
                ->where('user_id', $user->getKey())
                ->where('last_activity', '>', now()->subSeconds(min(config('session.administrator_heartbeat_timeout'), config('session.lifetime') * 60))->timestamp)
                ->exists();

            if (! $active) {
                Auth::logoutCurrentDevice();
                $request->session()->invalidate();

                return $request->expectsJson()
                    ? response()->json(['message' => 'Your administrator session expired.'], 401)
                    : redirect()->route('login')->with('error', 'Your administrator session expired. Please sign in again.');
            }
        }

        return $next($request);
    }
}
