<?php

namespace App\Services\Hybrid;

use App\Enums\AttendanceMethod;
use App\Enums\CourseOfferingStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\VerificationResult;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Camera;
use App\Models\Device;
use App\Models\Enrollment;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use App\Services\Attendance\AttendanceSessionService;
use App\Services\Attendance\ScheduledAttendanceOccurrenceService;
use App\Services\Occupancy\OccupancyEventService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ReceiveHybridEvent
{
    public function receive(array $event, string $hash): array
    {
        return DB::transaction(function () use ($event, $hash) {
            $key = ['station_id' => config('hybrid.station_id'), 'event_id' => $event['event_id']];
            $receipt = DB::table('hybrid_event_receipts')->where($key)->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->payload_hash, $hash), 409, 'Event identity conflict.');

                // A committed receipt is authoritative, even if a timetable was subsequently edited.
                return ['status' => 'already_accepted'];
            }
            if (isset($event['session_identity'])) {
                $paired = app(SessionIdentity::class)->resolve($event['session_identity']);
                $session = AttendanceSession::with('offering.instructor')->lockForUpdate()->findOrFail($paired->session_id);
                abort_unless(app(SessionIdentity::class)->describe($session) === $event['session_identity'], 409, 'pairing_missing');
                $operator = $session->offering->instructor;
            } else {
                // Backward compatibility for already-encrypted legacy queue entries only.
                $operator = User::where('email', config('hybrid.operator_email'))->where('status', 'Active')->firstOrFail();
                $session = AttendanceSession::with('offering')->lockForUpdate()->findOrFail($event['session_id']);
            }
            abort_unless($operator->status === 'Active' && in_array($operator->role, ['Instructor', 'Administrator'], true), 403);
            app(AttendanceSessionService::class)->assertOwnership($operator, $session);
            abort_unless($session->offering->status === CourseOfferingStatus::Active, 422, 'Course offering is inactive.');
            abort_unless(in_array($session->room_id, config('hybrid.room_ids'), true), 403);
            // Recheck after the session lock: concurrent retries must not write twice.
            $receipt = DB::table('hybrid_event_receipts')->where($key)->lockForUpdate()->first();
            if ($receipt) {
                abort_unless(hash_equals($receipt->payload_hash, $hash), 409, 'Event identity conflict.');

                return ['status' => 'already_accepted'];
            }
            $age = now()->timestamp - $event['observed_at'];
            abort_unless($age >= -30 && $age <= config('hybrid.max_age') && $session->status === 'open'
                && $event['observed_at'] >= $session->opens_at->timestamp, 422, 'Event expired or session is not open.');
            if ($session->schedule_id) {
                abort_unless(app(ScheduledAttendanceOccurrenceService::class)->isWithinOccurrenceWindow($session), 422, 'Session window has ended.');
            }
            if ($event['kind'] === 'occupancy') {
                $cameras = Camera::where('room_id', $session->room_id)->where('camera_type', 'line_crossing')->where('status', 'Active')->get();
                abort_unless($cameras->count() === 1, 422, 'Exactly one approved Camera B is required.');
                app(OccupancyEventService::class)->record($operator, $session, $cameras->sole(), $event['direction'])->update(['observed_at' => Carbon::createFromTimestamp($event['observed_at'])]);
            } elseif ($event['kind'] === 'verification') {
                abort_unless(Device::where('room_id', $session->room_id)->where('status', 'Active')->exists(), 422, 'An approved Camera A station is required.');
                $student = isset($event['university_id']) ? User::where('university_id', $event['university_id'])->firstOrFail() : null;
                if ($student) {
                    abort_unless($student->role === 'Student' && $student->status === 'Active' && $student->privacy_consent_at, 422);
                    abort_unless(Enrollment::where('student_id', $student->user_id)->where('offering_id', $session->course_offering_id)->where('status', 'active')->when($session->schedule_id, fn ($q, $id) => $q->where(fn ($q) => $q->whereNull('schedule_id')->orWhere('schedule_id', $id)))->exists(), 422);
                }
                $existing = VerificationLog::where('session_id', $session->session_id)->where('metadata->source', 'trusted_lab')->where('metadata->event_id', $event['event_id'])->first();
                if ($existing) {
                    abort_unless($existing->user_id === $student?->user_id && $existing->result->value === $event['result'] && $existing->type->type_name === $event['verification_type'], 409, 'Event identity conflict.');
                }
                if (! $existing) {
                    VerificationLog::create([
                        'session_id' => $session->session_id, 'user_id' => $student?->user_id,
                        'verification_type_id' => VerificationType::where('type_name', $event['verification_type'])->firstOrFail()->verification_type_id,
                        'result' => $event['result'], 'verified_at' => Carbon::createFromTimestamp($event['observed_at']),
                        'metadata' => ['source' => 'trusted_lab', 'event_id' => $event['event_id'], 'station_id' => $key['station_id']],
                    ]);
                }
            } else {
                abort_unless(Device::where('room_id', $session->room_id)->where('status', 'Active')->exists(), 422, 'An approved Camera A station is required.');
                $student = User::where('university_id', $event['university_id'])->lockForUpdate()->firstOrFail();
                abort_unless($student->role === 'Student' && $student->status === 'Active' && $student->privacy_consent_at, 422, 'Student is not eligible.');
                abort_unless(Enrollment::where('student_id', $student->user_id)->where('offering_id', $session->course_offering_id)
                    ->where('status', EnrollmentStatus::Active->value)
                    ->when($session->schedule_id, fn ($q, $id) => $q->where(fn ($q) => $q->whereNull('schedule_id')->orWhere('schedule_id', $id)))->exists(), 422, 'Student is not enrolled in this session.');
                $record = AttendanceRecord::where('session_id', $session->session_id)->where('user_id', $student->user_id)->first();
                if (! $record) {
                    $status = $session->schedule_id ? app(ScheduledAttendanceOccurrenceService::class)->attendanceStatusName($session) : 'Present';
                    $record = AttendanceRecord::create([
                        'session_id' => $session->session_id, 'user_id' => $student->user_id,
                        'status_id' => AttendanceStatus::where('status_name', $status)->firstOrFail()->status_id,
                        'check_in_at' => now(), 'attendance_method' => AttendanceMethod::MultiVerification,
                    ]);
                    foreach (['Barcode', 'Face'] as $type) {
                        $reference = $event['verification_refs'][$type] ?? null;
                        if ($reference) {
                            abort_unless($reference['observed_at'] <= $event['observed_at'] && $reference['observed_at'] >= $session->opens_at->timestamp && $event['observed_at'] - $reference['observed_at'] <= 300, 422);
                            $existing = VerificationLog::where('session_id', $session->session_id)->where('user_id', $student->user_id)->where('metadata->event_id', $reference['event_id'])->where('metadata->source', 'trusted_lab')->where('result', 'accepted')->whereHas('type', fn ($q) => $q->where('type_name', $type))->first();
                            if ($existing) {
                                $existing->update(['metadata' => [...$existing->metadata, 'attendance_id' => $record->attendance_id]]);

                                continue;
                            }
                        }
                        VerificationLog::create([
                            'session_id' => $session->session_id, 'user_id' => $student->user_id,
                            'verification_type_id' => VerificationType::where('type_name', $type)->firstOrFail()->verification_type_id,
                            'result' => VerificationResult::Accepted, 'verified_at' => Carbon::createFromTimestamp($reference['observed_at'] ?? $event['observed_at']),
                            'metadata' => ['station_id' => $key['station_id'], 'event_id' => $reference['event_id'] ?? $key['event_id'], 'attendance_id' => $record->attendance_id, 'source' => 'trusted_lab'],
                        ]);
                    }
                }
            }
            DB::table('hybrid_event_receipts')->insert([...$key, 'payload_hash' => $hash, 'session_id' => $session->session_id, 'kind' => $event['kind'], 'received_at' => now()]);

            return ['status' => 'accepted'];
        }, 3);
    }
}
