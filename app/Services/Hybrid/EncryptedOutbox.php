<?php

namespace App\Services\Hybrid;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class EncryptedOutbox
{
    public function synchronize(array $events): array
    {
        $path = config('hybrid.queue_path');
        if (! is_dir(dirname($path)) && ! mkdir(dirname($path), 0700, true) && ! is_dir(dirname($path))) {
            throw new RuntimeException('Cannot create private synchronization queue.');
        }
        $lock = fopen($path.'.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Synchronization is already running.');
        }
        try {
            $state = is_file($path) ? json_decode(Crypt::decryptString(file_get_contents($path)), true, flags: JSON_THROW_ON_ERROR) : ['pending' => [], 'sent' => [], 'last_scan' => now()->timestamp];
            if (now()->timestamp - ($state['last_scan'] ?? 0) > config('hybrid.max_age')) {
                throw new RuntimeException('Synchronization gap requires review of laboratory records before resetting the queue checkpoint.');
            }
            $state['last_scan'] = now()->timestamp;
            $state['sent'] = array_filter($state['sent'], fn ($time) => $time >= now()->timestamp - config('hybrid.max_age'));
            foreach ($events as $event) {
                $id = $event['event_id'];
                if (! isset($state['sent'][$id]) && ! isset($state['pending'][$id])) {
                    if (count($state['pending']) + count($state['sent']) >= config('hybrid.queue_limit')) {
                        throw new RuntimeException('Synchronization queue is full. Review synchronization before continuing capture.');
                    }
                    $state['pending'][$id] = $event;
                }
            }
            $this->save($path, $state);
            $accepted = 0;
            $blocked = [];
            $issues = [];
            $attempts = 0;
            foreach ($state['pending'] as $id => $event) {
                $group = hash('sha256', json_encode($event['session_identity'] ?? $event['session_id'], JSON_THROW_ON_ERROR));
                if (isset($blocked[$group])) {
                    continue;
                }
                if (++$attempts > 100) {
                    break;
                }
                if (now()->timestamp - $event['observed_at'] > config('hybrid.max_age')) {
                    $blocked[$group] = true;
                    $issues[] = 'expired_requires_review';

                    continue;
                }
                $body = json_encode($event, JSON_THROW_ON_ERROR);
                $time = (string) now()->timestamp;
                try {
                    $response = Http::withOptions(['allow_redirects' => false])->connectTimeout(5)->timeout(10)
                        ->withHeaders(['X-Hybrid-Station' => config('hybrid.station_id'), 'X-Hybrid-Time' => $time,
                            'X-Hybrid-Signature' => EventSignature::sign($body, $time, config('hybrid.secret'))])
                        ->withBody($body, 'application/json')->post(rtrim(config('hybrid.cloud_url'), '/').'/api/hybrid/events');
                } catch (\Throwable) {
                    return ['accepted' => $accepted, 'pending' => count($state['pending']), 'state' => 'offline'];
                }
                if (! $response->successful() || ! in_array($response->json('status'), ['accepted', 'already_accepted'], true)) {
                    $code = $response->json('code');
                    $issues[] = in_array($code, ['pairing_missing', 'pairing_ambiguous', 'pairing_scan_limit'], true) ? $code : 'rejected_requires_review';
                    $blocked[$group] = true;

                    continue;
                }
                unset($state['pending'][$id]);
                $state['sent'][$id] = $event['observed_at'];
                $this->save($path, $state);
                $accepted++;
            }

            // Rotate blocked session groups behind healthy sessions, preserving per-session order.
            $deferred = [];
            foreach ($state['pending'] as $id => $event) {
                $group = hash('sha256', json_encode($event['session_identity'] ?? $event['session_id'], JSON_THROW_ON_ERROR));
                if (isset($blocked[$group])) {
                    $deferred[$id] = $event;
                    unset($state['pending'][$id]);
                }
            }
            $state['pending'] += $deferred;
            $this->save($path, $state);

            return ['accepted' => $accepted, 'pending' => count($state['pending']), 'state' => $issues[0] ?? 'ok', 'issues' => array_values(array_unique($issues))];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function save(string $path, array $state): void
    {
        $encrypted = Crypt::encryptString(json_encode($state, JSON_THROW_ON_ERROR));
        if (file_put_contents($path.'.tmp', $encrypted, LOCK_EX) !== strlen($encrypted) || ! rename($path.'.tmp', $path)) {
            throw new RuntimeException('Cannot persist synchronization queue.');
        }
        chmod($path, 0600);
    }
}
