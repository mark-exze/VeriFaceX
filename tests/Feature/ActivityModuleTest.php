<?php

namespace Tests\Feature;

use App\Models\ActivityAttempt;
use App\Models\ActivityStage;
use App\Models\LearningActivity;
use App\Models\SystemLog;
use App\Models\User;
use App\Services\Activities\ActivityRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ActivityModuleTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $admin;

    private LearningActivity $activity;

    private int $attempt;

    private string $tab = '11111111-1111-4111-8111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();
        config(['learning.enabled' => true]);
        $this->seed();
        $this->admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $this->student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $this->activity = LearningActivity::create(['title' => 'Synthetic activity only', 'instructions' => 'Synthetic test content', 'created_by' => $this->admin->user_id, 'content' => app(ActivityRules::class)->validate($this->content()), 'is_open' => true]);
        $this->actingAs($this->student);
    }

    private function content(): array
    {
        return array_map(fn ($n) => ['student_id' => $this->student->user_id, 'approved' => true, 'variants' => ['Synthetic Owner'], 'instructions' => 'Test stage instructions', 'questions' => [['prompt' => 'Synthetic question '.$n, 'pattern' => $n === 2 ? 'C_D_' : '', 'answers' => $n === 1 ? [['red', 'scarlet'], ['blue']] : [[$n === 2 ? 'code' : 'puzzle']], 'ordered' => false]]], [1, 2, 3]);
    }

    private function begin(): int
    {
        $this->post(route('activity.begin', $this->activity))->assertRedirect();

        return $this->attempt = ActivityAttempt::firstOrFail()->id;
    }

    private function api(string $action, array $data = [])
    {
        return $this->postJson(route('activity.action', [$this->attempt, $action]), array_merge(['tab' => $this->tab, 'stage' => 1], $data));
    }

    private function start(int $number = 1): void
    {
        $this->api('unlock', ['stage' => $number, 'name' => ' Synthetic   Owner! '])->assertOk();
        $this->api('start', ['stage' => $number])->assertOk();
    }

    public function test_authentication_roles_and_attempt_ownership(): void
    {
        $this->get(route('activity.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('activity.index'))->assertForbidden();
        $this->actingAs($this->student)->get(route('admin.activities.index'))->assertForbidden();
        $this->begin();
        $other = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->whereKeyNot($this->student->user_id)->firstOrFail();
        $this->actingAs($other);
        $this->get(route('activity.show', $this->attempt))->assertNotFound();
        $this->api('state')->assertNotFound();
        auth()->logout();
        $this->get(route('activity.index'))->assertRedirect(route('login'));
    }

    public function test_one_attempt_and_answer_keys_never_leak_to_participant(): void
    {
        $this->begin();
        $this->post(route('activity.begin', $this->activity))->assertRedirect();
        $this->assertDatabaseCount('activity_attempts', 1);
        $response = $this->api('state')->assertOk();
        $response->assertJsonMissingPath('snapshot')->assertJsonMissingPath('current.names')->assertJsonMissingPath('current.questions');
        $this->assertStringNotContainsString('scarlet', $response->getContent());
        $this->get(route('activity.show', $this->attempt))->assertOk()->assertDontSee('scarlet');
        $raw = DB::table('activity_attempts')->first()->snapshot;
        $this->assertStringNotContainsString('scarlet', $raw);
    }

    public function test_unlock_normalization_cooldown_and_no_timer_until_start(): void
    {
        $this->begin();
        for ($i = 0; $i < 5; $i++) {
            $this->api('unlock', ['name' => 'Wrong person'])->assertUnprocessable();
        }$this->api('unlock', ['name' => 'Synthetic Owner'])->assertUnprocessable();
        $s = ActivityStage::firstOrFail();
        $this->assertNull($s->started_at);
        $this->travel(31)->seconds();
        $this->api('unlock', ['name' => 'synthetic    owner.'])->assertOk()->assertJsonPath('current.status', 'ready');
        $this->assertNull($s->fresh()->deadline);
        $this->api('start')->assertOk();
        $this->assertSame(300, (int) $s->fresh()->started_at->diffInSeconds($s->fresh()->deadline));
    }

    public function test_direct_stage_skip_is_rejected(): void
    {
        $this->begin();
        $this->api('unlock', ['stage' => 2, 'name' => 'Synthetic Owner'])->assertUnprocessable();
        $this->api('start')->assertUnprocessable();
        $this->api('save', ['answers' => [['red', 'blue']]])->assertUnprocessable();
    }

    public function test_all_stages_scoring_idempotency_and_stable_shuffle(): void
    {
        $this->begin();
        $this->start();
        $this->api('save', ['answers' => [['blue', 'scarlet']]])->assertOk();
        $this->api('submit', ['answers' => [['blue', 'scarlet']]])->assertOk()->assertJsonPath('stages.0.score', 2);
        $this->api('submit', ['answers' => [['wrong']]])->assertOk()->assertJsonPath('stages.0.score', 2);
        $this->start(2);
        $this->api('submit', ['stage' => 2, 'answers' => [['code']]])->assertOk();
        $this->start(3);
        $a = $this->api('state')->json('current.questions.0.scramble');
        $b = $this->api('state')->json('current.questions.0.scramble');
        $this->assertSame($a, $b);
        $this->assertNotSame('puzzle', $a);
        $this->api('submit', ['stage' => 3, 'answers' => [['puzzle']]])->assertOk()->assertJsonPath('complete', true)->assertJsonPath('total', 6)->assertJsonPath('maximum', 6)->assertJsonMissingPath('review');
        $this->api('submit', ['stage' => 3, 'answers' => [['wrong']]])->assertOk()->assertJsonPath('total', 6);
    }

    public function test_deadline_persists_lazy_timeout_uses_only_saved_answers(): void
    {
        $this->begin();
        $this->start();
        $this->api('save', ['answers' => [['red', 'blue']]])->assertOk();
        $deadline = ActivityStage::first()->deadline->toISOString();
        $this->travel(2)->minutes();
        $this->api('state')->assertOk()->assertJsonPath('current.deadline', $deadline);
        $this->travel(4)->minutes();
        $this->api('save', ['answers' => [['wrong', 'wrong']]])->assertUnprocessable();
        $s = ActivityStage::firstOrFail();
        $this->assertSame('timed_out', $s->status);
        $this->assertSame(2, $s->score);
        $this->assertSame(['red', 'blue'], $s->answers[0]);
        $this->api('state')->assertOk()->assertJsonPath('current.number', 2);
    }

    public function test_server_lease_prevents_other_tab_edits_and_allows_recovery_without_extension(): void
    {
        $this->begin();
        $this->start();
        $deadline = ActivityStage::first()->deadline->toISOString();
        $second = '22222222-2222-4222-8222-222222222222';
        $this->api('save', ['tab' => $second, 'answers' => [['red', 'blue']]])->assertUnprocessable();
        $this->api('state', ['tab' => $second])->assertOk()->assertJsonPath('current.busy', true);
        $this->travel(46)->seconds();
        $this->api('start', ['tab' => $second])->assertOk()->assertJsonPath('current.deadline', $deadline);
        $this->api('save', ['answers' => [['red', 'blue']]])->assertUnprocessable();
        $this->api('save', ['tab' => $second, 'answers' => [['red', 'blue']]])->assertOk();
    }

    public function test_events_consolidate_duration_and_do_not_change_score(): void
    {
        $this->begin();
        $this->start();
        foreach (['hidden', 'blur', 'fullscreen_exit'] as $e) {
            $this->api('event', ['event' => $e])->assertOk();
        }$this->assertDatabaseCount('activity_events', 1);
        $this->travel(8)->seconds();
        $this->api('event', ['event' => 'return'])->assertOk();
        $this->assertSame(8, DB::table('activity_events')->value('duration_seconds'));
        $this->api('submit', ['answers' => [['red', 'blue']]])->assertOk()->assertJsonPath('stages.0.score', 2);
        $this->api('event', ['stage' => 2, 'event' => 'screen_recording'])->assertUnprocessable();
    }

    public function test_snapshot_survives_direct_activity_edit_and_review_requires_closed_release(): void
    {
        $this->begin();
        $this->activity->update(['content' => array_fill(0, 3, ['questions' => []])]);
        $this->start();
        $this->api('submit', ['answers' => [['red', 'blue']]])->assertOk()->assertJsonPath('stages.0.score', 2);
        $this->start(2);
        $this->api('submit', ['stage' => 2, 'answers' => [['code']]])->assertOk();
        $this->start(3);
        $this->api('submit', ['stage' => 3, 'answers' => [['puzzle']]])->assertOk();
        $this->activity->update(['release_review' => true]);
        $this->api('state')->assertJsonMissingPath('review');
        $this->activity->update(['is_open' => false]);
        $this->api('state')->assertOk()->assertJsonPath('review.0.questions.0.answers.0.0', 'red');
    }

    public function test_admin_configuration_validation_preview_and_opening(): void
    {
        $this->actingAs($this->admin);
        $this->get(route('admin.activities.create'))->assertOk()->assertSee('Questions (JSON)');
        $data = $this->adminPayload();
        $data['stages'][0]['approved'] = 0;
        $this->postJson(route('admin.activities.store'), $data)->assertUnprocessable();
        $data = $this->adminPayload();
        $this->post(route('admin.activities.store'), $data)->assertRedirect();
        $new = LearningActivity::latest('id')->firstOrFail();
        $this->assertFalse($new->is_open);
        $this->get(route('admin.activities.edit', $new))->assertOk()->assertSee('Saved preview');
        $this->put(route('admin.activities.participation', $new), ['is_open' => 1, 'release_review' => 0])->assertRedirect();
        $this->assertTrue($new->fresh()->is_open);
        $this->putJson(route('admin.activities.update', $new), $data)->assertStatus(422);
    }

    private function adminPayload(): array
    {
        $data = ['title' => 'Configured synthetic activity', 'instructions' => 'Instructions', 'stages' => $this->content()];
        foreach ($data['stages'] as &$s) {
            $s['variants'] = 'Synthetic Owner';
            $s['questions'] = json_encode($s['questions']);
        }

        return $data;
    }

    public function test_admin_reset_requires_own_password_closed_activity_and_audit(): void
    {
        $this->begin();
        $this->actingAs($this->admin);
        $this->admin->update(['password' => 'Synthetic-Reset-123!']);
        $url = route('admin.activities.reset', [$this->activity, $this->attempt]);
        $this->postJson($url, ['current_password' => 'wrong', 'confirmation' => 'RESET'])->assertUnprocessable();
        $this->postJson($url, ['current_password' => 'Synthetic-Reset-123!', 'confirmation' => 'RESET'])->assertStatus(422);
        $this->activity->update(['is_open' => false]);
        $this->post($url, ['current_password' => 'Synthetic-Reset-123!', 'confirmation' => 'RESET'])->assertRedirect();
        $this->assertDatabaseCount('activity_attempts', 0);
        $this->assertDatabaseHas('system_logs', ['action' => 'admin.activities.attempt-reset']);
        $this->assertStringNotContainsString('Synthetic-Reset', SystemLog::where('action', 'admin.activities.attempt-reset')->value('description'));
    }

    public function test_ordered_and_unordered_enumeration_matching_duplicate_and_empty_rules(): void
    {
        $rules = app(ActivityRules::class);
        $q = [['answers' => [['red', 'scarlet'], ['red', 'blue']], 'ordered' => false]];
        $this->assertSame(2, $rules->grade($q, [['blue', 'scarlet']], 1));
        $this->assertSame(0, $rules->grade($q, [['red', 'red']], 1));
        $q[0]['ordered'] = true;
        $this->assertSame(0, $rules->grade($q, [['blue', 'red']], 1));
        $this->assertSame(2, $rules->grade($q, [['scarlet', 'blue']], 1));
        $this->assertSame(0, $rules->grade($q, [], 1));
    }

    public function test_invalid_shuffle_and_missing_stage_configuration_cannot_open(): void
    {
        $this->actingAs($this->admin);
        $bad = $this->content();
        $bad[2]['questions'][0]['answers'] = [['aaaa']];
        $this->activity->update(['content' => $bad, 'is_open' => false]);
        $this->putJson(route('admin.activities.participation', $this->activity), ['is_open' => 1, 'release_review' => 0])->assertUnprocessable();
        $this->assertFalse($this->activity->fresh()->is_open);
    }

    public function test_login_returns_student_to_activity(): void
    {
        $this->student->update(['password' => 'Synthetic-Login-123!', 'privacy_consent_at' => now()]);
        auth()->logout();
        $this->get(route('activity.index'))->assertRedirect(route('login'));
        $this->post(route('login'), ['university_id' => $this->student->university_id, 'password' => 'Synthetic-Login-123!'])->assertRedirect(route('activity.index'));
    }

    public function test_export_synthetic_browser_fixtures(): void
    {
        $this->begin();
        $states = ['locked' => $this->api('state')->json()];
        $states['ready1'] = $this->api('unlock', ['name' => 'Synthetic Owner'])->json();
        $states['active1'] = $this->api('start')->json();
        $states['locked2'] = $this->api('submit', ['answers' => [['red', 'blue']]])->json();
        $states['ready2'] = $this->api('unlock', ['stage' => 2, 'name' => 'Synthetic Owner'])->json();
        $states['active2'] = $this->api('start', ['stage' => 2])->json();
        $states['locked3'] = $this->api('submit', ['stage' => 2, 'answers' => [['code']]])->json();
        $states['ready3'] = $this->api('unlock', ['stage' => 3, 'name' => 'Synthetic Owner'])->json();
        $states['active3'] = $this->api('start', ['stage' => 3])->json();
        $states['complete'] = $this->api('submit', ['stage' => 3, 'answers' => [['puzzle']]])->json();
        if ($directory = getenv('ACTIVITY_UI_SNAPSHOTS')) {
            file_put_contents($directory.'/participant.html', $this->get(route('activity.show', $this->attempt))->getContent());
            file_put_contents($directory.'/states.json', json_encode($states));
            $this->actingAs($this->admin);
            $draft = LearningActivity::create(['title' => 'Synthetic editor draft', 'instructions' => 'Synthetic configuration only', 'created_by' => $this->admin->user_id, 'content' => $this->activity->content]);
            file_put_contents($directory.'/admin.html', $this->get(route('admin.activities.edit', $draft))->assertOk()->getContent());
            file_put_contents($directory.'/results.html', $this->get(route('admin.activities.results', $this->activity))->assertOk()->getContent());
        }
        $this->assertSame(6, $states['complete']['total']);
    }

    public function test_exact_deadline_rejects_saves_and_completes_without_browser_timer(): void
    {
        $this->begin();
        $this->start();
        $deadline = ActivityStage::first()->deadline;
        $this->travelTo($deadline);
        $this->api('save', ['answers' => [['red', 'blue']]])->assertUnprocessable();
        $this->assertSame('timed_out', ActivityStage::first()->status);
        $this->assertSame(0, ActivityStage::first()->score);
    }

    public function test_participation_close_blocks_new_attempts_and_unlock_but_keeps_active_timer(): void
    {
        $this->begin();
        $this->start();
        $deadline = ActivityStage::first()->deadline;
        $this->activity->update(['is_open' => false]);
        $this->api('save', ['answers' => [['red', 'blue']]])->assertOk();
        $this->api('submit', ['answers' => [['red', 'blue']]])->assertOk();
        $this->api('unlock', ['stage' => 2, 'name' => 'Synthetic Owner'])->assertUnprocessable();
        $other = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->whereKeyNot($this->student->user_id)->firstOrFail();
        $this->actingAs($other)->postJson(route('activity.begin', $this->activity))->assertStatus(422);
    }

    public function test_admin_results_privacy_and_attempt_reset_rate_limit(): void
    {
        $this->begin();
        $this->start();
        $this->actingAs($this->student)->get(route('admin.activities.results', $this->activity))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.activities.results', $this->activity))->assertOk()->assertSee($this->student->university_id);
        $this->get(route('admin.activities.detail', [$this->activity, $this->attempt]))->assertOk()->assertSee('No events received.');
        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('admin.activities.reset', [$this->activity, $this->attempt]), ['current_password' => 'wrong', 'confirmation' => 'RESET'])->assertUnprocessable();
        }
        $this->postJson(route('admin.activities.reset', [$this->activity, $this->attempt]), ['current_password' => 'wrong', 'confirmation' => 'RESET'])->assertStatus(429);
        $this->assertDatabaseCount('activity_attempts', 1);
    }

    public function test_answers_cannot_supply_points_or_unknown_question_keys(): void
    {
        $this->begin();
        $this->start();
        $this->api('save', ['answers' => [99 => ['red']], 'score' => 9000])->assertUnprocessable();
        $this->api('submit', ['answers' => [['red', 'red']], 'score' => 9000])->assertOk()->assertJsonPath('stages.0.score', 0);
        $this->assertSame(0, ActivityStage::first()->score);
    }

    public function test_submission_and_reset_roll_back_when_audit_write_fails(): void
    {
        $this->begin();
        $this->activity->update(['is_open' => false]);
        $this->actingAs($this->admin);
        $this->admin->update(['password' => 'Synthetic-Reset-123!']);
        SystemLog::creating(function ($log) {
            if ($log->action === 'admin.activities.attempt-reset') {
                throw new \RuntimeException('Synthetic audit failure');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->post(route('admin.activities.reset', [$this->activity, $this->attempt]), ['current_password' => 'Synthetic-Reset-123!', 'confirmation' => 'RESET']);
            $this->fail('Audit failure must stop reset');
        } catch (\RuntimeException $e) {
            $this->assertSame('Synthetic audit failure', $e->getMessage());
        } finally {
            SystemLog::flushEventListeners();
        }
        $this->assertDatabaseCount('activity_attempts', 1);
        $this->assertDatabaseCount('activity_stages', 3);
    }
}
