@extends('layouts.student')
@section('page-title','Activity - VeriFaceX')
@section('header-page','Learning Activity')
@section('header-section','Academics')
@section('header-icon','ri-puzzle-line')
@section('content')
<x-page-hero kicker="Learning activity" :title="$title" summary="Three sequential stages · 5 minutes per stage · 2 points per question" icon="ri-puzzle-line" />
<div id="activityApp" class="activity-workspace" data-endpoint="{{ url('/activity/attempts/'.$attempt->id) }}" data-csrf="{{ csrf_token() }}">
<ol id="activityProgress" class="activity-progress" aria-label="Stage progress"></ol>
<div class="activity-toolbar"><strong id="activityTimer" aria-label="Time remaining"></strong><span id="activitySave" role="status">Loading…</span><span id="activityInterruptions"></span></div>
<p id="activityMessage" role="alert" hidden></p><section id="activityPanel" class="card" aria-live="polite"></section>
<button id="activityFullscreen" type="button" class="btn btn-secondary" hidden>Re-enter fullscreen</button>
<dialog id="activitySubmitDialog" aria-labelledby="activitySubmitTitle"><h2 id="activitySubmitTitle">Submit this stage?</h2><p>Saved answers will be graded and locked. You cannot return to edit this stage.</p><div class="activity-actions"><button id="activityCancelSubmit" type="button" class="btn btn-secondary">Keep answering</button><button id="activityConfirmSubmit" type="button" class="btn btn-primary">Submit stage</button></div></dialog>
</div>
@vite(['resources/css/activity.css','resources/js/activity.js'])
@endsection
