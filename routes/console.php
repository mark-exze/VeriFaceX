<?php

use App\Models\EntryEvidence;
use App\Models\SystemLog;
use App\Models\VerificationEvidence;
use App\Services\Security\RecordArchiveService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Minishlink\WebPush\VAPID;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    RecordArchiveService::exclude(EntryEvidence::query(), 'entry_evidences', 'entry_evidence_id')
        ->where('expires_at', '<=', now())
        ->lazyById(100, 'entry_evidence_id')
        ->each(function (EntryEvidence $evidence): void {
            DB::transaction(function () use ($evidence): void {
                $expired = EntryEvidence::whereKey($evidence->getKey())->where('expires_at', '<=', now())->lockForUpdate()->first();
                if (! $expired) {
                    return;
                }
                $path = $expired->snapshot_path;
                $expired->delete();
                SystemLog::create([
                    'user_id' => null,
                    'action' => 'retention.entry_evidence_id.purge',
                    'description' => json_encode(['entity' => EntryEvidence::class, 'id' => $expired->getKey(), 'affected_records' => 1, 'reason' => 'Configured evidence retention expired']),
                    'timestamp' => now(),
                ]);
                if ($path) {
                    DB::afterCommit(fn () => Storage::disk('local')->delete($path));
                }
            });
        });
})->daily()->name('purge-expired-entry-evidence')->withoutOverlapping();

Schedule::call(function (): void {
    RecordArchiveService::exclude(VerificationEvidence::query(), 'verification_evidences', 'verification_evidence_id')
        ->where('expires_at', '<=', now())
        ->lazyById(100, 'verification_evidence_id')
        ->each(function (VerificationEvidence $evidence): void {
            DB::transaction(function () use ($evidence): void {
                $expired = VerificationEvidence::whereKey($evidence->getKey())->where('expires_at', '<=', now())->lockForUpdate()->first();
                if (! $expired) {
                    return;
                }
                $path = $expired->snapshot_path;
                $expired->delete();
                SystemLog::create([
                    'user_id' => null,
                    'action' => 'retention.verification_evidence_id.purge',
                    'description' => json_encode(['entity' => VerificationEvidence::class, 'id' => $expired->getKey(), 'affected_records' => 1, 'reason' => 'Configured evidence retention expired']),
                    'timestamp' => now(),
                ]);
                if ($path) {
                    DB::afterCommit(fn () => Storage::disk('local')->delete($path));
                }
            });
        });
})->daily()->name('purge-expired-verification-evidence')->withoutOverlapping();

Schedule::command('students:notify')->everyMinute()->withoutOverlapping();

Artisan::command('students:push-keys', function () {
    if (config('deployment.mode') === 'cloud') {
        $this->error('Configure stable Web Push keys through Render environment secrets.');

        return 1;
    }

    $path = storage_path('app/private/webpush.json');
    if (is_file($path)) {
        $this->info('Existing Web Push keys preserved.');

        return;
    }
    File::ensureDirectoryExists(dirname($path));
    file_put_contents($path, json_encode(VAPID::createVapidKeys()), LOCK_EX);
    $this->info('Web Push keys saved privately. Clear the configuration cache before use.');
})->purpose('Create private Web Push signing keys without printing secrets');

if (config('deployment.mode') === 'lab' && config('hybrid.enabled')) {
    Schedule::command('hybrid:sync')->everyMinute()->withoutOverlapping();
}
