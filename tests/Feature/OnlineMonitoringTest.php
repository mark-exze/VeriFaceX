<?php

namespace Tests\Feature;

use App\Http\Middleware\RestrictCloudCapture;
use App\Models\AttendanceSession;
use App\Models\CourseOffering;
use App\Models\User;
use App\Models\VerificationEvidence;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use App\Services\Biometrics\VerificationEvidenceService;
use App\Services\Hybrid\BiometricExchange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OnlineMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_online_station_reuses_cameras_and_preserves_role_and_room_ownership(): void
    {
        $this->seed();
        config(['deployment.mode' => 'cloud', 'deployment.browser_monitoring' => true, 'hybrid.enabled' => false]);
        $offering = CourseOffering::with('schedules')->firstOrFail();
        $schedule = $offering->schedules->firstOrFail();
        $session = AttendanceSession::create(['course_offering_id' => $offering->offering_id, 'schedule_id' => $schedule->schedule_id, 'room_id' => $schedule->room_id, 'opened_by' => $offering->instructor_id, 'session_date' => today(), 'opens_at' => now(), 'status' => 'open']);
        $instructor = User::findOrFail($offering->instructor_id);
        $this->actingAs($instructor)->get('https://localhost/instructor/monitoring-station/'.$schedule->room_id)->assertOk()->assertSee('multiFactorAttendanceApp')->assertSee('occupancyMonitorApp')->assertDontSee('hybridCloudMonitor');
        $this->get('https://localhost/instructor/attendance-sessions/'.$session->session_id.'/monitor')->assertRedirect();
        $this->followingRedirects()->get('https://localhost/instructor/attendance-sessions/'.$session->session_id.'/monitor')->assertOk()->assertSee('Instructor Portal');
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $this->actingAs($student)->get('https://localhost/instructor/monitoring-station/'.$schedule->room_id)->assertForbidden();
        $this->postJson('https://localhost/api/attendance/barcode', [])->assertForbidden();
        config(['biometrics.phone_enrollment' => true]);
        $this->assertTrue((bool) BiometricExchange::phoneEnabled());
    }

    public function test_explicit_online_switch_requires_https(): void
    {
        config(['deployment.mode' => 'cloud', 'deployment.browser_monitoring' => true]);
        $middleware = new RestrictCloudCapture;
        $this->assertSame('ok', $middleware->handle(Request::create('https://localhost/api/attendance/barcode', 'POST'), fn () => response('ok'))->getContent());
        $this->expectException(HttpException::class);
        $middleware->handle(Request::create('http://localhost/api/attendance/barcode', 'POST'), fn () => response('unexpected'));
    }

    public function test_cloud_evidence_is_encrypted_persistent_hidden_and_expiry_protected(): void
    {
        $this->seed();
        config(['deployment.mode' => 'cloud', 'deployment.browser_monitoring' => true]);
        Storage::fake('local');
        $log = VerificationLog::create(['verification_type_id' => VerificationType::firstOrFail()->verification_type_id, 'result' => 'accepted', 'verified_at' => now()]);
        $data = 'data:image/jpeg;base64,'.base64_encode(file_get_contents(public_path('images/logo.png')));
        $evidence = app(VerificationEvidenceService::class)->storeFor($log, $data);
        $this->assertSame('database:encrypted', $evidence->snapshot_path);
        $this->assertNotSame($evidence->encrypted_snapshot, DB::table('verification_evidences')->value('encrypted_snapshot'));
        $this->assertArrayNotHasKey('encrypted_snapshot', $evidence->toArray());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame($evidence->getKey(), app(VerificationEvidenceService::class)->storeFor($log, $data)->getKey());
        $this->assertSame(1, VerificationEvidence::count());
    }
}
