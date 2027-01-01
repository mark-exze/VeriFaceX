<?php

namespace App\Services\Students;

use App\Models\StudentNotification;
use App\Models\StudentPushSubscription;
use App\Models\User;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class StudentPushService
{
    public function sendPending(): void
    {
        if (! config('student_notifications.public_key') || ! config('student_notifications.private_key')) {
            return;
        }
        $push = $this->transport();
        StudentNotification::where('kind', '<>', 'session')->whereNull('push_sent_at')->whereNull('read_at')->where('push_attempts', '<', 5)
            ->where('created_at', '>=', now()->subDay())->orderBy('id')->limit(100)->get()->each(function ($notification) use ($push) {
                if (! User::whereKey($notification->user_id)->where('status', 'Active')->whereHas('role', fn ($q) => $q->whereIn('role_name', ['Student', 'Instructor', 'Administrator']))->exists()) {
                    return;
                }
                $notification->increment('push_attempts');
                $ok = true;
                foreach (StudentPushSubscription::where('user_id', $notification->user_id)->get() as $device) {
                    try {
                        // Keep personal attendance details off phone lock screens and shared devices.
                        $report = $push->sendOneNotification(new Subscription($device->endpoint, $device->public_key, $device->auth_token, 'aes128gcm'), json_encode([
                            'title' => 'VeriFaceX notification', 'body' => 'You have a new portal update. Sign in to view it.',
                            'tag' => 'verifacex-'.$notification->id, 'url' => '/'.explode('/', ltrim($notification->url, '/'))[0].'/dashboard?notifications=1',
                        ]));
                        if ($report->isSubscriptionExpired()) {
                            $device->delete();
                        } elseif (! $report->isSuccess()) {
                            $ok = false;
                        }
                    } catch (\Throwable $exception) {
                        Log::warning('Student push attempt failed', ['notification_id' => $notification->id, 'exception_type' => $exception::class]);
                        $ok = false;
                    }
                }
                if ($ok) {
                    $notification->update(['push_sent_at' => now()]);
                }
            });
    }

    protected function transport(): WebPush
    {
        return new WebPush(['VAPID' => ['subject' => config('student_notifications.subject'), 'publicKey' => config('student_notifications.public_key'), 'privateKey' => config('student_notifications.private_key')]], ['TTL' => 3600], new Client(['timeout' => 10, 'allow_redirects' => false]));
    }
}
