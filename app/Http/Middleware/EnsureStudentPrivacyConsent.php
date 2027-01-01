<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStudentPrivacyConsent
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->role === 'Student'
            && ! $user->privacy_consent_at
            && (bool) $request->session()->get('privacy_consent_required')
            && ! $request->routeIs('student.consent.*', 'student.dashboard', 'logout')) {
            return redirect()->route('student.consent.show');
        }

        return $next($request);
    }
}
