<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\AuditUserAction;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureStudentPrivacyConsent;
use App\Http\Middleware\RestrictCloudCapture;
use App\Http\Middleware\RoleMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            at: env('TRUSTED_PROXIES'),
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
        );
        // Resolve trusted HTTPS proxy headers before enforcing cloud camera transport.
        $middleware->append(RestrictCloudCapture::class);
        $middleware->web(append: [
            AddSecurityHeaders::class,
            EnsureActiveAccount::class,
            EnsureStudentPrivacyConsent::class,
            AuditUserAction::class,
        ]);
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $exception): bool => $request->is('api/*') || $request->expectsJson());
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'deletion_token', 'deletion_confirmation', 'name', 'answers', 'stages']);
        $exceptions->render(function (HttpException $exception, Request $request) {
            if ($exception->getStatusCode() !== 419 || ! $request->is('logout') || ! $request->isMethod('post')) {
                return null;
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'Your session expired and you were signed out safely. Please sign in again.');
        });
    })->create();
