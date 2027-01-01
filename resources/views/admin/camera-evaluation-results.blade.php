@extends('layouts.admin')
@section('page-title', 'Camera Activity Results')

@section('content')
<x-page-hero kicker="IT427 - Module 5" title="Camera Activity Results" summary="Review student answers, tab exits, and final scores." icon="ri-camera-line" />
<div class="card" style="padding: 1rem; margin-bottom: 1rem">
    <strong>{{ $submissions->total() }} submissions</strong>
    <p>Each recorded tab exit deducts one point, down to zero. A tab exit can also occur when the browser is minimized.</p>
</div>
<div class="card">
    <div class="table-container" role="region" aria-label="Camera activity results" tabindex="0">
        <table>
            <thead><tr><th scope="col">Student</th><th scope="col">Raw points</th><th scope="col">Tab exits</th><th scope="col">Deduction</th><th scope="col">Final score</th><th scope="col">Submitted</th><th scope="col">Response</th></tr></thead>
            <tbody>
                @forelse ($submissions as $submission)
                    @php($answers = json_decode($submission->answers, true))
                    @php($submissionQuestions = isset($answers['sort1']) ? array_intersect_key($questions, $answers) : (isset($answers['round1_1']) ? $previousQuestions : $legacyQuestions))
                    <tr>
                        <td>{{ $submission->first_name }} {{ $submission->last_name }}</td>
                        <td>{{ $submission->raw_score ?? $submission->score }} / {{ count($submissionQuestions) }}</td>
                        <td>{{ $submission->raw_score === null ? 'Unavailable' : $submission->tab_exits }}</td>
                        <td>{{ ($submission->raw_score ?? $submission->score) - $submission->score }}</td>
                        <td><strong>{{ $submission->score }} / {{ count($submissionQuestions) }}</strong></td>
                        <td>{{ $submission->submitted_at }}</td>
                        <td>
                            <details>
                                <summary>View answers</summary>
                                <dl>
                                    @foreach ($submissionQuestions as $key => [$prompt, $options, $correct])
                                        <dt>{{ $prompt }}</dt>
                                        <dd>{{ $options[$answers[$key] ?? -1] ?? 'Unavailable' }} &middot; {{ ($answers[$key] ?? null) === $correct ? 'Correct' : 'Incorrect' }}</dd>
                                    @endforeach
                                    @if ($submission->justification !== '')
                                        <dt>Written recommendation</dt>
                                        <dd>{{ $submission->justification }}</dd>
                                    @endif
                                </dl>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7">No students have submitted the activity yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $submissions->links() }}
</div>
@endsection
