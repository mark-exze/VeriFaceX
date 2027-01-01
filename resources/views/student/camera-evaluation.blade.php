@extends('layouts.student')
@section('page-title', 'Module 5 Camera Evaluation')

@section('content')
<div class="camera-quest">
    <p><a class="btn btn-secondary" href="{{ route('activity.index') }}"><i class="ri-arrow-left-line" aria-hidden="true"></i> Back to Learning Activity</a></p>
    <x-page-hero kicker="IT427 - Module 5" title="Which cameras does VeriFaceX need?" summary="Compare the setups, respond to classroom scenarios, and defend your choice." icon="ri-camera-line" />
    @if ($submission)
        <section class="card quest-card quest-score">
            <h2>Activity submitted</h2>
            <p class="quest-score-value">{{ $submission->score }} / {{ $maximum }}</p>
            <p>Your answers and score were recorded.</p>
            <p>{{ $submission->tab_exits }} recorded tab exits. {{ ($submission->raw_score ?? $submission->score) - $submission->score }} points deducted.</p>
        </section>
    @else
        <div class="quest-trials">
            <section class="card quest-card"><h2><i class="ri-camera-line" aria-hidden="true"></i> Camera A only</h2><p>Barcode and face verification saved the demo attendance record. Doorway counting was unavailable.</p></section>
            <section class="card quest-card"><h2><i class="ri-camera-switch-line" aria-hidden="true"></i> Cameras A and B</h2><p>Barcode and face verification saved the demo attendance record. Camera B recorded one doorway crossing.</p></section>
        </div>
        <form id="cameraQuest" data-tab-exit="{{ route('student.camera-evaluation.tab-exit') }}" method="post" action="{{ route('student.camera-evaluation.store') }}">
            @csrf
            <p>Stay on this page while answering. Each detected tab exit or browser minimization deducts one point. Your score cannot go below zero.</p>
            @if ($errors->any())
                <p role="alert">Review the highlighted answers and submit again.</p>
            @endif
            <div class="quest-progress" hidden>
                <span id="questProgressText" role="status">0 of {{ $maximum }} answered</span>
                <progress id="questProgress" aria-label="Questions answered" value="0" max="{{ $maximum }}"></progress>
            </div>
            @foreach ($rounds as [$title, $instruction, $targets, $cards])
                <section class="card quest-card quest-round" data-round data-unique="{{ $loop->first ? 'false' : 'true' }}">
                    <h2 tabindex="-1">{{ $title }} <small>{{ count($cards) }} points</small></h2>
                    <p>{{ $instruction }}</p>
                    <div class="quest-board" hidden>
                        <div class="quest-bank" data-bank aria-label="Available cards"></div>
                        <div class="quest-targets">
                            @foreach ($targets as $index => $target)
                                <div class="quest-target" data-target="{{ $index }}">
                                    <button type="button" data-place="{{ $index }}">{{ $target }}</button>
                                    <div data-placed></div>
                                </div>
                            @endforeach
                        </div>
                        <p class="quest-hint">Drag a card to a destination, or select a card and then select its destination. Select a placed card to move it again.</p>
                        <p role="status" data-board-status></p>
                    </div>
                    <div data-fields>
                        @foreach ($cards as $key => [$prompt])
                            <div class="quest-field">
                                <label for="{{ $key }}">{{ $prompt }}</label>
                                <select class="form-input" id="{{ $key }}" name="answers[{{ $key }}]" data-card="{{ $prompt }}" required>
                                    <option value="">Choose a destination</option>
                                    @foreach ($targets as $index => $target)
                                        <option value="{{ $index }}" @selected((string) old('answers.'.$key) === (string) $index)>{{ $target }}</option>
                                    @endforeach
                                </select>
                                @error('answers.'.$key)<p role="alert">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
            <button class="btn btn-primary" type="submit" data-submit>Submit all answers</button>
            <p data-navigation-status role="status"></p>
            <div class="quest-actions" hidden>
                <button class="btn btn-secondary" type="button" data-back>Previous round</button>
                <button class="btn btn-primary" type="button" data-next>Next round <i class="ri-arrow-right-line" aria-hidden="true"></i></button>
            </div>
        </form>
    @endif
</div>
@endsection

@section('extra-styles')
<style>
.camera-quest { max-width: 1000px; margin-inline: auto; }
.camera-quest [hidden] { display: none; }
.quest-trials { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 245px), 1fr)); gap: 1rem; margin-block: 1rem; }
.camera-quest .quest-card { padding: clamp(1rem, 3vw, 1.7rem); }
.quest-trials .quest-card { border-inline-start: .3rem solid #16986f; }
.quest-card h2 small { font-size: .75em; font-weight: 500; }
.quest-progress { display: grid; gap: .5rem; margin-block: 1rem; font-weight: 650; }
.quest-progress progress { width: 100%; height: .75rem; accent-color: #16986f; }
.quest-round { display: grid; gap: 1rem; margin-block: 1rem; animation: quest-enter .26s ease-out both; }
.quest-board, .quest-bank, .quest-targets, .quest-field { display: grid; gap: .65rem; }
.quest-bank, .quest-targets { grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr)); }
.quest-bank { min-height: 3rem; padding: .75rem; border: 1px dashed #16986f; border-radius: .8rem; }
.quest-target { min-width: 0; background: #16986f14; border: 1px solid #16986f70; border-radius: .8rem; padding: .65rem; }
.quest-target [data-placed] { display: grid; gap: .5rem; margin-top: .5rem; }
.quest-board button { width: 100%; text-align: start; white-space: normal; overflow-wrap: anywhere; border: 1px solid var(--border-color, #16986f); border-radius: .6rem; padding: .65rem; color: inherit; background: var(--card-bg, transparent); }
.quest-board button[data-card-key] { cursor: grab; animation: quest-enter .22s ease-out both; }
.quest-board button[aria-pressed="true"], .quest-target.is-over { outline: 2px solid #16986f; outline-offset: 2px; }
.quest-board button[data-place] { font-weight: 700; cursor: pointer; }
.quest-hint { font-size: .9rem; }
.quest-score { text-align: center; animation: quest-enter .4s ease-out both; }
.quest-score .quest-score-value { font-size: clamp(2.5rem, 8vw, 5rem); font-weight: 800; }
.quest-round button { justify-self: start; }
.quest-actions { display: flex; justify-content: space-between; gap: .75rem; flex-wrap: wrap; margin-block: 1rem; }
@keyframes quest-enter { from { opacity: 0; transform: translateY(.55rem); } to { opacity: 1; transform: translateY(0); } }
@media (prefers-reduced-motion: reduce) { .quest-round, .quest-board button[data-card-key], .quest-score { animation: none; } }
</style>
@endsection

@section('extra-scripts')
<script src="{{ asset('camera-activity-board.js').'?v=4' }}" defer></script>
@endsection
