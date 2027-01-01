<?php

namespace Tests\Feature;

use App\Http\Controllers\SoftwareEvaluationController;
use App\Http\Controllers\Student\PrivacyConsentController;
use App\Models\Role;
use App\Models\SoftwareEvaluation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SrcPanelRecommendationsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $roleName, string $email): User
    {
        $role = Role::firstOrCreate(['role_name' => $roleName]);

        return User::create([
            'university_id' => strtoupper(substr($roleName, 0, 3)).'-001',
            'email' => $email,
            'password' => Hash::make('password123'),
            'first_name' => 'Test',
            'last_name' => $roleName,
            'role_id' => $role->role_id,
            'status' => 'Active',
        ]);
    }

    public function test_admin_interface_uses_super_administrator_identity_and_consolidated_hubs(): void
    {
        $admin = $this->user('Administrator', 'admin@gmail.com');

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));
        $response->assertOk()
            ->assertSee('Super Administrator')
            ->assertSee('Academics')
            ->assertSee('Monitoring & Records')
            ->assertDontSee('Quick Actions')
            ->assertDontSee('My Profile');

        $this->get(route('admin.academics'))->assertOk()->assertSee('Year & Sections');
        $this->get(route('admin.operations'))->assertOk()->assertSee('Verification Activity');
        $this->assertFalse(Route::has('admin.profile'));
    }

    public function test_student_login_requires_explicit_versioned_privacy_consent(): void
    {
        $student = $this->user('Student', 'student@gmail.com');

        $this->post(route('login'), ['login' => $student->email, 'password' => 'password123'])
            ->assertRedirect(route('student.dashboard'));
        $this->get(route('student.dashboard'))->assertOk()->assertSee('Data Privacy and Biometric Consent', false);
        $this->get(route('student.consent.show'))->assertOk()
            ->assertSee('data-consent-confirm', false)
            ->assertSee('Please confirm each statement');
        $this->post(route('student.consent.store'), ['privacy_consent' => '1'])
            ->assertSessionHasErrors(['biometric_consent', 'monitoring_consent']);
        $this->assertNull($student->fresh()->privacy_consent_at);

        $this->post(route('student.consent.store'), [
            'privacy_consent' => '1',
            'biometric_consent' => '1',
            'monitoring_consent' => '1',
        ])->assertRedirect(route('student.face-enrollment.show'));

        $student->refresh();
        $this->assertNotNull($student->privacy_consent_at);
        $this->assertSame(PrivacyConsentController::VERSION, $student->privacy_consent_version);
    }

    public function test_every_role_can_submit_the_iso_iec_25010_instrument(): void
    {
        foreach (['Administrator', 'Instructor', 'Student'] as $index => $role) {
            $user = $this->user($role, strtolower($role)."{$index}@gmail.com");
            $payload = array_fill_keys([
                'functional_suitability', 'performance_efficiency', 'compatibility', 'usability',
                'reliability', 'security', 'maintainability', 'portability',
            ], 4);

            $response = $this->actingAs($user)->get(route('evaluation.show'));
            if (in_array($role, ['Student', 'Instructor'])) {
                $response->assertRedirect(route(strtolower($role).'.dashboard', ['evaluate' => 1]));
            } else {
                $response->assertOk()->assertSee('ISO/IEC 25010');
            }
            $this->post(route('evaluation.store'), [...$payload, 'comments' => 'Role-based evaluation response.'])
                ->assertRedirect();
            $this->assertDatabaseHas('software_evaluations', ['user_id' => $user->user_id, 'security' => 4]);
        }
    }

    public function test_student_evaluation_modal_submits_json_and_stops_after_completion(): void
    {
        $user = $this->user('Student', 'modal-student@gmail.com');
        $this->actingAs($user)->get(route('student.dashboard'))
            ->assertOk()->assertSee('id="studentEvaluationModal"', false)
            ->assertDontSee('href="'.route('evaluation.show').'"', false);
        $this->postJson(route('evaluation.store'), [])->assertUnprocessable();
        $this->assertDatabaseMissing('software_evaluations', ['user_id' => $user->user_id]);
        $payload = array_fill_keys(array_keys(SoftwareEvaluationController::CHARACTERISTICS), 4);
        $this->postJson(route('evaluation.store'), $payload)->assertOk()->assertJsonStructure(['message']);
        $this->get(route('student.dashboard'))->assertOk()->assertDontSee('id="studentEvaluationModal"', false);
        $this->get(route('student.schedule'))->assertOk()->assertDontSee('id="studentEvaluationModal"', false);
        $this->get(route('evaluation.show'))->assertRedirect(route('student.dashboard', ['evaluate' => 1]));
        $this->assertSame(1, SoftwareEvaluation::where('user_id', $user->user_id)->count());
    }

    public function test_instructor_modal_preserves_completed_record_and_logout_cleanup(): void
    {
        $user = $this->user('Instructor', 'modal-instructor@example.test');
        $response = $this->actingAs($user)->get(route('instructor.dashboard'))->assertOk()
            ->assertSee('id="studentEvaluationModal"', false)->assertSee('using the instructor portal')
            ->assertDontSee('href="'.route('evaluation.show').'"', false)
            ->assertSee('Instructor profile shortcuts')->assertSee('instructor-account-menu', false)->assertDontSee('id="profileDropdown"', false)
            ->assertSee('window.completeInstructorLogout()', false)->assertSee('verifacex:logout');
        if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
            file_put_contents($directory.'/instructor-evaluation.html', $response->getContent());
        }
        $this->postJson(route('evaluation.store'), [])->assertUnprocessable();
        $payload = array_fill_keys(array_keys(SoftwareEvaluationController::CHARACTERISTICS), 4);
        $this->postJson(route('evaluation.store'), $payload)->assertOk();
        $this->postJson(route('evaluation.store'), array_fill_keys(array_keys($payload), 1))->assertOk();
        $this->assertDatabaseHas('software_evaluations', ['user_id' => $user->user_id, 'security' => 4]);
        $this->assertSame(1, SoftwareEvaluation::where('user_id', $user->user_id)->count());
        $this->get(route('instructor.dashboard'))->assertOk()->assertDontSee('id="studentEvaluationModal"', false);
        $this->get(route('evaluation.show'))->assertRedirect(route('instructor.dashboard', ['evaluate' => 1]));
    }

    public function test_only_super_administrator_can_review_evaluation_scores_and_records(): void
    {
        $this->get(route('admin.evaluations.index'))->assertRedirect(route('login'));
        $student = $this->user('Student', 'results-student@gmail.com');
        $teacher = $this->user('Instructor', 'results-teacher@gmail.com');
        foreach ([$student, $teacher] as $user) {
            $this->actingAs($user)->get(route('admin.evaluations.index'))->assertForbidden();
        }
        $admin = $this->user('Administrator', 'results-admin@gmail.com');
        $this->actingAs($admin)->get(route('admin.evaluations.index'))->assertOk()
            ->assertSee('No evaluations have been submitted yet.')->assertViewHas('overall', null);
        foreach ([$student, $teacher] as $index => $user) {
            SoftwareEvaluation::create([
                'user_id' => $user->user_id,
                ...array_fill_keys(array_keys(SoftwareEvaluationController::CHARACTERISTICS), $index ? 4 : 2),
                'comments' => '<script>alert("unsafe")</script>',
            ]);
        }
        $response = $this->get(route('admin.evaluations.index'))->assertOk()
            ->assertViewHas('overall', 3.0)->assertViewHas('summary', fn ($summary) => $summary->responses === 2)
            ->assertSee($student->full_name)->assertSee($teacher->full_name)->assertSee('3.00 / 5')
            ->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert("unsafe")</script>', false);
        if ($directory = getenv('PORTAL_TABLE_SNAPSHOTS')) {
            file_put_contents($directory.'/admin-evaluations-populated.html', $response->getContent());
        }
    }

    public function test_schedules_distinguish_lecture_and_laboratory_meetings(): void
    {
        $this->assertTrue(Schema::hasColumn('schedules', 'schedule_type'));
    }
}
