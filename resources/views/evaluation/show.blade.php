@extends($layout)
@section('page-title', 'ISO/IEC 25010 Evaluation - VeriFaceX')
@section('header-section', 'Quality Evaluation')
@section('header-page', 'System Evaluation')
@section('header-icon', 'ri-survey-line')
@section('content')
<x-page-hero kicker="ISO/IEC 25010" title="Software Quality Evaluation" summary="Rate VeriFaceX after using the functions available to your role. Scores use a five-point scale." id="evaluationPageTitle">
    <strong>{{ $evaluation ? 'Response recorded' : 'Awaiting response' }}</strong>
</x-page-hero>
@if($evaluation && \App\Services\Evaluation\StudyQuestionnaire::ready())
    <div class="card"><p>Your saved response is recorded. You can review it through the authorized evaluation results page.</p></div>
@else
<form class="card evaluation-form" method="POST" action="{{ route('evaluation.store') }}">@csrf
    @include('evaluation.partials.questions')
    <label class="comments-field"><strong>Comments or recommendations</strong><textarea class="form-input" name="comments" rows="4" maxlength="2000" placeholder="Describe strengths, problems, or improvements you observed.">{{ old('comments', $evaluation?->comments) }}</textarea></label>
    <button class="btn btn-primary" type="submit"><i class="ri-save-line"></i>{{ $evaluation ? 'Update Evaluation' : 'Submit Evaluation' }}</button>
</form>
@endif
@endsection
@section('extra-styles')<style>.evaluation-form{padding:22px}.scale-guide{display:grid;grid-template-columns:repeat(5,1fr);gap:7px;margin-bottom:18px;color:#64748b;font-size:.72rem;text-align:center}.evaluation-list{display:grid;gap:10px}.evaluation-list fieldset{display:grid;grid-template-columns:minmax(260px,1fr) auto;gap:16px;align-items:center;padding:15px;border:1px solid #dfe9e4;border-radius:12px}.evaluation-list legend{display:contents}.evaluation-list legend strong,.evaluation-list legend span{display:block}.evaluation-list legend span{margin-top:3px;color:#64748b;font-size:.78rem}.rating-options{display:flex;gap:7px}.rating-options label{cursor:pointer}.rating-options input{position:absolute;opacity:0}.rating-options span{display:grid;width:38px;height:38px;place-items:center;border:1px solid #cbdcd4;border-radius:9px;background:#fff;font-weight:800}.rating-options input:checked+span{border-color:#087857;background:#087857;color:#fff}.comments-field{display:grid;gap:7px;margin:18px 0}.evaluation-form>.btn{margin-left:auto}@media(max-width:760px){.scale-guide{display:none}.evaluation-list fieldset{grid-template-columns:1fr}.rating-options{justify-content:space-between}}</style>@include('evaluation.partials.question-styles')@endsection
