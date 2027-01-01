<?php

namespace App\Services\Activities;

use App\Models\ActivityAttempt;
use App\Models\ActivityStage;
use App\Models\LearningActivity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ActivityEngine
{
    public function __construct(private ActivityRules $rules) {}

    public function begin(User $user, int $activityId): ActivityAttempt
    {
        return DB::transaction(function () use ($user, $activityId) {
            $activity = LearningActivity::lockForUpdate()->findOrFail($activityId);
            $existing = $activity->attempts()->where('user_id', $user->user_id)->first();
            if ($existing) {
                return $existing;
            }
            abort_unless($activity->is_open, 422, 'Participation is closed.');
            $snapshot = $this->rules->validate($activity->content);
            $attempt = ActivityAttempt::create(['activity_id' => $activity->id, 'user_id' => $user->user_id, 'snapshot' => $snapshot]);
            foreach ([1, 2, 3] as $n) {
                ActivityStage::create(['attempt_id' => $attempt->id, 'number' => $n]);
            }

            return $attempt;
        });
    }

    public function run(User $user, int $id, string $action, array $input): array
    {
        return DB::transaction(function () use ($user, $id, $action, $input) {
            $a = ActivityAttempt::where('user_id', $user->user_id)->lockForUpdate()->findOrFail($id);
            $stages = $a->stages()->lockForUpdate()->get();
            foreach ($stages as $stage) {
                $this->expire($a, $stage);
            }
            $current = $stages->first(fn ($s) => ! in_array($s->status, ['submitted', 'timed_out'], true));
            if (! $current) {
                if (! $a->completed_at) {
                    $a->update(['completed_at' => now()]);
                }

                return [...$this->present($a, $stages, null, $input['tab'] ?? ''), ...($action === 'save' ? ['error' => 'This stage is locked or its time has expired.'] : [])];
            }
            $n = $current->number;
            $config = $a->snapshot[$n - 1];
            $error = null;
            if ($action === 'submit' && $stages->contains(fn ($old) => $old->number === (int) ($input['stage'] ?? 0) && in_array($old->status, ['submitted', 'timed_out'], true))) {
                return $this->present($a, $stages, $current, $input['tab'] ?? '');
            }
            if ($action !== 'state' && (int) ($input['stage'] ?? 0) !== $n) {
                $error = 'Finish the previous stage before continuing.';
            } elseif ($action === 'unlock') {
                if (! $a->activity->is_open) {
                    $error = 'Participation is closed.';
                } elseif ($current->status !== 'locked') {
                } // Repeated unlock never resets stage state.
                elseif ($current->cooldown_until?->isFuture()) {
                    $error = 'Please wait before trying again.';
                } elseif (! in_array(ActivityRules::normalize($input['name']), $config['names'], true)) {
                    $fail = $current->unlock_failures + 1;
                    $current->update(['unlock_failures' => $fail, 'cooldown_until' => $fail % 5 === 0 ? now()->addSeconds(30) : null]);
                    $error = 'Incorrect answer. Please try again.';
                } else {
                    $current->update(['status' => 'ready', 'unlock_failures' => 0, 'cooldown_until' => null]);
                }
            } elseif ($action === 'start') {
                if (! $a->activity->is_open && $current->status === 'ready') {
                    $error = 'Participation is closed.';
                } elseif ($current->status !== 'ready' && $current->status !== 'active') {
                    $error = 'Identify the student before starting.';
                } elseif (! $this->lease($current, $input['tab'])) {
                    $error = 'Another tab controls this stage. Close it and wait up to 45 seconds to recover.';
                } elseif ($current->status === 'ready') {
                    $scrambles = [];
                    if ($n === 3) {
                        foreach ($config['questions'] as $i => $q) {
                            $scrambles[$i] = $this->rules->scramble($q['answers'][0][0], $q['answers'][0]);
                        }
                    }
                    $current->update(['status' => 'active', 'started_at' => now(), 'deadline' => now()->addMinutes(5), 'scrambles' => $scrambles]);
                }
            } elseif (in_array($action, ['save', 'submit', 'heartbeat', 'event'], true)) {
                if ($current->status !== 'active') {
                    // A retry of a finalized stage returns its saved result, without mutation.
                    $old = $stages->firstWhere('number', (int) ($input['stage'] ?? 0));
                    if (! ($action === 'submit' && $old && in_array($old->status, ['submitted', 'timed_out'], true))) {
                        $error = 'This stage is locked or its time has expired.';
                    }
                } elseif (! $this->lease($current, $input['tab'])) {
                    $error = 'Another tab controls this stage. Close it and wait up to 45 seconds to recover.';
                } elseif (in_array($action, ['save', 'submit'], true)) {
                    $answers = $input['answers'] ?? [];
                    foreach ($answers as $i => $slots) {
                        if (! ctype_digit((string) $i) || ! isset($config['questions'][$i]) || count($slots) > count($config['questions'][$i]['answers'])) {
                            $error = 'Invalid answer slots.';
                            break;
                        }
                    }
                    if (! $error) {
                        $current->update(['answers' => $answers]);
                        if ($action === 'submit') {
                            $this->finish($a, $current, 'submitted');
                        }
                    }
                } elseif ($action === 'event') {
                    $this->event($current, $input['event']);
                }
            }
            if (! $stages->contains(fn ($s) => ! in_array($s->status, ['submitted', 'timed_out'], true))) {
                $a->update(['completed_at' => now()]);
            }
            $next = $stages->first(fn ($s) => ! in_array($s->status, ['submitted', 'timed_out'], true));

            return [...$this->present($a, $stages, $next, $input['tab'] ?? ''), 'error' => $error];
        });
    }

    private function lease(ActivityStage $stage, string $tab): bool
    {
        $hash = hash('sha256', $tab);
        if ($stage->lease_until?->isFuture() && ! hash_equals((string) $stage->lease_hash, $hash)) {
            return false;
        }
        $stage->update(['lease_hash' => $hash, 'lease_until' => now()->addSeconds(45)]);

        return true;
    }

    public function expire(ActivityAttempt $a, ActivityStage $stage): void
    {
        if ($stage->status === 'active' && $stage->deadline->lessThanOrEqualTo(now())) {
            $this->finish($a, $stage, 'timed_out');
        }
    }

    private function finish(ActivityAttempt $a, ActivityStage $stage, string $status): void
    {
        $stage->update(['score' => $this->rules->grade($a->snapshot[$stage->number - 1]['questions'], $stage->answers ?? [], $stage->number), 'status' => $status, 'finished_at' => $status === 'timed_out' ? $stage->deadline : now(), 'lease_hash' => null, 'lease_until' => null]);
        $this->event($stage, 'return');
    }

    private function event(ActivityStage $s, string $type): void
    {
        $open = $s->events()->whereNull('returned_at')->lockForUpdate()->first();
        if ($type === 'return') {
            if ($open) {
                $open->update(['returned_at' => now(), 'duration_seconds' => max(0, (int) $open->received_at->diffInSeconds(now()))]);
            }
        } elseif (! $open && $s->events()->count() < 500) {
            $s->events()->create(['type' => $type, 'received_at' => now()]);
        }
    }

    private function present(ActivityAttempt $a, $stages, ?ActivityStage $s, string $tab): array
    {
        $activity = $a->activity;
        $result = ['attempt_id' => $a->id, 'server_time' => now()->toISOString(), 'open' => $activity->is_open, 'stages' => $stages->map(fn ($x) => ['number' => $x->number, 'name' => ActivityRules::NAMES[$x->number], 'status' => $x->status, 'score' => $x->score, 'maximum' => count($a->snapshot[$x->number - 1]['questions']) * 2, 'started_at' => $x->started_at?->toISOString(), 'finished_at' => $x->finished_at?->toISOString()])->all(), 'complete' => $s === null, 'total' => $stages->sum('score'), 'maximum' => collect($a->snapshot)->sum(fn ($x) => count($x['questions']) * 2), 'interruptions' => $stages->sum(fn ($x) => $x->events()->count())];
        if (! $s) {
            if (! $activity->is_open && $activity->release_review) {
                $result['review'] = array_map(fn ($stage) => ['questions' => $stage['questions']], $a->snapshot);
            }

            return $result;
        }
        $c = $a->snapshot[$s->number - 1];
        $busy = $s->lease_until?->isFuture() && ! hash_equals((string) $s->lease_hash, hash('sha256', $tab));
        $result['current'] = ['number' => $s->number, 'status' => $s->status, 'student_id_number' => $s->status === 'locked' ? $c['university_id'] : null, 'instructions' => $s->status !== 'locked' ? $c['instructions'] : null, 'deadline' => $s->deadline?->toISOString(), 'busy' => (bool) $busy, 'cooldown_until' => $s->cooldown_until?->toISOString()];
        if ($s->status === 'active') {
            $result['current']['answers'] = $s->answers ?? [];
            $result['current']['questions'] = collect($c['questions'])->map(fn ($q, $i) => ['prompt' => $q['prompt'], 'pattern' => $s->number === 2 ? $q['pattern'] : null, 'scramble' => $s->number === 3 ? ($s->scrambles[$i] ?? null) : null, 'slots' => count($q['answers']), 'ordered' => $q['ordered']])->all();
        }

        return $result;
    }
}
