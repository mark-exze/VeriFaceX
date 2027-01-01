<?php

namespace App\Services\Students;

use App\Models\AttendanceRecord;
use App\Models\Schedule;
use App\Models\StudentNotification;
use App\Models\User;
use App\Services\StaffNotificationService;
use Illuminate\Support\Carbon;

class StudentNotificationService
{
    public function sync(User $user): void
    {
        if (in_array($user->role, ['Administrator', 'Instructor'], true)) {
            app(StaffNotificationService::class)->sync($user);

            return;
        }
        if ($user->role !== 'Student' || $user->status !== 'Active') {
            return;
        }
        $now = now();
        $records = AttendanceRecord::where('user_id', $user->user_id)
            ->where('updated_at', '>=', $now->copy()->subDays(7))
            ->with(['status', 'session.offering.course'])->orderBy('attendance_id')->get();
        foreach ($records as $record) {
            if (! $record->session || ! $record->status) {
                continue;
            }
            $status = $record->status->status_name;
            $course = $record->session->offering?->course?->course_code ?? 'Class';
            $key = 'attendance:'.$record->attendance_id.':'.$record->status_id.':'.$record->updated_at->getTimestamp();
            $this->record($user, $key, strtolower($status), 'Attendance recorded: '.$status,
                $course.' on '.$record->session->session_date->format('M j, Y').'. Your attendance was recorded as '.$status.'.',
                '/student/attendance-history', $record->updated_at->gte($now->copy()->subMinutes(5)));
        }
        // Match exactly the active offerings and schedule-specific enrollment rules used by My Schedule.
        $schedules = Schedule::active()->whereHas('offering', fn ($q) => $q->where('status', 'active')
            ->whereHas('enrollments', fn ($e) => $e->where('student_id', $user->user_id)->where('status', 'active')
                ->where(fn ($assigned) => $assigned->whereNull('schedule_id')->orWhereColumn('enrollments.schedule_id', 'schedules.schedule_id'))))
            ->with(['offering.course', 'room'])->get();
        foreach ([$now->copy()->startOfDay(), $now->copy()->addDay()->startOfDay()] as $day) {
            foreach ($schedules as $schedule) {
                if (strtolower($schedule->day_of_week) !== strtolower($day->format('l'))) {
                    continue;
                }
                $starts = Carbon::parse($day->toDateString().' '.$schedule->start_time, config('app.timezone'));
                if ($starts->lt($now) || $starts->gt($now->copy()->addMinutes(config('student_notifications.reminder_minutes')))) {
                    continue;
                }
                $this->record($user, 'schedule:'.$user->user_id.':'.$schedule->schedule_id.':'.$starts->format('YmdHi'),
                    'upcoming', 'Upcoming class: '.$schedule->offering->course->course_code,
                    $schedule->offering->course->course_title.' starts at '.$starts->format('g:i A').' in '.($schedule->room?->room_name ?? 'your assigned room').'.', '/student/schedule', true);
            }
        }
    }

    private function record(User $user, string $key, string $kind, string $title, string $body, string $url, bool $push): void
    {
        StudentNotification::firstOrCreate(['event_key' => $key], [
            'user_id' => $user->user_id, 'kind' => $kind, 'title' => $title, 'body' => $body, 'url' => $url,
            'push_sent_at' => $push ? null : now(),
        ]);
    }
}
