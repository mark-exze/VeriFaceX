<?php

namespace Tests\Feature;

use App\Http\Controllers\SoftwareEvaluationController;
use App\Models\Role;
use App\Models\SoftwareEvaluation;
use App\Models\User;
use App\Services\Evaluation\StudyQuestionnaire;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StudyEvaluationTest extends TestCase
{
    use RefreshDatabase;

    private function actor(string $role): User
    {
        return User::create(['university_id' => 'STUDY-'.$role, 'first_name' => 'Synthetic', 'last_name' => $role,
            'email' => strtolower($role).'@example.test', 'password' => 'Synthetic-Test-Only-123!',
            'role_id' => Role::firstOrCreate(['role_name' => $role])->role_id, 'status' => 'Active']);
    }

    private function payload(): array
    {
        return ['instrument_version' => StudyQuestionnaire::VERSION,
            'ratings' => array_fill_keys(array_keys(StudyQuestionnaire::items()), '4'), 'comments' => 'Synthetic feedback'];
    }

    public function test_form_uses_only_the_four_selected_2023_characteristics_and_twelve_mapped_items(): void
    {
        $student = $this->actor('Student');
        $this->assertCount(4, StudyQuestionnaire::GROUPS);
        $this->assertCount(12, StudyQuestionnaire::items());
        $page = $this->actingAs($student)->get(route('student.dashboard'))->assertOk();
        $page->assertSee('ISO/IEC 25010:2023')->assertSee('Researcher-developed')->assertSee('Not observed')
            ->assertDontSee('demonstrates acceptable')->assertDontSee('name="maintainability"', false);
        foreach (StudyQuestionnaire::items() as $key => $item) {
            $page->assertSee('name="ratings['.$key.']"', false)->assertSee($item['text']);
        }
        if ($directory = getenv('STUDY_EVALUATION_FIXTURES')) {
            file_put_contents($directory.'/student.html', $page->getContent());
            file_put_contents($directory.'/instructor.html', $this->actingAs($this->actor('Instructor'))->get(route('instructor.dashboard'))->assertOk()->getContent());
        }
    }

    public function test_each_role_can_submit_exact_item_ratings_without_invented_legacy_scores(): void
    {
        foreach (['Student', 'Instructor', 'Administrator'] as $role) {
            $actor = $this->actor($role);
            $this->actingAs($actor)->postJson(route('evaluation.store'), $this->payload())->assertOk();
            $record = SoftwareEvaluation::where('user_id', $actor->getKey())->sole();
            $this->assertSame(StudyQuestionnaire::VERSION, $record->instrument_response['version']);
            $this->assertSame($role, $record->instrument_response['role']);
            $this->assertSame(array_fill_keys(array_keys(StudyQuestionnaire::items()), 4), $record->instrument_response['ratings']);
            $this->assertNull($record->functional_suitability);
            $this->assertNull($record->compatibility);
            $this->assertNull($record->usability);
            $this->postJson(route('evaluation.store'), [...$this->payload(), 'ratings' => array_fill_keys(array_keys(StudyQuestionnaire::items()), 1)])->assertOk();
            $this->assertEquals($record->getRawOriginal(), $record->fresh()->getRawOriginal());
            if (in_array($role, ['Student', 'Instructor'])) {
                $this->get(route(strtolower($role).'.dashboard'))->assertDontSee('id="studentEvaluationModal"', false);
            }
        }
    }

    public function test_invalid_missing_unknown_and_unobserved_only_ratings_are_rejected(): void
    {
        $this->actingAs($this->actor('Student'));
        foreach ([0, 6, 'bad', true, [], null] as $invalid) {
            $payload = $this->payload();
            $payload['ratings']['fs_completeness'] = $invalid;
            $this->postJson(route('evaluation.store'), $payload)->assertUnprocessable();
        }
        $payload = $this->payload();
        unset($payload['ratings']['fs_correctness']);
        $this->postJson(route('evaluation.store'), $payload)->assertUnprocessable();
        $this->postJson(route('evaluation.store'), [...$this->payload(), 'instrument_version' => 'unknown'])->assertUnprocessable();
        $payload = $this->payload();
        $payload['ratings']['made_up_item'] = 5;
        $this->postJson(route('evaluation.store'), $payload)->assertUnprocessable();
        $this->postJson(route('evaluation.store'), [...$this->payload(), 'ratings' => array_fill_keys(array_keys(StudyQuestionnaire::items()), 'na')])->assertUnprocessable();
        $this->assertDatabaseCount('software_evaluations', 0);
    }

    public function test_not_observed_is_excluded_and_characteristics_are_equally_weighted(): void
    {
        $payload = $this->payload();
        $payload['ratings']['fs_completeness'] = '1';
        $payload['ratings']['fs_correctness'] = 'na';
        $payload['ratings']['pe_time'] = 'na';
        $payload['ratings']['pe_resources'] = 'na';
        $this->actingAs($this->actor('Student'))->postJson(route('evaluation.store'), $payload)->assertOk();
        $record = SoftwareEvaluation::sole();
        $scores = StudyQuestionnaire::scores($record->instrument_response['ratings']);
        $this->assertSame(2.5, $scores['functional_suitability']);
        $this->assertNull($scores['performance_efficiency']);
        $this->assertSame(3.5, StudyQuestionnaire::overall($scores));
        $admin = $this->actor('Administrator');
        $page = $this->actingAs($admin)->get(route('admin.evaluations.index'))->assertOk();
        $page->assertViewHas('studySummary', fn ($summary) => $summary['responses'] === 1 && $summary['means']['functional_suitability'] === 2.5
            && $summary['counts']['performance_efficiency'] === 0 && $summary['overall'] === 3.5
            && $summary['items']['fs_completeness'] === ['count' => 1, 'mean' => 1]
            && $summary['items']['pe_time'] === ['count' => 0, 'mean' => null]);
        $page->assertSee('View results by study question')->assertSee('Revised evaluation responses')
            ->assertSee('class="evaluation-history"', false)->assertSee('PHT');
    }

    public function test_historical_answers_are_preserved_and_not_pooled_with_new_instrument(): void
    {
        $student = $this->actor('Student');
        $legacy = SoftwareEvaluation::create(['user_id' => $student->getKey(),
            ...array_fill_keys(array_keys(SoftwareEvaluationController::CHARACTERISTICS), 2), 'comments' => 'Historical answer']);
        $before = DB::table('software_evaluations')->where('evaluation_id', $legacy->getKey())->first();
        $this->actingAs($student)->postJson(route('evaluation.store'), $this->payload())->assertOk();
        $this->assertEquals($before, DB::table('software_evaluations')->where('evaluation_id', $legacy->getKey())->first());
        $this->actingAs($this->actor('Instructor'))->postJson(route('evaluation.store'), $this->payload())->assertOk();
        $page = $this->actingAs($this->actor('Administrator'))->get(route('admin.evaluations.index'))->assertOk()
            ->assertViewHas('summary', fn ($summary) => $summary->responses === 1)
            ->assertViewHas('studySummary', fn ($summary) => $summary['responses'] === 1 && $summary['overall'] === 4.0)
            ->assertSee('Historical generic evaluations')->assertSee('Historical answer');
        if ($directory = getenv('STUDY_EVALUATION_FIXTURES')) {
            file_put_contents($directory.'/results.html', $page->getContent());
        }
    }

    public function test_migration_pending_keeps_legacy_form_available_and_new_submission_fails_cleanly(): void
    {
        Schema::table('software_evaluations', fn ($table) => $table->dropColumn('instrument_response'));
        $this->actingAs($this->actor('Student'))->get(route('student.dashboard'))->assertOk()->assertSee('name="functional_suitability"', false);
        $this->postJson(route('evaluation.store'), $this->payload())->assertStatus(503);
    }
}
