<?php

namespace App\Services\Biometrics;

use App\Models\VerificationEvidence;
use App\Models\VerificationLog;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class VerificationEvidenceService
{
    public function storeFor(VerificationLog $log, ?string $dataUrl): ?VerificationEvidence
    {
        if (! $dataUrl || $log->evidence()->exists()) {
            return $log->evidence;
        }

        $bytes = $this->decodeJpeg($dataUrl);
        if (config('deployment.mode') === 'cloud') {
            return VerificationEvidence::query()->create([
                'verification_id' => $log->verification_id,
                'snapshot_path' => 'database:encrypted',
                'encrypted_snapshot' => base64_encode($bytes),
                'captured_at' => now(),
                'expires_at' => now()->addDays(30),
            ]);
        }
        $path = 'verification-evidence/'.now()->format('Y/m').'/'.Str::uuid().'.jpg';
        Storage::disk('local')->put($path, $bytes);

        try {
            return VerificationEvidence::query()->create([
                'verification_id' => $log->verification_id,
                'snapshot_path' => $path,
                'captured_at' => now(),
                'expires_at' => now()->addDays(30),
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }
    }

    private function decodeJpeg(string $dataUrl): string
    {
        if (! preg_match('/^data:image\/jpeg;base64,(.+)$/s', $dataUrl, $matches)) {
            throw ValidationException::withMessages(['face_snapshots' => 'Each face snapshot must be a JPEG image.']);
        }

        $bytes = base64_decode($matches[1], true);
        if ($bytes === false || strlen($bytes) > 2_000_000 || @getimagesizefromstring($bytes) === false) {
            throw ValidationException::withMessages(['face_snapshots' => 'A face snapshot is invalid or too large.']);
        }

        return $bytes;
    }
}
