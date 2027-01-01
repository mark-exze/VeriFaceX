<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Students\StudentNotificationService;
use App\Services\Students\StudentPushService;
use Illuminate\Console\Command;

class SyncStudentNotifications extends Command
{
    protected $signature = 'students:notify';

    protected $description = 'Generate portal reminders and deliver pending Web Push notifications';

    public function handle(StudentNotificationService $service, StudentPushService $push): int
    {
        User::where('status', 'Active')->whereHas('role', fn ($q) => $q->whereIn('role_name', ['Student', 'Instructor', 'Administrator']))->with('role')->chunkById(100, function ($users) use ($service) {
            foreach ($users as $user) {
                $service->sync($user);
            }
        }, 'user_id');
        $push->sendPending();
        $this->info('Portal notifications synchronized.');

        return self::SUCCESS;
    }
}
