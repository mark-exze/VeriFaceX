<?php

namespace App\Services\Attendance;

use App\Enums\CourseOfferingStatus;
use App\Enums\EnrollmentStatus;
use App\Models\AttendanceSession;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ScheduledAttendanceOccurrenceService
{
    /** @return array{status: string, session: AttendanceSession|null} */
    public function resolveForStudent(User $instructor, User $student, Room $room, ?CarbonImmutable $at = null): array
    {
        $at = $this->campusTime($at);
        $eligibleSchedules = $this->eligibleSchedules($instructor, $room, $at);
        $matches = $eligibleSchedules
            ->filter(fn (Schedule $schedule): bool => $schedule->offering->enrollments->contains(
                fn ($enrollment): bool => $enrollment->student_id === $student->user_id
                    && $enrollment->status->value === EnrollmentStatus::Active->value
                    && ($enrollment->schedule_id === null || $enrollment->schedule_id === $schedule->schedule_id)
            ));

        if ($eligibleSchedules->isNotEmpty() && $matches->isEmpty()) {
            return $this->resolveMatches($eligibleSchedules, $at);
        }

        return $this->resolveMatches($matches, $at);
    }

    /** @return array{status: string, session: AttendanceSession|null} */
    public function resolveForRoom(User $instructor, Room $room, ?CarbonImmutable $at = null): array
    {
        $at = $this->campusTime($at);

        return $this->resolveMatches($this->eligibleSchedules($instructor, $room, $at), $at);
    }

    /** @return array{status: string, session: AttendanceSession|null, schedule: Schedule|null} */
    public function resolveForRoomSystem(Room $room, ?CarbonImmutable $at = null): array
    {
        $at = $this->campusTime($at);
        $matches = $this->eligibleSchedulesForRoom($room, $at);

        if ($matches->isEmpty()) {
            return ['status' => 'no_eligible_class', 'session' => null, 'schedule' => null];
        }
        if ($matches->count() > 1) {
            return ['status' => 'ambiguous_schedule', 'session' => null, 'schedule' => null];
        }

        $schedule = $matches->first();
        $session = AttendanceSession::query()
            ->where('schedule_id', $schedule->schedule_id)
            ->whereDate('session_date', $at->toDateString())
            ->first();

        return ['status' => 'resolved', 'session' => $session, 'schedule' => $schedule];
    }

    public function occurrenceForSchedule(Schedule $schedule, CarbonImmutable $date): AttendanceSession
    {
        return DB::transaction(function () use ($schedule, $date): AttendanceSession {
            $locked = Schedule::with('offering')->lockForUpdate()->findOrFail($schedule->schedule_id);
            if (! $locked->isActive()) {
                throw ValidationException::withMessages(['schedule_id' => 'Inactive schedules cannot generate attendance sessions.']);
            }
            $sessionDate = $date->setTimezone($this->timezone())->toDateString();
            $existing = AttendanceSession::query()
                ->where('schedule_id', $locked->schedule_id)
                ->whereDate('session_date', $sessionDate)
                ->first();

            if ($existing) {
                return $this->synchronizeLifecycle($existing, $date);
            }

            [$windowStart, , $classEnd] = $this->bounds($locked, $date);

            return AttendanceSession::create([
                'course_offering_id' => $locked->offering_id,
                'schedule_id' => $locked->schedule_id,
                'room_id' => $locked->room_id,
                'opened_by' => $locked->offering->instructor_id,
                'session_date' => $sessionDate,
                'opens_at' => $windowStart,
                'closes_at' => $classEnd,
                'status' => $this->statusAt($windowStart, $classEnd, $date),
            ]);
        });
    }

    public function synchronizeLifecycle(AttendanceSession $session, ?CarbonImmutable $at = null): AttendanceSession
    {
        if (! $session->schedule_id || $session->status === 'cancelled') {
            return $session;
        }

        $at = $this->campusTime($at);
        [$windowStart, , $classEnd] = $this->bounds($session->schedule, $at->setDateFrom($session->session_date));
        $status = $this->statusAt($windowStart, $classEnd, $at);

        if ($session->status !== $status || ! $session->closes_at?->equalTo($classEnd)) {
            $session->update(['status' => $status, 'opens_at' => $windowStart, 'closes_at' => $classEnd]);
        }

        return $session->refresh();
    }

    public function attendanceStatusName(AttendanceSession $session, ?CarbonImmutable $at = null): string
    {
        if (! $session->schedule_id || ! $this->isScheduledOccurrence($session)) {
            return 'Present';
        }

        $at = $this->campusTime($at);
        [, $classStart] = $this->bounds($session->schedule, $at->setDateFrom($session->session_date));

        return $at->lessThanOrEqualTo($classStart->addMinutes((int) config('attendance.present_grace_minutes'))) ? 'Present' : 'Late';
    }

    public function isWithinOccurrenceWindow(AttendanceSession $session, ?CarbonImmutable $at = null): bool
    {
        if (! $session->schedule_id || ! $this->isScheduledOccurrence($session)) {
            return $session->status === 'open';
        }

        $at = $this->campusTime($at);
        [$windowStart, , $classEnd] = $this->bounds($session->schedule, $at->setDateFrom($session->session_date));

        return $at->betweenIncluded($windowStart, $classEnd);
    }

    private function isScheduledOccurrence(AttendanceSession $session): bool
    {
        $date = CarbonImmutable::parse($session->session_date->toDateString(), $this->timezone());
        [$windowStart, , $classEnd] = $this->bounds($session->schedule, $date);

        $storedStart = CarbonImmutable::parse($session->opens_at);
        $storedEnd = $session->closes_at ? CarbonImmutable::parse($session->closes_at) : null;

        return $storedStart->format('Y-m-d H:i') === $windowStart->format('Y-m-d H:i')
            && $storedEnd?->format('Y-m-d H:i') === $classEnd->format('Y-m-d H:i');
    }

    public function campusTime(?CarbonImmutable $at = null): CarbonImmutable
    {
        return ($at ?? CarbonImmutable::now($this->timezone()))->setTimezone($this->timezone());
    }

    private function eligibleSchedules(User $instructor, Room $room, CarbonImmutable $at): Collection
    {
        return $this->eligibleSchedulesForRoom($room, $at)
            ->filter(fn (Schedule $schedule): bool => $instructor->isAdministrator() || $schedule->offering->instructor_id === $instructor->user_id);
    }

    private function eligibleSchedulesForRoom(Room $room, CarbonImmutable $at): Collection
    {
        return Schedule::query()
            ->active()
            ->where('room_id', $room->room_id)
            ->where('day_of_week', $at->format('l'))
            ->whereHas('offering', fn ($query) => $query
                ->where('status', CourseOfferingStatus::Active->value))
            ->with(['offering.enrollments'])
            ->get()
            ->filter(function (Schedule $schedule) use ($at): bool {
                [$windowStart, , $classEnd] = $this->bounds($schedule, $at);

                return $at->betweenIncluded($windowStart, $classEnd);
            });
    }

    /** @return array{status: string, session: AttendanceSession|null} */
    private function resolveMatches(Collection $matches, CarbonImmutable $at): array
    {
        if ($matches->isEmpty()) {
            return ['status' => 'no_eligible_class', 'session' => null];
        }
        if ($matches->count() > 1) {
            return ['status' => 'ambiguous_schedule', 'session' => null];
        }

        return ['status' => 'resolved', 'session' => $this->occurrenceForSchedule($matches->first(), $at)];
    }

    /** @return array{CarbonImmutable, CarbonImmutable, CarbonImmutable} */
    private function bounds(Schedule $schedule, CarbonImmutable $date): array
    {
        $day = $date->setTimezone($this->timezone())->startOfDay();
        $start = $day->setTimeFromTimeString($schedule->start_time);
        $end = $day->setTimeFromTimeString($schedule->end_time);

        return [$start->subMinutes((int) config('attendance.early_check_in_minutes')), $start, $end];
    }

    private function statusAt(CarbonImmutable $windowStart, CarbonImmutable $classEnd, CarbonImmutable $at): string
    {
        if ($at->lessThan($windowStart)) {
            return 'scheduled';
        }

        return $at->greaterThan($classEnd) ? 'closed' : 'open';
    }

    private function timezone(): string
    {
        return (string) config('attendance.schedule_timezone', 'Asia/Manila');
    }
}
