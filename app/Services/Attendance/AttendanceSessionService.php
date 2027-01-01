<?php

namespace App\Services\Attendance;

use App\Enums\CourseOfferingStatus;
use App\Models\AttendanceSession;
use App\Models\CourseOffering;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceSessionService
{
    public function createSession(User $instructor, array $attributes): AttendanceSession
    {
        return DB::transaction(function () use ($instructor, $attributes): AttendanceSession {
            $offering = $this->ownedOffering($instructor, (int) $attributes['course_offering_id'], true);
            $this->ensureOfferingActive($offering);
            $this->validateScheduleAndRoom($offering, $attributes['schedule_id'] ?? null, (int) $attributes['room_id']);

            if ($attributes['status'] === 'open') {
                $this->ensureNoOpenSession($offering);
            }

            $duplicate = AttendanceSession::query()
                ->where('course_offering_id', $offering->offering_id)
                ->where('room_id', $attributes['room_id'])
                ->whereDate('session_date', $attributes['session_date'])
                ->where('opens_at', $attributes['opens_at'])
                ->when($attributes['schedule_id'] ?? null, fn ($query, $id) => $query->where('schedule_id', $id), fn ($query) => $query->whereNull('schedule_id'))
                ->exists();
            if ($duplicate) {
                throw ValidationException::withMessages(['opens_at' => 'An identical attendance session already exists.']);
            }

            return AttendanceSession::create([
                ...$attributes,
                'opened_by' => $instructor->user_id,
                'closes_at' => null,
            ]);
        });
    }

    public function openSession(User $instructor, AttendanceSession $session): AttendanceSession
    {
        return $this->transition($instructor, $session, 'scheduled', function (AttendanceSession $locked): void {
            $this->ensureOfferingActive($locked->offering);
            if ($locked->schedule_id && ! Schedule::active()->whereKey($locked->schedule_id)->exists()) {
                throw ValidationException::withMessages(['schedule_id' => 'Reactivate this schedule before opening its attendance session.']);
            }
            $this->ensureNoOpenSession($locked->offering, $locked->session_id);
            $locked->update(['status' => 'open', 'opens_at' => now(), 'closes_at' => null]);
        });
    }

    public function closeSession(User $instructor, AttendanceSession $session): AttendanceSession
    {
        return $this->transition($instructor, $session, 'open', fn (AttendanceSession $locked) => $locked->update(['status' => 'closed', 'closes_at' => now()]));
    }

    public function cancelSession(User $instructor, AttendanceSession $session): AttendanceSession
    {
        return $this->transition($instructor, $session, 'scheduled', fn (AttendanceSession $locked) => $locked->update(['status' => 'cancelled']));
    }

    public function assertOwnership(User $instructor, AttendanceSession $session): void
    {
        $this->ownedOffering($instructor, $session->course_offering_id);
    }

    private function transition(User $instructor, AttendanceSession $session, string $requiredStatus, callable $change): AttendanceSession
    {
        return DB::transaction(function () use ($instructor, $session, $requiredStatus, $change): AttendanceSession {
            $locked = AttendanceSession::query()->lockForUpdate()->findOrFail($session->session_id);
            $this->ownedOffering($instructor, $locked->course_offering_id, true);
            if ($locked->status !== $requiredStatus) {
                throw ValidationException::withMessages(['status' => "Only {$requiredStatus} sessions may perform this action."]);
            }
            $change($locked);

            return $locked->refresh();
        });
    }

    private function ownedOffering(User $instructor, int $offeringId, bool $lock = false): CourseOffering
    {
        $query = CourseOffering::query()->when(! $instructor->isAdministrator(), fn ($owned) => $owned->where('instructor_id', $instructor->user_id));
        if ($lock) {
            $query->lockForUpdate();
        }
        $offering = $query->find($offeringId);
        if (! $offering) {
            throw new AuthorizationException('You do not own this course offering.');
        }

        return $offering;
    }

    private function validateScheduleAndRoom(CourseOffering $offering, ?int $scheduleId, int $roomId): void
    {
        if (! $scheduleId) {
            return;
        }
        $schedule = Schedule::active()->where('offering_id', $offering->offering_id)->find($scheduleId);
        if (! $schedule) {
            throw ValidationException::withMessages(['schedule_id' => 'The schedule is inactive or does not belong to this offering.']);
        }
        if ($schedule->room_id !== $roomId) {
            throw ValidationException::withMessages(['room_id' => 'The room must match the selected schedule.']);
        }
    }

    private function ensureOfferingActive(CourseOffering $offering): void
    {
        if ($offering->status !== CourseOfferingStatus::Active) {
            throw ValidationException::withMessages(['course_offering_id' => 'Reactivate this course offering before creating or opening an attendance session.']);
        }
    }

    private function ensureNoOpenSession(CourseOffering $offering, ?int $exceptSessionId = null): void
    {
        $exists = AttendanceSession::where('course_offering_id', $offering->offering_id)
            ->where('status', 'open')
            ->when($exceptSessionId, fn ($query) => $query->whereKeyNot($exceptSessionId))
            ->lockForUpdate()->exists();
        if ($exists) {
            throw ValidationException::withMessages(['status' => 'This offering already has an open attendance session.']);
        }
    }
}
