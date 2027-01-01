<?php

namespace App\Services\Hybrid;

use App\Enums\CourseOfferingStatus;
use App\Models\AttendanceSession;
use App\Services\Attendance\AttendanceSessionService;
use Illuminate\Auth\Access\AuthorizationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class SessionIdentity
{
    public function describe(AttendanceSession $session): array
    {
        $session->loadMissing('offering.course', 'offering.section', 'offering.instructor', 'schedule', 'room');
        $offering = $session->offering;
        $instructor = $offering?->instructor;
        abort_unless($instructor && $instructor->status === 'Active' && $instructor->role === 'Instructor', 422, 'pairing_instructor_ineligible');
        app(AttendanceSessionService::class)->assertOwnership($instructor, $session);
        abort_unless($offering->status === CourseOfferingStatus::Active && $session->room && $offering->course, 422, 'pairing_academics_ineligible');
        $schedule = $session->schedule;
        abort_if($session->schedule_id && (! $schedule || ! $schedule->isActive()
            || $schedule->offering_id !== $offering->offering_id || $schedule->room_id !== $session->room_id), 422, 'pairing_schedule_invalid');

        // Exact identifiers: never infer identity from database row IDs or approximate names.
        return [
            'instructor_email' => $instructor->email,
            'instructor_university_id' => $instructor->university_id,
            'course_code' => $offering->course->course_code,
            'academic_year' => $offering->academic_year,
            'semester' => $offering->semester,
            'section' => $offering->section ? [$offering->section->program, (string) $offering->section->year_level, $offering->section->section] : null,
            'room' => $session->room->room_name,
            'date' => $session->session_date->format('Y-m-d'),
            'schedule' => $schedule ? [$schedule->day_of_week, $schedule->schedule_type, $schedule->start_time, $schedule->end_time] : null,
        ];
    }

    public function resolve(array $identity): AttendanceSession
    {
        $candidates = AttendanceSession::with('offering.course', 'offering.section', 'offering.instructor', 'schedule', 'room')
            ->whereIn('room_id', config('hybrid.room_ids'))->whereDate('session_date', $identity['date'] ?? '')
            ->whereHas('offering.instructor', fn ($q) => $q->where('email', $identity['instructor_email'] ?? ''))
            ->limit(201)->get();
        abort_if($candidates->count() > 200, 409, 'pairing_scan_limit');
        $matches = $candidates->filter(function ($session) use ($identity) {
            try {
                return $this->describe($session) === $identity;
            } catch (HttpExceptionInterface|AuthorizationException $e) {
                return false;
            }
        });
        abort_unless($matches->count() === 1, 409, $matches->isEmpty() ? 'pairing_missing' : 'pairing_ambiguous');

        return $matches->sole();
    }
}
