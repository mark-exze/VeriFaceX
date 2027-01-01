<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\PasswordChangeRequest;
use App\Models\Schedule;
use App\Models\StudentNotification;
use App\Models\User;
use App\Services\StaffNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrators_receive_pending_requests_once_and_cannot_read_another_users_notification(): void
    {
        $this->seed();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        PasswordChangeRequest::create(['student_id' => $student->user_id, 'status' => 'pending', 'requested_at' => now()]);
        $this->actingAs($admin)->getJson(route('admin.notifications.feed'))->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('items.0.kind', 'password-request');
        $this->getJson(route('admin.notifications.feed'))->assertJsonPath('unread', 1);
        $other = StudentNotification::create(['user_id' => $student->user_id, 'event_key' => 'other', 'kind' => 'late', 'title' => 'Private', 'body' => 'Private', 'url' => '/student/dashboard']);
        $this->postJson(route('admin.notifications.read'), ['id' => $other->id])->assertNotFound();
        $mine = StudentNotification::where('user_id', $admin->user_id)->firstOrFail();
        $this->postJson(route('admin.notifications.read'), ['id' => $mine->id])->assertOk();
        $this->getJson(route('admin.notifications.feed'))->assertJsonPath('unread', 0);
        $this->actingAs($student)->getJson(route('admin.notifications.feed'))->assertForbidden();
    }

    public function test_instructor_feed_is_private(): void
    {
        $this->seed();
        $instructor = User::whereHas('role', fn ($q) => $q->where('role_name', 'Instructor'))->firstOrFail();
        $this->actingAs($instructor)->getJson(route('instructor.notifications.feed'))->assertOk();
        $this->getJson(route('admin.notifications.feed'))->assertForbidden();
        $this->getJson(route('student.notifications.feed'))->assertForbidden();
        $this->assertTrue(StudentNotification::where('user_id', '<>', $instructor->user_id)->doesntExist());
    }

    public function test_instructor_reminders_are_owned_and_routine_sessions_are_suppressed(): void
    {
        $this->seed();
        $this->travelTo(now()->setDate(2026, 10, 20)->setTime(8, 0));
        $schedule = Schedule::with('offering')->firstOrFail();
        $owner = User::findOrFail($schedule->offering->instructor_id);
        $schedule->update(['day_of_week' => 'Tuesday', 'start_time' => '08:15:00', 'end_time' => '09:00:00', 'status' => 'Active']);
        AttendanceSession::create(['course_offering_id' => $schedule->offering_id, 'schedule_id' => $schedule->schedule_id, 'room_id' => $schedule->room_id, 'opened_by' => $owner->user_id, 'session_date' => today(), 'opens_at' => now(), 'status' => 'open']);
        $service = app(StaffNotificationService::class);
        $service->sync($owner);
        $service->sync($owner);
        $this->assertSame(0, StudentNotification::where('user_id', $owner->user_id)->where('kind', 'session')->count());
        StudentNotification::create(['user_id' => $owner->user_id, 'event_key' => 'legacy-session', 'kind' => 'session', 'title' => 'Attendance session updated', 'body' => 'Routine update', 'url' => '/instructor/dashboard']);
        $this->actingAs($owner)->getJson(route('instructor.notifications.feed'))
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('items.0.kind', 'upcoming');
        $this->assertTrue(StudentNotification::where('user_id', $owner->user_id)->where('kind', 'upcoming')->exists());
        $other = User::factory()->create(['role_id' => $owner->role_id, 'status' => 'Active']);
        $service->sync($other);
        $this->assertFalse(StudentNotification::where('user_id', $other->user_id)->exists());
        StudentNotification::where('user_id', $owner->user_id)->delete();
        $owner->update(['status' => 'Inactive']);
        $service->sync($owner);
        $this->assertFalse(StudentNotification::where('user_id', $owner->user_id)->exists());
    }
}
