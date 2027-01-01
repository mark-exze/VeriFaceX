<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\CourseOffering;
use App\Models\User;
use App\Services\Streaming\CameraSignaling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class CameraStreamingTest extends TestCase
{
    use RefreshDatabase;

    private function classroom(): AttendanceSession
    {
        $this->seed();
        URL::forceRootUrl('https://localhost');
        URL::forceScheme('https');
        config(['streaming.enabled' => true, 'cache.default' => 'array']);
        $offering = CourseOffering::with('schedules')->firstOrFail();
        $offering->update(['status' => 'active']);
        $schedule = $offering->schedules->firstOrFail();
        $schedule->update(['status' => 'Active']);

        return AttendanceSession::create([
            'course_offering_id' => $offering->getKey(), 'schedule_id' => $schedule->getKey(),
            'room_id' => $schedule->room_id, 'opened_by' => $offering->instructor_id,
            'session_date' => today(), 'opens_at' => now(), 'closes_at' => now()->addHour(), 'status' => 'open',
        ]);
    }

    private function signal(AttendanceSession $session, string $action, string $client, array $extra = [])
    {
        return $this->withCredentials()->withCookie(config('session.cookie'), app('session')->getId())->postJson(route('camera-stream.exchange', $session), ['action' => $action, 'client' => $client, ...$extra]);
    }

    private function sdp(): string
    {
        return "v=0\r\nm=video 9 UDP/TLS/RTP/SAVPF 96\r\na=recvonly\r\nm=video 9 UDP/TLS/RTP/SAVPF 96\r\na=recvonly\r\n";
    }

    public function test_stream_routes_require_authentication_active_role_and_independent_ownership(): void
    {
        $session = $this->classroom();
        $client = (string) Str::uuid();
        $this->get(route('camera-stream.show', $session))->assertRedirect(route('login'));
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $this->actingAs($student)->get(route('camera-stream.show', $session))->assertForbidden();
        $this->signal($session, 'config', $client)->assertForbidden();
        $owner = User::findOrFail($session->offering->instructor_id);
        $outsider = $owner->replicate();
        $outsider->university_id = 'STREAM-OTHER';
        $outsider->email = 'stream-other@example.test';
        $outsider->save();
        $this->actingAs($outsider)->get(route('camera-stream.show', $session))->assertForbidden();
        $this->signal($session, 'start', $client)->assertForbidden();
        $page = $this->actingAs($owner)->get(route('camera-stream.show', $session))->assertOk()
            ->assertSee('data-mode="viewer"', false)->assertDontSee('multiFactorAttendanceApp');
        if ($directory = getenv('CAMERA_STREAMING_FIXTURES')) {
            file_put_contents($directory.'/viewer.html', $page->getContent());
        }
        $owner->update(['status' => 'Inactive']);
        $this->signal($session, 'start', $client)->assertUnauthorized();
    }

    public function test_signaling_pairs_only_the_bound_publisher_and_viewer_and_stores_encrypted_sdp(): void
    {
        $session = $this->classroom();
        $this->actingAs(User::findOrFail($session->offering->instructor_id));
        $publisher = (string) Str::uuid();
        $viewer = (string) Str::uuid();
        $this->signal($session, 'join', $viewer, ['sdp' => $this->sdp()])->assertConflict();
        $this->signal($session, 'start', $publisher)->assertOk()->assertJsonPath('sharing', true);
        $this->signal($session, 'start', (string) Str::uuid())->assertConflict();
        $this->signal($session, 'join', $viewer, ['sdp' => $this->sdp()])->assertOk()->assertJsonPath('answer', null);
        $this->signal($session, 'publish', $publisher)->assertOk()->assertJsonPath('viewers.0.id', $viewer);
        $this->signal($session, 'answer', $viewer, ['viewer' => $viewer, 'sdp' => $this->sdp()])->assertForbidden();
        $this->signal($session, 'answer', $publisher, ['viewer' => $viewer, 'sdp' => $this->sdp()])->assertOk();
        $this->signal($session, 'watch', $viewer)->assertOk()->assertJsonPath('answer', $this->sdp());
        $this->signal($session, 'watch', (string) Str::uuid())->assertForbidden();
        $this->signal($session, 'stop', $viewer)->assertForbidden();
        $this->assertStringNotContainsString('m=video', Cache::get('camera-stream:'.$session->getKey()));
        $this->assertDatabaseHas('system_logs', ['action' => 'camera_stream.started']);
        $this->signal($session, 'stop', $publisher)->assertOk()->assertJsonPath('sharing', false);
        $this->signal($session, 'watch', $viewer)->assertConflict();
    }

    public function test_viewer_capacity_expiry_closed_sessions_and_revoked_ownership_fail_closed(): void
    {
        $session = $this->classroom();
        $this->actingAs(User::findOrFail($session->offering->instructor_id));
        $publisher = (string) Str::uuid();
        $this->signal($session, 'start', $publisher)->assertOk();
        for ($index = 0; $index < 3; $index++) {
            $this->signal($session, 'join', (string) Str::uuid(), ['sdp' => $this->sdp()])->assertOk();
        }
        $this->signal($session, 'join', (string) Str::uuid(), ['sdp' => $this->sdp()])->assertConflict();
        $this->travel(CameraSignaling::LEASE_SECONDS + 1)->seconds();
        $this->signal($session, 'publish', $publisher)->assertConflict();
        $this->signal($session, 'start', $publisher)->assertOk();
        $session->update(['status' => 'closed']);
        $this->signal($session, 'publish', $publisher)->assertConflict();
        $session->update(['status' => 'open']);
        $session->offering->update(['status' => 'inactive']);
        $this->signal($session, 'publish', $publisher)->assertForbidden();
    }

    public function test_admin_can_join_but_cannot_control_another_publishers_share_and_video_only_is_enforced(): void
    {
        $session = $this->classroom();
        $this->actingAs(User::findOrFail($session->offering->instructor_id));
        $publisher = (string) Str::uuid();
        $this->signal($session, 'start', $publisher)->assertOk();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $this->actingAs($admin);
        $this->get(route('camera-stream.show', $session))->assertOk();
        $this->signal($session, 'stop', $publisher)->assertForbidden();
        $viewer = (string) Str::uuid();
        $this->signal($session, 'join', $viewer, ['sdp' => $this->sdp()."m=audio 9 UDP/TLS/RTP/SAVPF 0\r\n"])->assertUnprocessable();
        $this->signal($session, 'join', $viewer, ['sdp' => str_repeat('x', 65537)])->assertUnprocessable();
        $this->signal($session, 'join', $viewer, ['sdp' => $this->sdp()])->assertOk();
        $this->signal($session, 'config', $viewer)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        config(['streaming.enabled' => false]);
        $this->signal($session, 'watch', $viewer)->assertNotFound();
    }

    public function test_turn_credentials_are_short_lived_and_never_reveal_the_shared_secret(): void
    {
        config(['streaming.stun_url' => 'stun:stun.example.test:3478', 'streaming.turn_url' => 'turns:turn.example.test:5349', 'streaming.turn_secret' => 'synthetic-test-only']);
        $servers = app(CameraSignaling::class)->iceServers();
        $this->assertCount(2, $servers);
        $this->assertSame(base64_encode(hash_hmac('sha1', $servers[1]['username'], 'synthetic-test-only', true)), $servers[1]['credential']);
        $this->assertStringNotContainsString('synthetic-test-only', json_encode($servers));
        $this->assertEqualsWithDelta(now()->timestamp + 600, (int) explode(':', $servers[1]['username'])[0], 2);
    }

    public function test_session_isolation_login_replay_and_http_transport_are_rejected(): void
    {
        $session = $this->classroom();
        $this->actingAs(User::findOrFail($session->offering->instructor_id));
        $publisher = (string) Str::uuid();
        $this->signal($session, 'start', $publisher)->assertOk();
        $other = $session->replicate();
        $other->session_date = today()->addDay();
        $other->save();
        $this->signal($other, 'publish', $publisher)->assertConflict();
        app('session')->regenerate();
        $this->signal($session, 'publish', $publisher)->assertForbidden();
        $this->postJson('http://unsecured.example.test/camera-streams/'.$session->getKey().'/exchange', [
            'client' => $publisher, 'action' => 'config',
        ])->assertForbidden();
    }
}
