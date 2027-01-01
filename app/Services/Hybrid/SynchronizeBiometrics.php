<?php

namespace App\Services\Hybrid;

use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class SynchronizeBiometrics
{
    public function run(BiometricExchange $exchange): array
    {
        $url = (string) config('hybrid.cloud_url');
        if (config('deployment.mode') !== 'lab' || ! BiometricExchange::enabled()
            || ! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || parse_url($url, PHP_URL_USER) || parse_url($url, PHP_URL_QUERY) || parse_url($url, PHP_URL_FRAGMENT)) {
            throw new RuntimeException('Biometric synchronization configuration is incomplete.');
        }
        $path = config('hybrid.biometric_state_path');
        if (! is_dir(dirname($path)) && ! mkdir(dirname($path), 0700, true) && ! is_dir(dirname($path))) {
            throw new RuntimeException('Private checkpoint is unavailable.');
        }
        $lock = fopen($path.'.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Biometric synchronization already running.');
        }
        try {
            $states = is_file($path) ? json_decode(Crypt::decryptString(file_get_contents($path)), true, flags: JSON_THROW_ON_ERROR) : [];
            $result = ['synchronized' => 0, 'conflicts' => 0, 'blocked' => 0, 'offline' => false];
            $deadline = microtime(true) + 40;
            foreach (User::where('status', 'Active')->whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->lazyById(25, 'user_id') as $student) {
                if (microtime(true) > $deadline) {
                    $result['blocked']++;
                    break;
                }
                if (! $exchange->eligible($student)) {
                    continue;
                }
                try {
                    $identity = $exchange->identity($student);
                    $key = hash('sha256', json_encode($identity, JSON_THROW_ON_ERROR));
                    $templates = $exchange->snapshot($student);
                    $local = $exchange->revision($templates);
                    if (! $templates && isset($states[$key]) && $states[$key] !== $local) {
                        $result['conflicts']++;

                        continue;
                    }
                    $nonce = bin2hex(random_bytes(32));
                    $data = ['identity' => $identity, 'model' => config('biometrics.phase_2a_model_version'),
                        'nonce' => $nonce, 'base' => $states[$key] ?? null,
                        'changed' => $templates && $local !== ($states[$key] ?? null), 'templates' => $templates];
                    $body = json_encode(['payload' => $exchange->cipher()->encryptString(json_encode($data, JSON_THROW_ON_ERROR))], JSON_THROW_ON_ERROR);
                    $time = (string) now()->timestamp;
                    $signature = hash_hmac('sha256', "POST\n".BiometricExchange::PATH."\n".$time."\n".hash('sha256', $body), config('hybrid.biometric_secret'));
                    try {
                        $response = Http::withOptions(['allow_redirects' => false])->connectTimeout(5)->timeout(15)
                            ->withHeaders(['X-Hybrid-Station' => config('hybrid.station_id'), 'X-Hybrid-Time' => $time, 'X-Hybrid-Signature' => $signature])
                            ->withBody($body, 'application/json')->post(rtrim($url, '/').BiometricExchange::PATH);
                    } catch (ConnectionException) {
                        $result['offline'] = true;
                        break;
                    }
                    if (! $response->successful()) {
                        $result[$response->status() === 409 ? 'conflicts' : 'blocked']++;

                        continue;
                    }
                    $remote = json_decode($exchange->cipher()->decryptString($response->json('payload')), true, flags: JSON_THROW_ON_ERROR);
                    $exchange->validateTemplates($remote['templates'] ?? null);
                    abort_unless(($remote['nonce'] ?? null) === $nonce && ($remote['identity'] ?? null) === $identity
                        && ($remote['revision'] ?? null) === $exchange->revision($remote['templates']), 409);
                    DB::transaction(function () use ($student, $exchange, $remote, $local, $identity) {
                        $locked = User::whereKey($student->getKey())->lockForUpdate()->firstOrFail();
                        abort_unless($exchange->eligible($locked) && $exchange->identity($locked) === $identity
                            && $exchange->revision($exchange->snapshot($locked)) === $local, 409);
                        if ($remote['revision'] !== $local) {
                            $exchange->replace($locked, $remote['templates']);
                        }
                    });
                    $states[$key] = $remote['revision'];
                    $encrypted = Crypt::encryptString(json_encode($states, JSON_THROW_ON_ERROR));
                    if (file_put_contents($path.'.tmp', $encrypted, LOCK_EX) === false || ! rename($path.'.tmp', $path)) {
                        throw new RuntimeException('Private checkpoint could not be saved.');
                    }
                    chmod($path, 0600);
                    $result['synchronized']++;
                } catch (\Throwable) {
                    // Never log provider bodies, identities, templates or cryptographic material.
                    $result['blocked']++;
                }
            }

            return $result;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
