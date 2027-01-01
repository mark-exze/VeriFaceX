<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EntryEvidence;
use App\Models\VerificationEvidence;
use Illuminate\Contracts\Filesystem\FileNotFoundException;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EvidenceImageController extends Controller
{
    public function entry(EntryEvidence $entryEvidence): StreamedResponse|Response
    {
        return $this->privateImage($entryEvidence->snapshot_path, $entryEvidence->expires_at, $entryEvidence->encrypted_snapshot);
    }

    public function verification(VerificationEvidence $verificationEvidence): StreamedResponse|Response
    {
        return $this->privateImage($verificationEvidence->snapshot_path, $verificationEvidence->expires_at, $verificationEvidence->encrypted_snapshot);
    }

    private function privateImage(?string $path, $expiresAt, ?string $encryptedSnapshot = null): StreamedResponse|Response
    {
        abort_if($expiresAt && $expiresAt->isPast(), 404);
        if ($encryptedSnapshot !== null) {
            $bytes = base64_decode($encryptedSnapshot, true);
            abort_if($bytes === false, 404);

            return response($bytes, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache', 'X-Content-Type-Options' => 'nosniff']);
        }
        abort_if(! $path || ($expiresAt && $expiresAt->isPast()), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        try {
            return Storage::disk('local')->response($path, 'face-evidence.jpg', [
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Disposition' => 'inline; filename="face-evidence.jpg"',
            ]);
        } catch (FileNotFoundException) {
            abort(404);
        }
    }
}
