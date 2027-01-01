<?php

namespace App\Http\Middleware;

use App\Services\Hybrid\BiometricExchange;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictCloudCapture
{
    public function handle(Request $request, Closure $next): Response
    {
        $capture = $request->is('api/attendance/*', 'api/facial-*', 'api/occupancy/events', 'api/occupancy/entry-evidence',
            '*/facial-verification', 'admin/evidence/*')
            || (! $request->isMethod('GET') && $request->is('*/face-enrollment*', '*/face-reenrollment-requests*'));
        if (config('deployment.mode') === 'cloud' && BiometricExchange::phoneEnabled()
            && ($request->is('student/face-enrollment') || $request->is('admin/face-reenrollment-requests/*'))) {
            // Browser authentication, role, consent and CSRF middleware still apply.
            $capture = false;
        }
        if (config('deployment.mode') === 'cloud' && $capture && config('deployment.browser_monitoring')) {
            abort_unless($request->isSecure(), 403, 'Online camera operation requires HTTPS.');

            // Route authentication, role, ownership, consent, throttling and CSRF remain mandatory.
            return $next($request);
        }
        if (config('deployment.mode') === 'cloud' && $capture) {
            abort(403, 'Camera capture and biometric changes require the trusted laboratory workstation. Use cloud session management to view synchronized results.');
        }
        if (config('deployment.mode') === 'lab' && config('hybrid.enabled') && $capture) {
            // Use the socket peer, never a forwarded address supplied by a browser.
            abort_unless(in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true), 403,
                'Hybrid laboratory capture is restricted to this workstation.');
        }

        return $next($request);
    }
}
