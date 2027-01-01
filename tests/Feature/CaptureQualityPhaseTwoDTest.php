<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\BarcodeCredential;
use App\Models\CourseOffering;
use App\Models\FaceEmbedding;
use App\Models\Room;
use App\Models\User;
use App\Models\VerificationLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaptureQualityPhaseTwoDTest extends TestCase
{
    use RefreshDatabase;

    private User $administrator;

    private User $instructor;

    private User $student;

    private AttendanceSession $session;

    private string $barcode;

    private array $descriptor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->administrator = $this->userWithRole('Administrator');
        $this->instructor = $this->userWithRole('Instructor');
        $this->student = $this->userWithRole('Student');
        $offering = CourseOffering::where('instructor_id', $this->instructor->user_id)->firstOrFail();
        $this->session = AttendanceSession::create([
            'course_offering_id' => $offering->offering_id,
            'room_id' => Room::firstOrFail()->room_id,
            'opened_by' => $this->instructor->user_id,
            'session_date' => today(),
            'opens_at' => now(),
            'status' => 'open',
        ]);
        $this->barcode = BarcodeCredential::issueForUser($this->student)['token'];
        $this->descriptor = array_fill(0, 128, 0.01);
        foreach (range(1, 3) as $_) {
            FaceEmbedding::forceCreate([
                'user_id' => $this->student->user_id,
                'embedding_vector' => $this->descriptor,
                'model_version' => config('biometrics.phase_2a_model_version'),
            ]);
        }
    }

    public function test_client_quality_claims_are_prohibited_and_cannot_consume_or_change_pending_identity(): void
    {
        $pending = $this->actingAs($this->instructor)->postJson(route('api.attendance.barcode'), [
            'session_id' => $this->session->session_id,
            'barcode' => $this->barcode,
        ])->assertOk();
        $token = $pending->json('pending_token');

        $this->postJson(route('api.attendance.face-confirmation'), [
            'pending_token' => $token,
            'descriptor' => $this->descriptor,
            'mask_detected' => false,
            'hat_detected' => false,
            'obstructed' => false,
            'quality_passed' => true,
            'student_id' => $this->administrator->user_id,
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'mask_detected', 'hat_detected', 'obstructed', 'quality_passed', 'student_id',
        ]);

        $this->assertSame(0, AttendanceRecord::count());
        $this->assertSame(0, VerificationLog::count());

        $this->postJson(route('api.attendance.face-confirmation'), [
            'pending_token' => $token,
            'descriptor' => $this->descriptor,
        ])->assertCreated()->assertJsonPath('attendance.user_id', $this->student->user_id);
        $this->assertSame(1, AttendanceRecord::count());
        $this->assertSame(2, VerificationLog::count());
    }

    public function test_all_three_capture_pages_present_accurate_quality_guidance_without_biometrics(): void
    {
        $adminPage = $this->actingAs($this->administrator)->get(route('admin.face-enrollment'));
        $adminPage->assertOk()->assertSee('Local YOLO mask/headwear detection')->assertSee('liveness detection is not provided');

        $demoPage = $this->actingAs($this->instructor)->get(route('instructor.facial-verification'));
        $demoPage->assertOk()->assertSee('Local YOLO mask/headwear detection')->assertSee('does not provide liveness detection');

        $attendancePage = $this->actingAs(\App\Models\User::whereHas('role', fn ($query) => $query->where('role_name', 'Administrator'))->firstOrFail())->get(route('admin.teaching.attendance-sessions.monitor', $this->session));
        $attendancePage->assertOk()
            ->assertSee('up to five visible, unobstructed faces')
            ->assertSee('Liveness detection is not currently enabled');

        foreach ([$adminPage, $demoPage, $attendancePage] as $response) {
            $response->assertDontSee('embedding_vector')->assertDontSee('&quot;landmarks&quot;:', false)->assertDontSee((string) $this->descriptor[0]);
        }
    }

    public function test_capture_modules_share_one_quality_utility_and_expose_only_documented_thresholds(): void
    {
        $utilityPath = resource_path('js/biometrics/face-quality.js');
        $utility = file_get_contents($utilityPath);
        $this->assertStringContainsString('minimumDetectionScore: 0.75', $utility);
        $this->assertStringContainsString('minimumFaceWidthRatio: 0.22', $utility);
        $this->assertStringContainsString('stabilitySamples: 2', $utility);
        $this->assertStringContainsString('not semantic mask/hat classification', strtolower($utility));

        foreach (['facial-enrollment.js', 'facial-verification.js', 'attendance-multifactor.js'] as $module) {
            $source = file_get_contents(resource_path('js/'.$module));
            $this->assertStringContainsString("from './biometrics/face-quality'", $source, $module);
            $this->assertStringNotContainsString('mask_detected', $source, $module);
            $this->assertStringNotContainsString('hat_detected', $source, $module);
            $this->assertStringContainsString("from './biometrics/obstruction-detector'", $source, $module);
        }

        $model = public_path('models/obstruction-detection/verifacex-mask-headwear-yolov8n.onnx');
        $this->assertFileExists($model);
        $this->assertSame('3f440f5daab3ca512a18f3a8053d57822d4a9eefa56551191582389f6f1b8a0c', hash_file('sha256', $model));
    }

    public function test_enrollment_uses_a_guarded_automatic_capture_loop(): void
    {
        $source = file_get_contents(resource_path('js/facial-enrollment.js'));

        $this->assertStringContainsString('scheduleAutomaticCapture', $source);
        $this->assertStringContainsString('captureInProgress', $source);
        $this->assertStringContainsString('samples.length < TEMPLATE_COUNT', $source);
        $this->assertStringContainsString('Automatic capture is active', $source);
    }

    private function userWithRole(string $role): User
    {
        return User::whereHas('role', fn ($query) => $query->where('role_name', $role))->firstOrFail();
    }
}
