<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\CourseOffering;
use App\Models\Enrollment;
use App\Models\Schedule;
use App\Models\StudentNotification;
use App\Models\StudentPushSubscription;
use App\Models\User;
use App\Services\Students\StudentNotificationService;
use App\Services\Students\StudentPushService;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;
use Tests\TestCase;

class StudentNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->travelTo(now()->setDate(2026, 10, 20)->setTime(8, 0));
    }

    private function student(): User
    {
        return User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
    }

    private function note(User $user, string $key): StudentNotification
    {
        return StudentNotification::create(['user_id' => $user->user_id, 'event_key' => $key, 'kind' => 'late', 'title' => 'Late', 'body' => 'Recorded late', 'url' => '/student/attendance-history']);
    }

    public function test_feed_and_read_are_scoped_and_mark_all_preserves_new_notifications(): void
    {
        $this->getJson(route('student.notifications.feed'))->assertUnauthorized();
        $student = $this->student();
        $other = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->whereKeyNot($student->user_id)->firstOrFail();
        $mine = $this->note($student, 'mine');
        $theirs = $this->note($other, 'theirs');
        $this->actingAs($student)->getJson(route('student.notifications.feed'))->assertOk()->assertJsonPath('unread', 1)->assertJsonCount(1, 'items')->assertJsonPath('items.0.id', $mine->id);
        $this->postJson(route('student.notifications.read'), ['id' => $theirs->id])->assertNotFound();
        $new = $this->note($student, 'new');
        $this->postJson(route('student.notifications.read'), ['through_id' => $mine->id])->assertOk();
        $this->assertNotNull($mine->fresh()->read_at);
        $this->assertNull($new->fresh()->read_at);
        $this->assertNull($theirs->fresh()->read_at);
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $this->actingAs($admin)->getJson(route('student.notifications.feed'))->assertForbidden();
    }

    public function test_schedule_reminders_respect_assigned_schedule_and_are_deduplicated(): void
    {
        $student = $this->student();
        $offering = CourseOffering::where('status', 'active')->firstOrFail();
        $schedule = Schedule::where('offering_id', $offering->offering_id)->firstOrFail();
        Enrollment::where('student_id', $student->user_id)->delete();
        Enrollment::create(['offering_id' => $offering->offering_id, 'student_id' => $student->user_id, 'schedule_id' => $schedule->schedule_id, 'enrolled_at' => now(), 'status' => 'active']);
        $schedule->update(['day_of_week' => 'Tuesday', 'start_time' => '08:15:00', 'end_time' => '09:00:00', 'status' => 'Active']);
        $other = $schedule->replicate();
        $other->start_time = '08:10:00';
        $other->save();
        $service = app(StudentNotificationService::class);
        $service->sync($student);
        $service->sync($student);
        $this->assertSame(1, StudentNotification::where('user_id', $student->user_id)->where('kind', 'upcoming')->count());
        $this->assertStringContainsString('8:15 AM', StudentNotification::where('kind', 'upcoming')->first()->body);
        $schedule->update(['status' => 'Inactive']);
        StudentNotification::query()->delete();
        $service->sync($student);
        $this->assertSame(0, StudentNotification::where('kind', 'upcoming')->count());
    }

    public function test_recorded_status_changes_create_alerts_without_changing_attendance(): void
    {
        $student = $this->student();
        $schedule = Schedule::with('offering')->firstOrFail();
        $session = AttendanceSession::create(['course_offering_id' => $schedule->offering_id, 'schedule_id' => $schedule->schedule_id, 'room_id' => $schedule->room_id, 'opened_by' => $schedule->offering->instructor_id, 'session_date' => now()->toDateString(), 'opens_at' => now(), 'closes_at' => now()->addHour(), 'status' => 'closed']);
        $record = AttendanceRecord::create(['session_id' => $session->session_id, 'user_id' => $student->user_id, 'status_id' => AttendanceStatus::where('status_name', 'Late')->value('status_id'), 'attendance_method' => 'manual']);
        $service = app(StudentNotificationService::class);
        $service->sync($student);
        $service->sync($student);
        $this->assertSame(1, StudentNotification::where('kind', 'late')->count());
        $record->update(['status_id' => AttendanceStatus::where('status_name', 'Absent')->value('status_id')]);
        $service->sync($student);
        $this->assertSame(1, StudentNotification::where('kind', 'absent')->count());
        $this->assertSame(1, AttendanceRecord::where('session_id', $session->session_id)->count());
    }

    public function test_push_endpoints_reject_internal_urls_and_encrypt_subscription_secrets(): void
    {
        config(['student_notifications.public_key' => 'configured', 'student_notifications.private_key' => 'configured']);
        $student = $this->student();
        $this->actingAs($student);
        $payload = ['endpoint' => 'https://127.0.0.1/push', 'keys' => ['p256dh' => str_repeat('A', 87), 'auth' => str_repeat('B', 22)]];
        $this->postJson(route('student.notifications.push'), $payload)->assertUnprocessable();
        $payload['endpoint'] = 'https://fcm.googleapis.com/fcm/send/synthetic';
        $this->postJson(route('student.notifications.push'), $payload)->assertOk();
        $device = StudentPushSubscription::firstOrFail();
        $this->assertSame($payload['endpoint'], $device->endpoint);
        $this->assertNotSame($payload['endpoint'], $device->getRawOriginal('endpoint'));
        $this->deleteJson(route('student.notifications.push.delete'), ['endpoint' => $payload['endpoint']])->assertOk();
        $this->assertDatabaseCount('student_push_subscriptions', 0);
    }

    public function test_push_delivery_retries_transient_failures_and_removes_expired_devices(): void
    {
        config(['student_notifications.public_key' => 'configured', 'student_notifications.private_key' => 'configured']);
        $student = $this->student();
        $note = $this->note($student, 'push-test');
        StudentPushSubscription::create(['user_id' => $student->user_id, 'endpoint_hash' => hash('sha256', 'device'), 'endpoint' => 'https://fcm.googleapis.com/fcm/send/test', 'public_key' => 'test', 'auth_token' => 'test']);
        $request = new Request('POST', 'https://fcm.googleapis.com/fcm/send/test');
        $transport = \Mockery::mock(WebPush::class);
        $transport->shouldReceive('sendOneNotification')->once()->andReturn(new MessageSentReport($request, new Response(503), false));
        $transport->shouldReceive('sendOneNotification')->once()->andReturn(new MessageSentReport($request, new Response(410), false));
        $service = \Mockery::mock(StudentPushService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('transport')->andReturn($transport);
        $service->sendPending();
        $this->assertNull($note->fresh()->push_sent_at);
        $this->assertSame(1, $note->fresh()->push_attempts);
        $service->sendPending();
        $this->assertNotNull($note->fresh()->push_sent_at);
        $this->assertDatabaseCount('student_push_subscriptions', 0);
        $service->sendPending();
        $this->assertSame(2, $note->fresh()->push_attempts);
    }

    public function test_read_notifications_are_not_sent_to_phones(): void
    {
        config(['student_notifications.public_key' => 'configured', 'student_notifications.private_key' => 'configured']);
        $note = $this->note($this->student(), 'read');
        $note->update(['read_at' => now()]);
        $transport = \Mockery::mock(WebPush::class);
        $transport->shouldNotReceive('sendOneNotification');
        $service = \Mockery::mock(StudentPushService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('transport')->andReturn($transport);
        $service->sendPending();
        $this->assertSame(0, $note->fresh()->push_attempts);
    }
}
