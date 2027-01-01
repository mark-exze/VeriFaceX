<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Hybrid\BiometricExchange;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class BiometricSyncController extends Controller
{
    public function __invoke(Request $request, BiometricExchange $exchange)
    {
        abort_unless(config('deployment.mode') === 'cloud' && BiometricExchange::enabled(), 404);
        $time = (string) $request->header('X-Hybrid-Time');
        $body = $request->getContent();
        $signature = hash_hmac('sha256', "POST\n".BiometricExchange::PATH."\n".$time."\n".hash('sha256', $body), config('hybrid.biometric_secret'));
        abort_unless($request->isSecure() && strlen($body) <= 65536 && ctype_digit($time)
            && abs(now()->timestamp - (int) $time) <= 60
            && hash_equals((string) config('hybrid.station_id'), (string) $request->header('X-Hybrid-Station'))
            && hash_equals($signature, (string) $request->header('X-Hybrid-Signature')), 403, 'Station authentication failed.');
        try {
            $data = json_decode($exchange->cipher()->decryptString($request->input('payload')), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(422, 'Invalid encrypted document.');
        }
        abort_unless(is_array($data) && is_string($data['nonce'] ?? null) && preg_match('/^[a-f0-9]{64}$/', $data['nonce'])
            && is_array($data['identity'] ?? null) && is_bool($data['changed'] ?? null)
            && ($data['model'] ?? null) === config('biometrics.phase_2a_model_version')
            && (is_null($data['base'] ?? null) || (is_string($data['base']) && preg_match('/^[a-f0-9]{64}$/', $data['base'])))
            && is_string($data['identity']['university_id'] ?? null)
            && is_string($data['identity']['email'] ?? null)
            && is_string($data['identity']['consent_version'] ?? null), 422, 'Invalid exchange fields.');
        $exchange->validateTemplates($data['templates'] ?? null);
        abort_unless(Cache::add('biometric-nonce:'.hash('sha256', $data['nonce']), true, 180), 409, 'Replay rejected.');
        $result = DB::transaction(function () use ($data, $exchange) {
            $student = User::where('university_id', $data['identity']['university_id'] ?? '')
                ->where('email', $data['identity']['email'] ?? '')->lockForUpdate()->first();
            abort_unless($student && $exchange->eligible($student)
                && $exchange->identity($student) === $data['identity'], 403, 'Student identity or consent does not match.');
            $current = $exchange->snapshot($student);
            $revision = $exchange->revision($current);
            $incoming = $exchange->revision($data['templates']);
            if ($data['changed'] && $revision !== $incoming) {
                // First pairing only fills an empty destination. Later changes use compare-and-swap.
                abort_if($current && $revision !== ($data['base'] ?? null), 409, 'Face changed on both installations; administrator review required.');
                abort_if(! $current && ($data['base'] ?? null) && $data['base'] !== $revision, 409, 'Removed templates require administrator review.');
                abort_if(! $data['templates'], 409, 'Template deletion is not synchronized.');
                $exchange->replace($student, $data['templates']);
                $current = $data['templates'];
                $revision = $incoming;
            }

            return ['nonce' => $data['nonce'], 'identity' => $exchange->identity($student),
                'templates' => $current, 'revision' => $revision];
        });

        return response()->json(['payload' => $exchange->cipher()->encryptString(json_encode($result, JSON_THROW_ON_ERROR))])
            ->header('Cache-Control', 'no-store');
    }
}
