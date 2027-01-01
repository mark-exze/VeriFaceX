<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\Camera;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\OccupancyLog;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class PermanentDeletionRelationshipsTest extends TestCase
{
    use RefreshDatabase;

    public function test_instructor_deletion_covers_restrict_offerings_and_linked_sessions(): void
    {
        $this->seed();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $offering = CourseOffering::firstOrFail();
        $instructor = $offering->instructor;
        $session = AttendanceSession::create(['course_offering_id' => $offering->getKey(), 'room_id' => Room::firstOrFail()->getKey(), 'opened_by' => $instructor->getKey(), 'session_date' => today(), 'opens_at' => now(), 'status' => 'closed']);
        $this->actingAs($admin)->confirmedMutation('DELETE', route('admin.data.destroy', 'users'), ['record_ids' => [$instructor->getKey()]], true)->assertOk();
        $this->assertNull($instructor->fresh());
        $this->assertNull($offering->fresh());
        $this->assertNull($session->fresh());
        $this->assertNotNull($admin->fresh());
    }

    public function test_schedule_deletion_retains_sessions_and_clears_schedule_references(): void
    {
        $this->seed();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $schedule = Schedule::firstOrFail();
        $session = AttendanceSession::create(['course_offering_id' => $schedule->offering_id, 'schedule_id' => $schedule->getKey(), 'room_id' => $schedule->room_id, 'opened_by' => $admin->getKey(), 'session_date' => today(), 'opens_at' => now(), 'status' => 'closed']);
        $this->actingAs($admin)->confirmedMutation('DELETE', route('admin.data.destroy', 'schedules'), ['record_ids' => [$schedule->getKey()]], true)->assertOk();
        $this->assertNull($schedule->fresh());
        $this->assertNotNull($session->fresh());
        $this->assertNull($session->fresh()->schedule_id);
    }

    public function test_room_deletion_removes_restrict_dependents_but_keeps_other_rooms(): void
    {
        $this->seed();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $room = Room::firstOrFail();
        $keep = Room::create(['room_name' => 'Keep room', 'building_name' => 'Test', 'status' => 'Active']);
        $this->actingAs($admin)->confirmedMutation('DELETE', route('admin.data.destroy', 'rooms'), ['record_ids' => [$room->getKey()]], true)->assertOk();
        $this->assertNull($room->fresh());
        $this->assertNotNull($keep->fresh());
        $this->assertDatabaseMissing('schedules', ['room_id' => $room->getKey()]);
    }

    public function test_multi_record_selection_and_rate_limiting_and_fixture_export(): void
    {
        $this->seed();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $this->actingAs($admin);
        $course = Course::create(['course_code' => 'DELETEUI', 'course_title' => 'Synthetic course']);
        $url = route('admin.data.destroy', 'courses');
        $this->archiveForDeletion('courses', [$course->getKey()]);
        $preview = $this->postJson(route('safeguards.preview'), ['method' => 'DELETE', 'url' => $url, 'data' => ['record_ids' => [$course->getKey()]]])->assertOk()->json();
        if ($directory = getenv('PERMANENT_UI_SNAPSHOTS')) {
            file_put_contents($directory.'/permanent.html', $this->get(route('admin.data.index', ['type' => 'courses', 'search' => 'DELETEUI', 'availability' => 'archived']))->getContent());
            file_put_contents($directory.'/permanent.json', json_encode(['url' => $url, 'method' => 'DELETE', 'preview' => $preview]));
        }
        $data = ['record_ids' => [$course->getKey()], 'deletion_token' => $preview['token'], 'deletion_confirmation' => 'DELETE', 'current_password' => 'wrong'];
        for ($i = 0; $i < 5; $i++) {
            $this->deleteJson($url, $data)->assertUnprocessable();
        }
        $this->deleteJson($url, $data)->assertStatus(429);
        $this->assertNotNull($course->fresh());
        RateLimiter::clear('destructive-password:'.$admin->getKey());
        $other = Course::create(['course_code' => 'OTHERDELETE', 'course_title' => 'Synthetic other']);
        $this->confirmedMutation('DELETE', $url, ['record_ids' => [$course->getKey(), $other->getKey()]], true)->assertOk();
        $this->assertNull($course->fresh());
        $this->assertNull($other->fresh());
    }

    public function test_preview_does_not_label_deleted_occupancy_rows_as_retained_references(): void
    {
        $this->seed();
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $room = Room::firstOrFail();
        $camera = Camera::create(['room_id' => $room->getKey(), 'camera_name' => 'Synthetic camera', 'camera_type' => 'line_crossing', 'status' => 'Active']);
        $session = AttendanceSession::create(['course_offering_id' => CourseOffering::firstOrFail()->getKey(), 'room_id' => $room->getKey(), 'opened_by' => $admin->getKey(), 'session_date' => today(), 'opens_at' => now(), 'status' => 'closed']);
        $occupancy = OccupancyLog::create(['session_id' => $session->getKey(), 'camera_id' => $camera->getKey(), 'direction' => 'in', 'enter_count' => 1, 'exit_count' => 0, 'resulting_occupancy' => 1, 'observed_at' => now()]);
        $this->actingAs($admin);
        $this->archiveForDeletion('rooms', [$room->getKey()]);
        $preview = $this->postJson(route('safeguards.preview'), ['method' => 'DELETE', 'url' => route('admin.data.destroy', 'rooms'), 'data' => ['record_ids' => [$room->getKey()]]])->assertOk()->json('plan');
        $this->assertSame(1, $preview['related']['occupancy_logs']);
        $this->assertArrayNotHasKey('occupancy_logs references', $preview['related']);
        $this->confirmedMutation('DELETE', route('admin.data.destroy', 'rooms'), ['record_ids' => [$room->getKey()]], true)->assertOk();
        $this->assertNull($occupancy->fresh());
    }
}
