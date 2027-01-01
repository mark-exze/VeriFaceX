<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityAttempt;
use App\Models\LearningActivity;
use App\Models\SystemLog;
use App\Models\User;
use App\Services\Activities\ActivityEngine;
use App\Services\Activities\ActivityRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ActivityAdminController extends Controller
{
    public function index()
    {
        $ready = Schema::hasTable('learning_activities');
        $activities = $ready ? LearningActivity::withCount('attempts')->latest()->paginate(\App\Support\PageSize::resolve(20)) : null;

        return view('admin.activities.index', compact('activities', 'ready'));
    }

    public function create()
    {
        return $this->editor(new LearningActivity);
    }

    public function edit(LearningActivity $activity)
    {
        return $this->editor($activity);
    }

    private function editor(LearningActivity $activity)
    {
        $students = User::where('status', 'Active')->whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->orderBy('last_name')->get(['user_id', 'university_id', 'first_name', 'middle_name', 'last_name']);

        return view('admin.activities.edit', compact('activity', 'students'));
    }

    public function store(Request $r, ActivityRules $rules)
    {
        $activity = new LearningActivity;

        return $this->save($r, $activity, $rules);
    }

    public function update(Request $r, LearningActivity $activity, ActivityRules $rules)
    {
        return $this->save($r, $activity, $rules);
    }

    private function save(Request $r, LearningActivity $activity, ActivityRules $rules)
    {
        $data = $r->validate(['title' => 'required|string|max:150', 'instructions' => 'required|string|max:5000', 'stages' => 'required|array|size:3', 'stages.*.student_id' => 'required|integer', 'stages.*.approved' => 'accepted', 'stages.*.variants' => 'nullable|string|max:2000', 'stages.*.instructions' => 'required|string|max:2000', 'stages.*.questions' => 'required|json|max:60000']);
        $content = [];
        foreach ($data['stages'] as $stage) {
            $stage['variants'] = array_values(array_filter(array_map('trim', explode("\n", $stage['variants'] ?? ''))));
            $stage['questions'] = json_decode($stage['questions'], true, flags: JSON_THROW_ON_ERROR);
            $content[] = $stage;
        }
        $content = $rules->validate($content);
        DB::transaction(function () use ($activity, $r, $data, $content) {
            if ($activity->exists) {
                $locked = LearningActivity::lockForUpdate()->findOrFail($activity->id);
                abort_if($locked->is_open || $locked->attempts()->exists(), 422, 'Content is locked once opened or attempted. Create a new activity to change it.');
            }$activity->fill(['title' => $data['title'], 'instructions' => $data['instructions'], 'content' => $content, 'created_by' => $activity->created_by ?? $r->user()->user_id])->save();
        });

        return redirect()->route('admin.activities.edit', $activity)->with('success', 'Activity saved. Review all stages before opening.');
    }

    public function participation(Request $r, LearningActivity $activity, ActivityRules $rules)
    {
        $data = $r->validate(['is_open' => 'required|boolean', 'release_review' => 'required|boolean']);
        DB::transaction(function () use ($activity, $data, $rules) {
            $a = LearningActivity::lockForUpdate()->findOrFail($activity->id);
            if ($data['is_open']) {
                $rules->validate($a->content);
            }$a->update(['is_open' => $data['is_open'], 'release_review' => ! $data['is_open'] && $data['release_review']]);
        });

        return back()->with('success', 'Participation settings updated.');
    }

    public function results(LearningActivity $activity, ActivityEngine $engine)
    {
        $attempts = $activity->attempts()->with('user')->latest()->paginate(\App\Support\PageSize::resolve(25))->withQueryString();
        foreach ($attempts as $attempt) {
            $engine->run($attempt->user, $attempt->id, 'state', ['tab' => '']);
            $attempt->refresh()->load('stages.events');
        }

        return view('admin.activities.results', compact('activity', 'attempts'));
    }

    public function detail(LearningActivity $activity, ActivityAttempt $attempt, ActivityEngine $engine)
    {
        abort_unless($attempt->activity_id === $activity->id, 404);
        $engine->run($attempt->user, $attempt->id, 'state', ['tab' => '']);
        $attempt->refresh()->load('stages.events', 'user');

        return view('admin.activities.detail', compact('activity', 'attempt'));
    }

    public function reset(Request $r, LearningActivity $activity, ActivityAttempt $attempt)
    {
        abort_unless($attempt->activity_id === $activity->id, 404);
        $key = 'activity-reset:'.$r->user()->user_id;
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429);
        RateLimiter::hit($key, 60);
        $r->validate(['current_password' => 'required|string|max:1024', 'confirmation' => 'required|in:RESET']);
        if (! Hash::check($r->input('current_password'), $r->user()->password)) {
            throw ValidationException::withMessages(['current_password' => 'Enter your current account password.']);
        }
        DB::transaction(function () use ($attempt, $activity, $r) {
            $a = LearningActivity::lockForUpdate()->findOrFail($activity->id);
            abort_if($a->is_open, 422, 'Close participation before resetting an attempt.');
            $locked = ActivityAttempt::lockForUpdate()->findOrFail($attempt->id);
            $count = $locked->stages()->count();
            SystemLog::create(['user_id' => $r->user()->user_id, 'action' => 'admin.activities.attempt-reset', 'description' => json_encode(['activity_id' => $activity->id, 'attempt_id' => $locked->id, 'stage_count' => $count]), 'timestamp' => now()]);
            $locked->delete();
        });
        RateLimiter::clear($key);

        return redirect()->route('admin.activities.results', $activity)->with('success', 'Attempt reset. The student can begin again when participation opens.');
    }
}
