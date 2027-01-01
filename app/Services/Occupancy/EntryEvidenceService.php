<?php

namespace App\Services\Occupancy;

use App\Enums\VerificationResult;
use App\Models\EntryEvidence;
use App\Models\OccupancyLog;
use App\Models\User;
use App\Models\VerificationLog;
use App\Services\Biometrics\FacialVerificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class EntryEvidenceService
{
    public function __construct(private readonly FacialVerificationService $facialVerification) {}

    public function record(User $instructor, array $data): EntryEvidence
    {
        $event = OccupancyLog::query()
            ->with(['session.offering', 'camera.room.schedules.offering'])
            ->findOrFail($data['occupancy_log_id']);

        $this->authorizeInstructor($instructor, $event);

        if ($event->direction !== 'IN') {
            throw ValidationException::withMessages(['occupancy_log_id' => 'Entry evidence is only accepted for IN crossings.']);
        }

        if ($existing = EntryEvidence::query()->where('occupancy_log_id', $event->id)->first()) {
            return $existing;
        }

        $expected = $this->expectedStudent($event, $instructor);
        $recognized = null;
        $snapshotPath = null;
        $encryptedSnapshot = null;
        $match = null;

        if ($data['capture_status'] === 'captured') {
            $match = $this->facialVerification->identifyOneForEntryEvidence($data['descriptor']);
            $recognized = $match['matched'] ? User::query()->find($match['user_id']) : null;
        }
        if (! empty($data['snapshot'])) {
            if (config('deployment.mode') === 'cloud') {
                $encryptedSnapshot = base64_encode($this->decodeSnapshot($data['snapshot']));
                $snapshotPath = 'database:encrypted';
            } else {
                $snapshotPath = $this->storeSnapshot($data['snapshot']);
            }
        }

        $status = match (true) {
            $data['capture_status'] !== 'captured' && ($snapshotPath || $encryptedSnapshot) => 'visual_only',
            $data['capture_status'] !== 'captured' => 'capture_unavailable',
            $expected && $recognized && $expected->is($recognized) => 'confirmed',
            $expected && $recognized => 'mismatch',
            ! $expected && $recognized => 'recognized_unverified',
            default => 'unknown',
        };

        try {
            return DB::transaction(fn () => EntryEvidence::query()->create([
                'occupancy_log_id' => $event->id,
                'expected_user_id' => $expected?->user_id,
                'recognized_user_id' => $recognized?->user_id,
                'status' => $status,
                'capture_status' => $data['capture_status'],
                'snapshot_path' => $snapshotPath,
                ...($encryptedSnapshot !== null ? ['encrypted_snapshot' => $encryptedSnapshot] : []),
                'match_distance' => $match['distance'] ?? null,
                'model_version' => $match['model_version'] ?? config('biometrics.phase_2a_model_version'),
                'face_count' => $data['face_count'],
                'captured_at' => now(),
                'expires_at' => now()->addDays(30),
            ]));
        } catch (\Throwable $exception) {
            if ($snapshotPath) {
                Storage::disk('local')->delete($snapshotPath);
            }
            throw $exception;
        }
    }

    private function authorizeInstructor(User $instructor, OccupancyLog $event): void
    {
        $authorized = $instructor->isAdministrator() || $event->session?->offering?->instructor_id === $instructor->user_id
            || ($event->camera?->room?->schedules
                ?->contains(fn ($schedule): bool => $schedule->offering?->instructor_id === $instructor->user_id) ?? false);

        if (! $authorized) {
            throw new AuthorizationException('This entry event is outside your assigned rooms.');
        }
    }

    private function expectedStudent(OccupancyLog $event, User $instructor): ?User
    {
        $query = VerificationLog::query()
            ->with('user')
            ->where('result', VerificationResult::Accepted)
            ->whereBetween('verified_at', [$event->observed_at->copy()->subSeconds(45), $event->observed_at->copy()->addSeconds(5)])
            ->whereHas('type', fn ($type) => $type->where('type_name', 'Face'))
            ->latest('verified_at');

        if ($event->session_id) {
            return $query->where('session_id', $event->session_id)->first()?->user;
        }

        return $query->whereNull('session_id')->limit(20)->get()
            ->first(fn (VerificationLog $log): bool => (int) ($log->metadata['room_id'] ?? 0) === (int) $event->camera?->room_id
                && (int) ($log->metadata['instructor_id'] ?? 0) === (int) $instructor->user_id
            )?->user;
    }

    private function storeSnapshot(string $dataUrl): string
    {
        $bytes = $this->decodeSnapshot($dataUrl);
        $path = 'entry-evidence/'.now()->format('Y/m').'/'.Str::uuid().'.jpg';
        Storage::disk('local')->put($path, $bytes);

        return $path;
    }

    private function decodeSnapshot(string $dataUrl): string
    {
        if (! preg_match('/^data:image\/jpeg;base64,(.+)$/s', $dataUrl, $matches)) {
            throw ValidationException::withMessages(['snapshot' => 'The snapshot must be a JPEG image.']);
        }

        $bytes = base64_decode($matches[1], true);
        if ($bytes === false || strlen($bytes) > 2_000_000 || @getimagesizefromstring($bytes) === false) {
            throw ValidationException::withMessages(['snapshot' => 'The snapshot image is invalid or too large.']);
        }

        return $bytes;
    }
}
