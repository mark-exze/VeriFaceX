@extends('layouts.admin')
@section('page-title', 'Evaluation Results - VeriFaceX')
@section('header-section', 'System Quality')
@section('header-page', 'Evaluation Results')
@section('header-icon', 'ri-survey-line')
@section('content')
<x-page-hero kicker="System Quality" title="Evaluation Results" summary="Review feedback across the four selected ISO/IEC 25010:2023 characteristics and their 12 study questions.">
    @if($studyReady)
        <a class="btn btn-primary" href="{{ route('admin.evaluations.export') }}"><i class="ri-download-line" aria-hidden="true"></i> Export responses (CSV)</a>
    @endif
</x-page-hero>
@if($studyReady)
    @include('admin.partials.study-evaluations')
    <details class="evaluation-history" @if(request()->integer('page') > 1) open @endif><summary>Historical generic evaluations <span>{{ $summary->responses }} response(s)</span></summary><div class="evaluation-history-body">
    <p class="table-secondary">These eight-characteristic responses used the earlier questionnaire. They are preserved as originally recorded and are not pooled with the revised study instrument.</p>
@endif
<div class="evaluation-summary" aria-label="Evaluation summary">
    <article class="card"><span>Submitted responses</span><strong>{{ $summary->responses }}</strong></article>
    <article class="card"><span>Overall average</span><strong>{{ $overall === null ? 'N/A' : number_format($overall, 2).' / 5' }}</strong></article>
</div>
<section class="card">
    <div class="card-header"><h2 class="card-title">Average by quality characteristic</h2></div>
    <div class="evaluation-averages">
        @foreach($characteristics as $key => $label)
            <div><span>{{ $label }}</span><strong>{{ $summary->responses ? number_format($summary->{$key}, 2).' / 5' : 'N/A' }}</strong></div>
        @endforeach
    </div>
</section>
<section class="card">
    <div class="card-header"><h2 class="card-title">Submitted evaluation records</h2><span>{{ $evaluations->total() }} response(s)</span></div>
    <div class="table-container" role="region" aria-label="Evaluation records" tabindex="0">
        <table class="table"><thead><tr><th scope="col">Respondent</th><th scope="col">Submitted</th><th scope="col">Average</th><th scope="col">Ratings and comments</th></tr></thead><tbody>
        @forelse($evaluations as $evaluation)
            <tr>
                <td><strong class="table-primary">{{ $evaluation->user?->full_name ?? 'Unavailable user' }}</strong><span class="table-secondary">{{ $evaluation->user?->university_id }} · {{ $evaluation->user?->role }}</span></td>
                <td>{{ $evaluation->created_at->copy()->timezone('Asia/Manila')->format('M j, Y g:i A') }}<span class="table-secondary">PHT</span>@if(!$evaluation->created_at->equalTo($evaluation->updated_at))<span class="table-secondary">Updated {{ $evaluation->updated_at->copy()->timezone('Asia/Manila')->format('M j, Y g:i A') }}</span>@endif</td>
                <td>{{ number_format(collect(array_keys($characteristics))->avg(fn ($key) => $evaluation->{$key}), 2) }} / 5</td>
                <td><details class="evaluation-record"><summary aria-haspopup="dialog">View response</summary><dl>@foreach($characteristics as $key => $label)<div><dt>{{ $label }}</dt><dd>{{ $evaluation->{$key} }} / 5</dd></div>@endforeach</dl><strong>Comments</strong><p>{{ $evaluation->comments ?: 'No comments provided.' }}</p></details></td>
            </tr>
        @empty
            <tr><td colspan="4" class="empty-state">No evaluations have been submitted yet.</td></tr>
        @endforelse
        </tbody></table>
    </div>
    {{ $evaluations->withQueryString()->links() }}
</section>
@if($studyReady)</div></details>@endif
<p class="table-secondary">Historical summary averages include all earlier generic responses across every page. Revised-instrument scores appear separately above. Existing completed responses suppress further portal prompts.</p>
@endsection
@section('extra-styles')
<style>
.evaluation-history {
    border:1px solid var(--vx-border);
    border-radius:14px;
    background:var(--vx-surface);
    margin-top:18px;
}
.evaluation-history>summary {
    cursor:pointer;
    padding:18px;
    font-weight:700;
    color:var(--vx-text);
}
.evaluation-history>summary span {
    font-weight:400;
    color:var(--vx-text-muted);
    margin-left:10px;
}
.evaluation-history-body {
    padding:0 18px 18px;
}
.evaluation-method {
    padding:0 18px 16px;
    font-size:.85rem;
    color:var(--vx-text-muted);
}
.evaluation-study .evaluation-averages {
    grid-template-columns:repeat(4,minmax(0,1fr));
}
.evaluation-study .evaluation-averages>div {
    display:block;
}
.evaluation-study .evaluation-averages strong {
    display:block;
    font-size:1.4rem;
    margin-top:10px;
}
.evaluation-study .evaluation-summary {
    padding:0 18px;
}
.evaluation-study>details {
    margin:16px 18px;
}
.evaluation-study>details>summary {
    cursor:pointer;
    font-weight:600;
    color:var(--vx-brand);
}
.evaluation-study table {
    width:100%;
}
.evaluation-study th,.evaluation-study td {
    padding:14px;
    vertical-align:top;
}
.evaluation-study .evaluation-record h3 {
    font-size:.9rem;
    margin-top:18px;
}
.evaluation-question-summary {
    margin-top:14px;
}
.evaluation-question-summary h3 {
    font-size:.95rem;
    margin:18px 0 8px;
}
.evaluation-question-summary dl>div {
    display:flex;
    justify-content:space-between;
    gap:14px;
    padding:10px 0;
    border-bottom:1px solid var(--vx-border);
}
.evaluation-question-summary dd {
    margin:0;
    white-space:nowrap;
}
@media(max-width:1100px) {
    .evaluation-study .evaluation-averages {
        grid-template-columns:repeat(2,minmax(0,1fr));
    }
}
@media(max-width:600px) {
    .evaluation-study .evaluation-averages {
        grid-template-columns:1fr;
    }
    .evaluation-study .evaluation-summary {
        grid-template-columns:1fr;
    }
    .evaluation-question-summary dl>div {
        display:block;
    }
    .evaluation-question-summary dd {
        margin-top:6px;
    }
}
.evaluation-summary {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:14px;
}
.evaluation-summary article {
    padding:16px;
}
.evaluation-summary span,.evaluation-summary strong {
    display:block;
}
.evaluation-summary span {
    color:var(--vx-text-muted);
    font-size:.8rem;
}
.evaluation-summary strong {
    font-size:1.5rem;
    margin-top:6px;
}
.evaluation-averages {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:12px;
    padding:16px;
}
.evaluation-averages>div {
    display:flex;
    justify-content:space-between;
    gap:12px;
    padding:10px;
    border:1px solid var(--vx-border);
    border-radius:8px;
    font-size:.85rem;
}
.evaluation-averages strong {
    white-space:nowrap;
}
.evaluation-record {
    min-width:220px;
    max-width:420px;
}
.evaluation-record summary {
    cursor:pointer;
    color:var(--vx-brand);
    font-weight:600;
}
.evaluation-record dl {
    display:grid;
    gap:8px;
    margin:12px 0;
}
.evaluation-record dl>div {
    display:flex;
    justify-content:space-between;
    gap:14px;
}
.evaluation-record dd {
    white-space:nowrap;
    font-weight:600;
}
.evaluation-record p {
    white-space:pre-wrap;
    overflow-wrap:anywhere;
    margin-top:6px;
}
.evaluation-record summary:focus-visible {
    outline:2px solid var(--vx-brand);
    outline-offset:3px;
}
@media(max-width:700px) {
    .evaluation-averages {
        grid-template-columns:1fr;
    }
}
</style>
@endsection
