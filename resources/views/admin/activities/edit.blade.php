@extends('layouts.admin')
@section('header-page','Activity setup')
@section('header-section','Learning')
@section('content')
<x-page-hero kicker="Learning" title="Activity setup" summary="Five minutes per stage. Two points per numbered question. No points for identity challenges." icon="ri-puzzle-line" />
<p><a href="{{ route('admin.activities.index') }}" class="btn btn-secondary">Back to activities</a></p>
@if($activity->exists)
<section class="card"><h2>Participation</h2><p>Content is locked once opened or attempted. Closing participation stops new starts and unlocks; active timers keep running.</p><form method="POST" action="{{ route('admin.activities.participation',$activity) }}">@csrf @method('PUT')<label>Participation<select class="form-input" name="is_open"><option value="0" @selected(!$activity->is_open)>Closed</option><option value="1" @selected($activity->is_open)>Open</option></select></label><label>Answer review after closure<select class="form-input" name="release_review"><option value="0">Keep answers private</option><option value="1" @selected($activity->release_review)>Release to completed participants after closure</option></select></label><button class="btn btn-primary">Update participation</button></form></section>
@endif
<div class="activity-admin"><form method="POST" action="{{ $activity->exists ? route('admin.activities.update',$activity) : route('admin.activities.store') }}">@csrf @if($activity->exists) @method('PUT') @endif
<fieldset class="activity-config-fields" @disabled($activity->exists && ($activity->is_open || $activity->attempts()->exists()))>
<section class="card"><label>Title<input class="form-input" name="title" required maxlength="150" value="{{ old('title',$activity->title) }}"></label><label>Introduction / instructions<textarea class="form-input" name="instructions" required rows="3">{{ old('instructions',$activity->instructions) }}</textarea></label></section>
@foreach(\App\Services\Activities\ActivityRules::NAMES as $number=>$name)
@php($stage=$activity->content[$number-1]??[])
<section class="card"><h2>Stage {{ $number }} · {{ $name }}</h2>
<label>Identity challenge — selected student<select class="form-input" name="stages[{{ $number-1 }}][student_id]" required><option value="">Select an approved identity</option>@foreach($students as $student)<option value="{{ $student->user_id }}" @selected((int)old('stages.'.($number-1).'.student_id',$stage['student_id']??0)===$student->user_id)>{{ $student->university_id }} · {{ $student->full_name }}</option>@endforeach</select></label>
<label><input type="checkbox" name="stages[{{ $number-1 }}][approved]" value="1" required @checked(old('stages.'.($number-1).'.approved',$stage['approved']??false))> I approve this student's identity for use in this activity.</label>
<label>Accepted full-name variants (one per line)<textarea class="form-input" rows="2" name="stages[{{ $number-1 }}][variants]">{{ old('stages.'.($number-1).'.variants',implode("\n",$stage['variants']??[])) }}</textarea></label>
<label>Stage instructions<textarea class="form-input" name="stages[{{ $number-1 }}][instructions]" rows="2" required>{{ old('stages.'.($number-1).'.instructions',$stage['instructions']??'') }}</textarea></label>
<p>{{ $number===1 ? 'Each question is all-or-nothing: all slots must match distinct accepted items to earn 2 points. Set ordered to true when slot order matters.' : ($number===2 ? 'Each clue needs a partially hidden pattern and exactly one accepted-answer group.' : 'Each answer must have at least two different characters. The attempt stores a stable scramble.') }}</p>
<details><summary>Question format guide (placeholders only — replace before opening)</summary><pre style="white-space:pre-wrap">{{ json_encode([['prompt'=>'[enter your question or clue]','pattern'=>$number===2?'[partially hidden term]':'','answers'=>$number===1?[['[item one]','[variant]'],['[item two]']]:[['[correct term]','[accepted variant]']],'ordered'=>false]],JSON_PRETTY_PRINT) }}</pre><p>Answers is a list of answer-slot groups. Each group contains equivalent accepted variants. This guide is not demonstration lesson content.</p></details>
<div class="activity-question-builder" data-stage="{{ $number }}"><div data-question-list></div><button class="btn btn-secondary" type="button" data-add-question>Add question</button><details><summary>Advanced question JSON</summary><label>Questions (JSON)<textarea class="form-input" style="font-family:monospace" name="stages[{{ $number-1 }}][questions]" rows="8" required>{{ old('stages.'.($number-1).'.questions',isset($stage['questions'])?json_encode($stage['questions'],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE):'') }}</textarea></label></details></div>
@if($stage)<details><summary>Saved preview and answer key (administrator only)</summary>@foreach($stage['questions'] as $q)<article><h3>{{ $loop->iteration }}. {{ $q['prompt'] }}</h3><p>{{ $q['pattern'] }}</p><p>Accepted groups: {{ json_encode($q['answers'],JSON_UNESCAPED_UNICODE) }}</p></article>@endforeach</details>@endif
</section>
@endforeach
@if(!$activity->exists||(!$activity->is_open&&!$activity->attempts()->exists()))<button class="btn btn-primary">Save activity</button>@else<p class="alert">Content is locked. Create a new activity for revised questions or identities.</p>@endif
</fieldset></form></div>
@vite(['resources/js/activity-admin.js','resources/css/activity.css'])
@endsection
