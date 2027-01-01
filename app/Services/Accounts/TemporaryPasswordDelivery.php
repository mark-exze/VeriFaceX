<?php

namespace App\Services\Accounts;

use App\Mail\TemporaryPasswordMail;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class TemporaryPasswordDelivery
{
    public function send(User $user, string $temporaryPassword): bool
    {
        // Never write a temporary password into log/array transports or fallbacks.
        if (! $this->isDeliveryMailer((string) config('mail.default'))) {
            return false;
        }

        try {
            Mail::to($user->email, $user->full_name)->send(new TemporaryPasswordMail(
                recipientName: $user->full_name,
                roleName: $user->role,
                universityId: $user->university_id,
                temporaryPassword: $temporaryPassword,
                loginUrl: route('login'),
            ));

            return ! in_array(config('mail.default'), ['array', 'log'], true);
        } catch (Throwable $exception) {
            // SMTP errors can contain message bodies or authentication details.
            Log::warning('Account email transport failed.', ['user_id' => $user->getKey(), 'mailer' => config('mail.default'), 'exception_type' => $exception::class]);

            return false;
        }
    }

    private function isDeliveryMailer(string $name, array $seen = []): bool
    {
        if (in_array($name, $seen, true)) {
            return false;
        }
        $mailer = config('mail.mailers.'.$name, []);
        $transport = $mailer['transport'] ?? null;
        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            $children = $mailer['mailers'] ?? [];

            return $children !== [] && collect($children)->every(fn ($child) => $this->isDeliveryMailer($child, [...$seen, $name]));
        }

        return in_array($transport, ['gmail_api', 'resend_https', 'smtp', 'sendmail', 'ses', 'ses-v2', 'postmark', 'resend', 'mailgun'], true);
    }
}
