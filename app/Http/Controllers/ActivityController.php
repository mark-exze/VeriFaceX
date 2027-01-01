<?php

namespace App\Http\Controllers;

use App\Models\ActivityAttempt;
use App\Models\LearningActivity;
use App\Services\Activities\ActivityEngine;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ActivityController extends Controller
{
    public function index(Request $r)
    {
        $ready = Schema::hasTable('learning_activities');
        $activities = $ready ? LearningActivity::query()->where(fn ($q) => $q->where('is_open', true)->orWhereHas('attempts', fn ($a) => $a->where('user_id', $r->user()->user_id)))->latest()->get() : collect();

        return view('activity.index', compact('activities', 'ready'));
    }

    public function begin(Request $r, LearningActivity $activity, ActivityEngine $engine)
    {
        $a = $engine->begin($r->user(), $activity->id);

        return redirect()->route('activity.show', $a);
    }

    public function show(Request $r, ActivityAttempt $attempt)
    {
        abort_unless($attempt->user_id === $r->user()->user_id, 404);

        return view('activity.show', ['attempt' => $attempt, 'title' => $attempt->activity->title]);
    }

    public function action(Request $r, ActivityAttempt $attempt, string $action, ActivityEngine $engine)
    {
        abort_unless(in_array($action, ['state', 'unlock', 'start', 'save', 'submit', 'heartbeat', 'event'], true), 404);
        $data = $r->validate(['stage' => [$action === 'state' ? 'nullable' : 'required', 'integer', 'between:1,3'], 'tab' => 'required|uuid', 'name' => [$action === 'unlock' ? 'required' : 'nullable', 'string', 'max:200'], 'answers' => 'nullable|array|max:30', 'answers.*' => 'array|list|max:15', 'answers.*.*' => 'nullable|string|max:200', 'event' => [$action === 'event' ? 'required' : 'nullable', 'in:hidden,blur,fullscreen_exit,page_exit,return']]);
        if (isset($data['answers'])) {
            $data['answers'] = array_map(fn ($slots) => array_map(fn ($value) => $value ?? '', $slots), $data['answers']);
        }
        $result = $engine->run($r->user(), $attempt->id, $action, $data);

        return response()->json($result, isset($result['error']) ? 422 : 200)->header('Cache-Control', 'no-store');
    }
}
