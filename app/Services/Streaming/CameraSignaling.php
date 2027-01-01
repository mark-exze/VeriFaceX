<?php

namespace App\Services\Streaming;

use App\Models\AttendanceSession;
use App\Models\SystemLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

final class CameraSignaling
{
    public const LEASE_SECONDS = 45;

    public function exchange(Request $request, AttendanceSession $session, array $data): array
    {
        $key = 'camera-stream:'.$session->getKey();

        return Cache::lock($key.':lock', 5)->block(2, function () use ($request, $session, $data, $key): array {
            $encrypted = Cache::get($key);
            $state = $encrypted ? Crypt::decrypt($encrypted) : null;
            if ($state && $state['expires'] <= now()->timestamp) {
                $state = null;
            }
            $actor = [
                'user' => $request->user()->getKey(),
                'login' => hash('sha256', $request->session()->getId()),
                'client' => $data['client'],
            ];
            $action = $data['action'];
            if ($action === 'start') {
                abort_if($state && $state['publisher'] !== $actor, 409, 'Another station is already sharing this session.');
                if (! $state) {
                    $state = ['publisher' => $actor, 'viewers' => [], 'expires' => now()->timestamp + self::LEASE_SECONDS];
                    $this->audit($request, $session, 'started');
                }
            }
            abort_unless($state, 409, 'The station is not sharing. Ask the operator to start sharing.');
            $publisher = $state['publisher'] === $actor;
            $id = $data['client'];
            $state['viewers'] = array_filter($state['viewers'], fn ($viewer) => $viewer['expires'] > now()->timestamp);
            if ($action === 'join') {
                abort_if($publisher, 409, 'Open the viewer on another browser tab or device.');
                abort_if(! isset($state['viewers'][$id]) && count($state['viewers']) >= 3, 409, 'Three viewers are already connected. Try again later.');
                if (isset($state['viewers'][$id])) {
                    abort_unless($state['viewers'][$id]['actor'] === $actor, 403);
                } else {
                    $state['viewers'][$id] = ['actor' => $actor, 'offer' => $data['sdp'], 'answer' => null, 'expires' => now()->timestamp + self::LEASE_SECONDS];
                    $this->audit($request, $session, 'viewer_joined');
                }
            } elseif (in_array($action, ['start', 'publish', 'answer', 'stop'], true)) {
                abort_unless($publisher, 403);
                $state['expires'] = now()->timestamp + self::LEASE_SECONDS;
                if ($action === 'answer') {
                    abort_unless(isset($state['viewers'][$data['viewer']]), 409, 'Viewer disconnected.');
                    $state['viewers'][$data['viewer']]['answer'] ??= $data['sdp'];
                }
                if ($action === 'stop') {
                    Cache::forget($key);
                    $this->audit($request, $session, 'stopped');

                    return ['sharing' => false];
                }
            } else {
                abort_unless(isset($state['viewers'][$id]) && $state['viewers'][$id]['actor'] === $actor, 403);
                $state['viewers'][$id]['expires'] = now()->timestamp + self::LEASE_SECONDS;
                if ($action === 'leave') {
                    unset($state['viewers'][$id]);
                }
            }
            Cache::put($key, Crypt::encrypt($state), self::LEASE_SECONDS);
            if ($publisher) {
                return ['sharing' => true, 'viewers' => collect($state['viewers'])->map(fn ($viewer, $id) => [
                    'id' => $id, 'offer' => $viewer['offer'], 'answered' => $viewer['answer'] !== null,
                ])->values()->all()];
            }

            return ['sharing' => true, 'answer' => $state['viewers'][$id]['answer'] ?? null];
        });
    }

    private function audit(Request $request, AttendanceSession $session, string $action): void
    {
        SystemLog::create([
            'user_id' => $request->user()->getKey(), 'action' => 'camera_stream.'.$action,
            'description' => 'Camera sharing session '.$session->getKey().'. No video recorded.',
            'ip_address' => $request->ip(), 'timestamp' => now(),
        ]);
    }

    public function iceServers(): array
    {
        $servers = [];
        if ($url = config('streaming.stun_url')) {
            $servers[] = ['urls' => $url];
        }
        if (($url = config('streaming.turn_url')) && ($secret = config('streaming.turn_secret'))) {
            $username = (now()->timestamp + 600).':'.bin2hex(random_bytes(8));
            $servers[] = ['urls' => $url, 'username' => $username, 'credential' => base64_encode(hash_hmac('sha1', $username, $secret, true))];
        }

        return $servers;
    }
}
