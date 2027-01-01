<?php

namespace App\Services\Monitoring;

use App\Enums\AttendanceMethod;
use App\Models\AttendanceRecord;
use App\Models\VerificationLog;
use Illuminate\Support\Collection;

final class VerificationStagePresenter
{
    /** Keep every original event; annotate completion only using corroborating records. */
    public function forLogs(Collection $logs): Collection
    {
        $ids = $logs->map(fn ($log) => $log->metadata['attendance_id'] ?? null)
            ->filter(fn ($id) => is_numeric($id) && (int) $id > 0)->unique()->values();
        $records = AttendanceRecord::with('status')->whereIn('attendance_id', $ids)->get()->keyBy('attendance_id');
        $barcodes = VerificationLog::with('type')->where('result', 'accepted')
            ->whereHas('type', fn ($q) => $q->where('type_name', 'Barcode'))
            ->whereIn('metadata->attendance_id', $ids)->get();

        return $logs->mapWithKeys(function (VerificationLog $log) use ($records, $barcodes): array {
            $type = $log->type?->type_name;
            $record = $records->get($log->metadata['attendance_id'] ?? null);
            $complete = $type === 'Face' && $log->result->value === 'accepted' && ! $log->failure_reason
                && $record && $record->check_in_at !== null && $record->attendance_method === AttendanceMethod::MultiVerification
                && $record->session_id === $log->session_id && $record->user_id === $log->user_id
                && $barcodes->contains(fn ($barcode) => $barcode->session_id === $log->session_id
                    && $barcode->user_id === $log->user_id && ! $barcode->failure_reason
                    && (string) ($barcode->metadata['attendance_id'] ?? '') === (string) $record->attendance_id);
            $enrollmentRequired = in_array($log->failure_reason, ['face_not_enrolled', 'no_enrollment', 'incompatible_templates'], true);
            $stage = $complete ? 'Multi-Verification' : match ($type) {
                'Barcode' => 'Barcode', 'Face' => 'Facial Recognition', default => 'Unknown stage',
            };
            $detail = match (true) {
                $complete => 'Barcode and facial verification accepted; attendance saved as '.$record->status->status_name.'.',
                $enrollmentRequired => 'Facial matching was not performed. No attendance completion is established by this event.',
                $type === 'Barcode' && $log->result->value === 'accepted' => 'Barcode identification accepted. This event alone does not establish facial matching or attendance.',
                $type === 'Face' && $log->result->value === 'accepted' => 'Facial matching accepted. No linked multi-verification attendance completion is established.',
                $type === 'Face' && in_array($log->failure_reason, ['duplicate_attendance', 'inactive_student', 'not_enrolled', 'session_closed'], true) => 'Facial-stage processing stopped at a prerequisite. This event does not prove a face comparison occurred.',
                default => 'Recorded '.$type.' event. Events are retained individually in timestamp order.',
            };

            return [$log->verification_id => [
                'stage' => $stage, 'factor' => $type ?? 'Unknown', 'complete' => $complete,
                'result' => $log->outcomeLabel(),
                'reason' => $enrollmentRequired ? 'Face enrollment required' : ($log->failure_reason ? ucfirst(str_replace('_', ' ', $log->failure_reason)) : null),
                'detail' => $detail,
            ]];
        });
    }
}
