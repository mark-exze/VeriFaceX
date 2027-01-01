<?php

namespace Tests\Feature;

use App\Models\AttendanceSession;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\EntryEvidence;
use App\Models\OccupancyLog;
use App\Services\Occupancy\OccupancySessionSummaryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MonitoringPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_is_bounded_per_session_and_latest_arrival_remains_authoritative(): void
    {
        $this->seed();
        $offering = CourseOffering::with('schedules')->firstOrFail();
        $schedule = $offering->schedules->firstOrFail();
        $camera = Camera::create(['room_id' => $schedule->room_id, 'camera_name' => 'Performance fixture', 'camera_type' => 'line_crossing', 'status' => 'Active']);
        $sessions = collect();
        foreach ([0, 1] as $day) {
            $session = AttendanceSession::create(['course_offering_id' => $offering->offering_id, 'schedule_id' => $schedule->schedule_id, 'room_id' => $schedule->room_id, 'opened_by' => $offering->instructor_id, 'session_date' => today()->subDays($day), 'opens_at' => now(), 'status' => 'closed']);
            $sessions->push($session);
            for ($i = 0; $i < 15; $i++) {
                $event = OccupancyLog::create(['session_id' => $session->session_id, 'camera_id' => $camera->camera_id, 'direction' => 'IN', 'enter_count' => 1, 'exit_count' => 0, 'resulting_occupancy' => $i + 1, 'observed_at' => now()->addSeconds($i)]);
            }
            EntryEvidence::create(['occupancy_log_id' => $event->id, 'status' => 'visual_only', 'capture_status' => 'body_only', 'face_count' => 0, 'snapshot_path' => 'database:encrypted', 'encrypted_snapshot' => str_repeat('private-image', 1000), 'captured_at' => now(), 'expires_at' => now()->addDay()]);
            OccupancyLog::create(['session_id' => $session->session_id, 'camera_id' => $camera->camera_id, 'direction' => 'OUT', 'enter_count' => 0, 'exit_count' => 1, 'resulting_occupancy' => 14, 'observed_at' => now()->subMinute()]);
        }
        $summaries = app(OccupancySessionSummaryService::class)->summarizeMany($sessions, 3);
        foreach ($summaries as $summary) {
            $this->assertCount(3, $summary['recent_events']);
            $this->assertSame(14, $summary['current_occupancy']);
            $this->assertSame(15, $summary['total_entries']);
            $this->assertSame(1, $summary['total_exits']);
            $evidence = $summary['recent_events']->first()->entryEvidence;
            $this->assertNotNull($evidence);
            $this->assertArrayNotHasKey('encrypted_snapshot', $evidence->getAttributes());
        }
    }
}
