<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\BarcodeCredential;
use App\Models\Camera;
use App\Models\CourseOffering;
use App\Models\Device;
use App\Models\Enrollment;
use App\Models\FaceEmbedding;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Models\VerificationLog;
use App\Services\Attendance\ScheduledAttendanceOccurrenceService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduleDrivenAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $instructor;

    private User $student;

    private CourseOffering $offering;

    private Room $room;

    private Schedule $schedule;

    private Device $device;

    private string $barcode;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->instructor = User::whereHas('role', fn ($query) => $query->where('role_name', 'Instructor'))->firstOrFail();
        $this->student = User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->firstOrFail();
        $this->offering = CourseOffering::where('instructor_id', $this->instructor->user_id)->firstOrFail();
        $this->offering->update(['status' => 'active']);
        $this->schedule = $this->offering->schedules()->firstOrFail();
        $this->room = $this->schedule->room;
        $this->schedule->update(['day_of_week' => 'Monday', 'start_time' => '08:00', 'end_time' => '09:30']);
        Enrollment::updateOrCreate(['offering_id' => $this->offering->offering_id, 'student_id' => $this->student->user_id], ['status' => 'active', 'enrolled_at' => now()]);
        $this->device = Device::create(['device_name' => 'Camera A Station', 'room_id' => $this->room->room_id, 'status' => 'Active']);
        $this->barcode = BarcodeCredential::issueForUser($this->student)['token'];
        foreach (range(1, 3) as $_) {
            FaceEmbedding::forceCreate(['user_id' => $this->student->user_id, 'embedding_vector' => array_fill(0, 128, 0.01), 'model_version' => config('biometrics.phase_2a_model_version')]);
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_occurrence_resolves_in_manila_window_and_assigns_present_then_late(): void
    {
        $service = app(ScheduledAttendanceOccurrenceService::class);
        $early = CarbonImmutable::parse('2026-08-17 07:45:00', 'Asia/Manila');
        $resolution = $service->resolveForStudent($this->instructor, $this->student, $this->room, $early);

        $this->assertSame('resolved', $resolution['status']);
        $this->assertSame('open', $resolution['session']->status);
        $this->assertSame('Present', $service->attendanceStatusName($resolution['session'], $early));
        $this->assertSame('Present', $service->attendanceStatusName($resolution['session'], $early->setTime(8, 10)));
        $this->assertSame('Late', $service->attendanceStatusName($resolution['session'], $early->setTime(8, 11)));
        $this->assertSame('no_eligible_class', $service->resolveForStudent($this->instructor, $this->student, $this->room, $early->setTime(9, 31))['status']);
    }

    public function test_station_records_near_end_late_attendance_and_reports_verified_guest_scan(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-17 09:20:00', 'Asia/Manila'));
        $response = $this->actingAs($this->instructor)->postJson(route('api.attendance.barcode'), ['device_id' => $this->device->device_id, 'barcode' => $this->barcode]);
        $response->assertOk()->assertJsonPath('result', 'face_required');
        $this->assertDatabaseCount('attendance_sessions', 1);
        $this->assertDatabaseCount('attendance_records', 0);

        $this->postJson(route('api.attendance.face-confirmation'), [
            'pending_token' => $response->json('pending_token'),
            'descriptor' => array_fill(0, 128, 0.01),
        ])->assertCreated()->assertJsonPath('attendance.status', 'Late');
        $record = AttendanceRecord::sole();
        $this->assertSame('09:20:00', $record->check_in_at->setTimezone('Asia/Manila')->format('H:i:s'));

        Enrollment::where('offering_id', $this->offering->offering_id)->where('student_id', $this->student->user_id)->update(['status' => 'dropped']);
        $guest = User::where('role_id', $this->student->role_id)->whereKeyNot($this->student->getKey())->firstOrFail();
        Enrollment::where('student_id', $guest->getKey())->delete();
        FaceEmbedding::forceCreate(['user_id' => $guest->getKey(), 'embedding_vector' => array_fill(0, 128, 0.01), 'model_version' => config('biometrics.phase_2a_model_version')]);
        $guestScan = $this->postJson(route('api.attendance.barcode'), [
            'device_id' => $this->device->device_id, 'barcode' => BarcodeCredential::issueForUser($guest)['token'],
        ])->assertOk()->assertJsonPath('result', 'face_required');
        $this->postJson(route('api.attendance.face-confirmation'), [
            'pending_token' => $guestScan->json('pending_token'),
            'descriptor' => array_fill(0, 128, 0.01),
        ])->assertCreated()->assertJsonPath('result', 'access_verified');
        $this->assertDatabaseCount('attendance_records', 1);
        $this->get(route('instructor.reports'))->assertOk()->assertSee('Not enrolled')->assertSee($guest->university_id);
        $this->assertDatabaseMissing('enrollments', [
            'offering_id' => $this->offering->offering_id,
            'student_id' => $this->student->user_id,
            'status' => 'active',
        ]);
    }

    public function test_off_schedule_barcode_and_face_are_logged_without_class_attendance(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-17 12:00:00', 'Asia/Manila'));

        $pending = $this->actingAs($this->instructor)->postJson(route('api.attendance.barcode'), [
            'device_id' => $this->device->device_id,
            'barcode' => $this->barcode,
        ])->assertOk()->assertJsonPath('result', 'face_required');

        $this->postJson(route('api.attendance.face-confirmation'), [
            'pending_token' => $pending->json('pending_token'),
            'descriptor' => array_fill(0, 128, 0.01),
        ])->assertCreated()
            ->assertJsonPath('result', 'access_verified')
            ->assertJsonMissingPath('attendance');

        $this->assertSame(0, AttendanceRecord::count());
        $this->assertSame(2, VerificationLog::whereNull('session_id')->where('user_id', $this->student->user_id)->where('result', 'accepted')->count());
    }

    public function test_ambiguous_student_schedule_is_never_guessed(): void
    {
        $other = CourseOffering::create(['course_id' => $this->offering->course_id, 'instructor_id' => $this->instructor->user_id, 'section_id' => null, 'semester' => 'Second Semester', 'academic_year' => '2026-2027', 'status' => 'active']);
        Schedule::create(['offering_id' => $other->offering_id, 'room_id' => $this->room->room_id, 'day_of_week' => 'Monday', 'start_time' => '08:30', 'end_time' => '10:00']);
        Enrollment::create(['offering_id' => $other->offering_id, 'student_id' => $this->student->user_id, 'status' => 'active']);

        $resolution = app(ScheduledAttendanceOccurrenceService::class)->resolveForStudent($this->instructor, $this->student, $this->room, CarbonImmutable::parse('2026-08-17 08:45', 'Asia/Manila'));
        $this->assertSame('ambiguous_schedule', $resolution['status']);
        $this->assertNull($resolution['session']);
    }

    public function test_same_student_can_have_distinct_occurrences_on_one_day(): void
    {
        $second = Schedule::create(['offering_id' => $this->offering->offering_id, 'room_id' => $this->room->room_id, 'day_of_week' => 'Monday', 'start_time' => '13:00', 'end_time' => '14:00']);
        $service = app(ScheduledAttendanceOccurrenceService::class);
        $firstSession = $service->occurrenceForSchedule($this->schedule, CarbonImmutable::parse('2026-08-17 08:00', 'Asia/Manila'));
        $secondSession = $service->occurrenceForSchedule($second, CarbonImmutable::parse('2026-08-17 13:00', 'Asia/Manila'));

        $this->assertNotSame($firstSession->session_id, $secondSession->session_id);
    }

    public function test_monitoring_station_is_room_scoped_and_instructor_only(): void
    {
        $route = route('instructor.monitoring-station.show', $this->room);
        $this->get($route)->assertRedirect(route('login'));
        $this->actingAs(User::whereHas('role', fn ($query) => $query->where('role_name', 'Student'))->firstOrFail())->get($route)->assertForbidden();
        $this->actingAs($this->instructor)->get($route)->assertOk()
            ->assertSee('Continuous Monitoring')
            ->assertSee('Barcode + Face Verification')
            ->assertSee('data-continuous-camera="true"', false)
            ->assertSee('data-camera-station-page', false)
            ->assertSee('data-login-url="'.route('login').'"', false)
            ->assertSee('data-monitoring-home-link', false)
            ->assertDontSee('data-monitoring-window-link', false)
            ->assertDontSee('target="verifacex-monitoring-station"', false)
            ->assertSee('Monitoring stays active while you use other instructor pages in this tab.')
            ->assertSee('data-monitoring-url="'.route('instructor.monitoring-station.show', $this->room).'"', false)
            ->assertSee('data-device-id="'.$this->device->device_id.'"', false)
            ->assertSee('Waiting for ID')
            ->assertSee('Development/recovery barcode fallback')
            ->assertDontSee('Identify Student')
            ->assertDontSee('Create Attendance Session');
    }

    public function test_monitoring_station_always_renders_two_direct_camera_panels_without_registered_hardware(): void
    {
        $this->device->delete();
        Camera::where('room_id', $this->room->room_id)->delete();

        $this->actingAs($this->instructor)->get(route('instructor.monitoring-station.show', $this->room))
            ->assertOk()
            ->assertSee('camera-panel camera-a-panel', false)
            ->assertSee('id="attendanceFaceVideo"', false)
            ->assertSee('<div id="attendanceVideoStage" class="video-stage"><video id="attendanceFaceVideo" autoplay muted playsinline></video><canvas id="attendanceOverlay" aria-hidden="true"></canvas></div>', false)
            ->assertSee('#attendanceVideoStage>#attendanceFaceVideo,#attendanceVideoStage>#attendanceOverlay,#occupancyVideoStage>#occupancyVideo,#occupancyVideoStage>#occupancyOverlay{position:absolute;inset:0;display:block;width:100%;height:100%', false)
            ->assertSee('Camera A Device')
            ->assertSee('camera-panel camera-b-panel', false)
            ->assertSee('id="occupancyVideo"', false)
            ->assertSee('Camera B Device')
            ->assertSee('id="occupancyCameraContext" hidden', false)
            ->assertDontSee('Occupancy source')
            ->assertDontSee('Anonymous counting')
            ->assertSee('id="cameraAAlert"', false)
            ->assertSee('id="occupancyEventBanner"', false)
            ->assertSee('id="currentOccupancy"', false)
            ->assertSee('id="occupancyEntries"', false)
            ->assertSee('id="occupancyExits"', false)
            ->assertSee('station-grid', false)
            ->assertSee('<div id="occupancyVideoStage" class="video-stage"><video id="occupancyVideo" autoplay muted playsinline></video><canvas id="occupancyOverlay"></canvas></div>', false)
            ->assertSee('#occupancyVideoStage>#occupancyVideo,#occupancyVideoStage>#occupancyOverlay{position:absolute;inset:0;display:block;width:100%;height:100%', false)
            ->assertDontSee('No active registered Camera A device exists')
            ->assertDontSee('No active registered Camera B exists');

        $this->assertDatabaseHas('cameras', [
            'room_id' => $this->room->room_id,
            'camera_name' => 'Browser Camera B',
            'camera_type' => 'line_crossing',
            'status' => 'Active',
        ]);
    }

    public function test_room_scoped_camera_a_scan_works_without_registered_device(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-17 12:00:00', 'Asia/Manila'));
        $this->device->delete();

        $this->actingAs($this->instructor)->postJson(route('api.attendance.barcode'), [
            'room_id' => $this->room->room_id,
            'barcode' => $this->barcode,
        ])->assertOk()->assertJsonPath('result', 'face_required');

        $otherRoom = Room::create(['room_name' => 'Unauthorized Room', 'building_name' => 'Other', 'status' => 'Active']);
        $this->postJson(route('api.attendance.barcode'), [
            'room_id' => $otherRoom->room_id,
            'barcode' => $this->barcode,
        ])->assertForbidden();
    }
}
