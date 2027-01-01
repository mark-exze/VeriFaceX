<?php

namespace App\Services\Attendance;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final class PendingFaceVerificationStore
{
    private const KEY_PREFIX = 'verifacex:pending-face:';

    /**
     * @param  array{instructor_user_id: int, session_id: int|null, student_user_id: int, course_offering_id: int|null, device_id: int|null, created_at: string, verification_mode?: string}  $state
     * @return array{token: string, expires_in: int}
     */
    public function create(array $state): array
    {
        $token = Str::random(64);
        $ttl = (int) config('biometrics.pending_verification_ttl_seconds');

        $challenge = config('biometrics.attendance_liveness_enabled')
            ? [AttendanceLiveness::MODEL]
            : null;
        $state['liveness_challenge'] = $challenge;
        Cache::put($this->stateKey($token), $state, $ttl);
        Cache::put($this->issuedKey($token), true, $ttl * 2);

        return ['token' => $token, 'expires_in' => $ttl, 'liveness_challenge' => $challenge];
    }

    /** @return array<string, mixed>|null */
    public function get(string $token): ?array
    {
        $state = Cache::get($this->stateKey($token));

        return is_array($state) ? $state : null;
    }

    public function wasIssued(string $token): bool
    {
        return Cache::has($this->issuedKey($token));
    }

    public function consume(string $token): void
    {
        Cache::forget($this->stateKey($token));
        Cache::forget($this->issuedKey($token));
    }

    /** @template T @param callable(): T $callback @return T @throws LockTimeoutException */
    public function withLock(string $token, callable $callback): mixed
    {
        return Cache::lock($this->stateKey($token).':lock', 10)->block(3, $callback);
    }

    private function stateKey(string $token): string
    {
        return self::KEY_PREFIX.$token;
    }

    private function issuedKey(string $token): string
    {
        return self::KEY_PREFIX.'issued:'.$token;
    }
}
