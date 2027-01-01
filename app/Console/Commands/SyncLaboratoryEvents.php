<?php

namespace App\Console\Commands;

use App\Services\Hybrid\BiometricExchange;
use App\Services\Hybrid\EncryptedOutbox;
use App\Services\Hybrid\LabEventSource;
use App\Services\Hybrid\SynchronizeBiometrics;
use Illuminate\Console\Command;

final class SyncLaboratoryEvents extends Command
{
    protected $signature = 'hybrid:sync';

    protected $description = 'Synchronize committed laboratory events using a private workstation credential';

    public function handle(LabEventSource $source, EncryptedOutbox $outbox): int
    {
        if (config('deployment.mode') !== 'lab' || ! config('hybrid.enabled')
            || strlen((string) config('hybrid.secret')) < 32 || ! config('hybrid.station_id')
            || ! array_filter(config('hybrid.local_room_ids'), fn ($id) => $id > 0) || ! filter_var(config('hybrid.cloud_url'), FILTER_VALIDATE_URL)
            || parse_url(config('hybrid.cloud_url'), PHP_URL_SCHEME) !== 'https'
            || parse_url(config('hybrid.cloud_url'), PHP_URL_USER) || parse_url(config('hybrid.cloud_url'), PHP_URL_QUERY)) {
            $this->error('Laboratory synchronization is disabled or its private configuration is incomplete.');

            return self::FAILURE;
        }
        try {
            $biometricFailure = false;
            if (config('hybrid.biometric_enabled')) {
                $biometrics = app(SynchronizeBiometrics::class)->run(app(BiometricExchange::class));
                $this->line('Face sync: synchronized='.$biometrics['synchronized'].'; conflicts='.$biometrics['conflicts'].'; blocked='.$biometrics['blocked'].'; offline='.(int) $biometrics['offline']);
                $biometricFailure = $biometrics['conflicts'] || $biometrics['blocked'] || $biometrics['offline'];
                if ($biometricFailure) {
                    $this->warn('Face sync needs attention: check both account identities and consent versions, connectivity, credential configuration, and concurrent face changes. No conflict is overwritten.');
                }
            }
            $result = $outbox->synchronize($source->events());
            if ($source->ineligibleSessions) {
                $this->warn('Ineligible local sessions: '.$source->ineligibleSessions.'. Check active instructor ownership and schedule/room assignments. Source records are preserved.');
            }
            $this->line('Synchronization: '.$result['state'].'; accepted='.$result['accepted'].'; pending='.$result['pending']);
            if ($result['state'] === 'offline') {
                $this->warn('Connection unavailable. Events remain encrypted; the scheduler retries next minute. Check connectivity before the 15-minute expiry.');
            }
            foreach ($result['issues'] ?? [] as $issue) {
                $this->warn(match ($issue) {
                    'pairing_missing' => 'Open the corresponding cloud session and check exact instructor, course, section, term, room and timetable identifiers.',
                    'pairing_ambiguous' => 'Multiple cloud sessions match. Review duplicate academic/session setup; no match was guessed.',
                    'expired_requires_review' => 'Events expired. Review laboratory records through the manual attendance workflow; do not change event IDs.',
                    default => 'Check workstation authorization, open session, enrollment and consent. Pending events are retained.',
                });
            }

            return $result['state'] === 'ok' && ! $source->ineligibleSessions && ! $biometricFailure ? self::SUCCESS : self::FAILURE;
        } catch (\Throwable) {
            $this->error('Synchronization stopped safely. Check private configuration, queue capacity and session pairing.');

            return self::FAILURE;
        }
    }
}
