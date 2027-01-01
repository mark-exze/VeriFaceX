<?php

namespace App\Providers;

use App\Http\Middleware\AuditUserAction;
use App\Mail\Transport\GmailApiTransport;
use App\Mail\Transport\ResendHttpsTransport;
use App\Services\Security\RecordArchiveService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Mail::extend('gmail_api', fn () => new GmailApiTransport);
        Mail::extend('resend_https', fn () => new ResendHttpsTransport);

        Event::listen('eloquent.saving: *', function (string $event, array $models): void {
            RecordArchiveService::guardModelWrite($models[0]);
        });
        foreach (['created', 'updated', 'deleted'] as $operation) {
            Event::listen('eloquent.'.$operation.': *', [AuditUserAction::class, 'captureModel']);
        }

        Paginator::defaultView('pagination.default');
        Paginator::defaultSimpleView('pagination.simple');

        if ($this->app->environment('production')) {
            URL::forceRootUrl(config('app.url'));
            URL::forceScheme('https');
        }
    }
}
