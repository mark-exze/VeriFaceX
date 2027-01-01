<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\Device;
use App\Models\OccupancyLog;
use App\Models\Room;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminOperationalMonitorTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_snapshot_is_authorized_room_scoped_bounded_and_contains_only_safe_record_fields(): void
    {
        $this->seed();
        $this->freezeTime();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $teacher = User::whereHas('role', fn ($q) => $q->where('role_name', 'Instructor'))->firstOrFail();
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $room = Room::firstOrFail();
        Device::create(['room_id' => $room->room_id, 'device_name' => 'Synthetic A', 'status' => 'Active']);
        $camera = Camera::create(['room_id' => $room->room_id, 'camera_name' => 'Synthetic B', 'camera_type' => 'line_crossing', 'status' => 'Active']);
        $offering = CourseOffering::where('instructor_id', $teacher->user_id)->firstOrFail();
        $session = AttendanceSession::create(['course_offering_id' => $offering->offering_id, 'room_id' => $room->room_id, 'opened_by' => $teacher->user_id, 'session_date' => today(), 'opens_at' => now()->subHour(), 'status' => 'open']);
        $url = route('admin.live-monitoring.state', $room);
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($teacher)->getJson($url)->assertForbidden();
        $this->actingAs($student)->getJson($url)->assertForbidden();
        $this->actingAs($admin)->getJson($url)->assertOk()->assertJsonPath('metrics.occupancy', null)->assertJsonPath('comparison.status', 'No Data')->assertJsonPath('attention.status', 'no_data');
        $barcodeType = VerificationType::where('type_name', 'Barcode')->firstOrFail()->verification_type_id;
        foreach (range(1, 25) as $number) {
            VerificationLog::create(['session_id' => $session->session_id, 'user_id' => $student->user_id, 'verification_type_id' => $barcodeType, 'result' => $number === 1 ? 'rejected' : 'accepted', 'verified_at' => now()->subSeconds(60 + $number), 'metadata' => ['raw_barcode' => 'MUST-NOT-EXPOSE', 'descriptor' => [1, 2], 'source' => 'trusted_lab']]);
        }
        AttendanceRecord::create(['session_id' => $session->session_id, 'user_id' => $student->user_id, 'status_id' => AttendanceStatus::where('status_name', 'Late')->firstOrFail()->status_id, 'check_in_at' => now(), 'attendance_method' => 'multi_verification']);
        OccupancyLog::create(['session_id' => $session->session_id, 'camera_id' => $camera->camera_id, 'direction' => 'IN', 'enter_count' => 1, 'exit_count' => 0, 'resulting_occupancy' => 1, 'observed_at' => now()->subMinute()]);
        $result = $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'max-age=0, no-store, private')
            ->assertJsonPath('metrics.scans', 25)->assertJsonPath('metrics.rejected', 1)->assertJsonPath('metrics.verified', 1)
            ->assertJsonPath('metrics.recorded', 1)->assertJsonPath('metrics.late', 1)->assertJsonPath('metrics.occupancy', 1)->assertJsonPath('camera_b.direction', 'IN')
            ->assertJsonPath('camera_a.availability', 'Unknown — no camera heartbeat')->assertJsonPath('has_more', true)->assertJsonCount(20, 'events');
        $this->assertStringNotContainsString('MUST-NOT-EXPOSE', $result->getContent());
        $this->assertStringNotContainsString('descriptor', $result->getContent());
        $etag = $result->headers->get('ETag');
        $this->assertNotEmpty($etag);
        $this->getJson($url, ['If-None-Match' => $etag])->assertStatus(304)->assertContent('');
        $this->actingAs($teacher)->getJson($url, ['If-None-Match' => $etag])->assertForbidden();
        $this->actingAs($admin);
        $this->assertTrue(collect($result->json('events'))->contains(fn ($event) => $event['source'] === 'Camera B' && $event['student'] === null));
        if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
            file_put_contents($directory.'/monitoring-live-room.html', $this->get(route('admin.live-monitoring.show', $room))->getContent());
            file_put_contents($directory.'/live-state.json', $result->getContent());
        }
        $this->getJson($url.'?page=2')->assertOk()->assertJsonCount(7, 'events');
        $this->getJson($url.'?page=6')->assertUnprocessable();
        $other = Room::create(['room_name' => 'Other room', 'building_name' => 'Synthetic', 'status' => 'Active']);
        Device::create(['room_id' => $other->room_id, 'device_name' => 'Other A', 'status' => 'Active']);
        $this->getJson(route('admin.live-monitoring.state', $other))->assertOk()->assertJsonPath('metrics.scans', 0)->assertJsonPath('events', []);
        $session->update(['status' => 'closed']);
        $this->getJson($url, ['If-None-Match' => $etag])->assertOk()->assertJsonPath('comparison', null);
    }
}
