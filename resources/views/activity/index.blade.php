@extends('layouts.student')
@section('page-title','Activities - VeriFaceX')
@section('header-page','Learning Activity')
@section('header-section','Academics')
@section('header-icon','ri-puzzle-line')
@section('content')
<x-page-hero kicker="Learning activity" title="Learning Activity" summary="Choose an activity to begin or review your results." icon="ri-puzzle-line" />
<section class="card">
    <h2>Module 5 Camera Evaluation</h2>
    <p>Sort VeriFaceX requirements, sequence a fair camera trial, and match classroom evidence to technology decisions.</p>
    <a class="btn btn-primary" href="{{ route('student.camera-evaluation.show') }}">Open Camera Evaluation</a>
</section>
@if(!$ready)<div class="card">Activity setup is pending. Contact the administrator.</div>@endif
@forelse($activities as $activity)<section class="card"><h2>{{ $activity->title }}</h2><p style="white-space:pre-wrap">{{ $activity->instructions }}</p><p>Each stage lasts 5 minutes. Each numbered question is worth 2 points. Enumeration uses all-or-nothing scoring; duplicate answers cannot fill multiple slots.</p><p>This activity records tab switching, leaving fullscreen, and other detectable interruptions. Stay on this page while answering.</p><p>Only event metadata is recorded. No camera, microphone or screen capture. These incomplete browser signals are for review, not proof of misconduct.</p><form method="POST" action="{{ route('activity.begin',$activity) }}">@csrf<button class="btn btn-primary">{{ $activity->attempts()->where('user_id',auth()->id())->exists() ? 'Resume / view results' : 'Begin activity' }}</button></form></section>@empty @if($ready)<div class="card">No other activities are available yet.</div>@endif @endforelse
@endsection
