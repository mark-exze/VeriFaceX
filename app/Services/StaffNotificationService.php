<?php

namespace App\Services;

use App\Models\FaceReenrollmentRequest;
use App\Models\PasswordChangeRequest;
use App\Models\Schedule;
use App\Models\StudentNotification;
use App\Models\User;
use App\Models\VerificationLog;
use Illuminate\Support\Carbon;

class StaffNotificationService
{
    public function sync(User $user): void
    {
        if ($user->status !== 'Active' || ! in_array($user->role, ['Administrator', 'Instructor'], true)) {
            return;
        }
        $admin = $user->role === 'Administrator';
        if ($admin) {
            foreach ([PasswordChangeRequest::class => ['password-request', 'Password change request', '/admin/password-change-approvals'], FaceReenrollmentRequest::class => ['face-request', 'Face re-enrollment request', '/admin/face-reenrollment-requests']] as $model => [$kind, $title, $url]) {
                foreach ($model::where('status', 'pending')->select(['request_id', 'requested_at'])->cursor() as $request) {
                    $this->record($user, $kind.':'.$request->request_id, $kind, $title, 'A student request is awaiting administrator review.', $url, $request->requested_at);
                }
            }
        } else {
            $schedules = Schedule::active()->whereHas('offering', fn ($q) => $q->where('instructor_id', $user->user_id)->where('status', 'active'))->with(['offering.course', 'room'])->get();
            foreach ([today(), today()->addDay()] as $day) {
                foreach ($schedules as $schedule) {
                    $starts = Carbon::parse($day->toDateString().' '.$schedule->start_time, config('app.timezone'));
                    if (strtolower($schedule->day_of_week) !== strtolower($day->format('l')) || $starts->lt(now()) || $starts->gt(now()->addMinutes(config('student_notifications.reminder_minutes', 15)))) {
                        continue;
                    }
                    $this->record($user, 'schedule:'.$schedule->schedule_id.':'.$starts->format('YmdHi'), 'upcoming', 'Upcoming class: '.$schedule->offering->course->course_code, 'Starts at '.$starts->format('g:i A').' in '.($schedule->room?->room_name ?? 'your assigned room').'.', '/instructor/schedule', now());
                }
            }

        }
        $issues = VerificationLog::whereIn('result', ['rejected', 'error'])->where('verified_at', '>=', now()->subDays(7));
        if (! $admin) {
            $issues->whereHas('session.offering', fn ($q) => $q->where('instructor_id', $user->user_id));
        }
        // One alert per session/day avoids flooding the drawer for repeated camera attempts.
        $groups = $issues->selectRaw('session_id, DATE(verified_at) as event_day, MIN(verified_at) as first_at, MAX(verified_at) as latest_at, COUNT(*) as issue_count')->groupBy('session_id')->groupByRaw('DATE(verified_at)')->get();
        foreach ($groups as $group) {
            $url = $admin ? '/admin/verification-activity' : route('instructor.attendance-sessions.show', $group->session_id, false);
            $this->record($user, 'verification:'.($group->session_id ?? 'unassigned').':'.$group->event_day, 'verification', 'Verification needs review', $group->issue_count.' rejected or error verification attempts recorded on '.$group->event_day.'.', $url, Carbon::parse($group->latest_at));
        }
    }

    private function record(User $user, string $key, string $kind, string $title, string $body, string $url, Carbon $at): void
    {
        $notification = StudentNotification::firstOrCreate(['event_key' => 'staff:'.$user->user_id.':'.$key], ['user_id' => $user->user_id, 'kind' => $kind, 'title' => $title, 'body' => $body, 'url' => $url, 'push_sent_at' => $at->gte(now()->subMinutes(5)) ? null : now()]);
        if ($notification->body !== $body || $notification->url !== $url) {
            $notification->update(['body' => $body, 'url' => $url]);
        }
    }
}
