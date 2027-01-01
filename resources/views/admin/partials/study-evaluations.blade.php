<section class="card evaluation-study" aria-labelledby="study-evaluation-title">
    <div class="card-header"><div><h2 id="study-evaluation-title" class="card-title">ISO/IEC 25010:2023 · Selected study characteristics</h2><p class="table-secondary">Researcher-developed instrument · {{ \App\Services\Evaluation\StudyQuestionnaire::VERSION }}</p></div></div>
    <div class="evaluation-summary">
        <article><span>Revised-instrument responses</span><strong>{{ $studySummary['responses'] }}</strong></article>
        <article><span>Overall characteristic average</span><strong>{{ $studySummary['overall'] === null ? 'Not scored' : number_format($studySummary['overall'], 2).' / 5' }}</strong></article>
    </div>
    <div class="evaluation-averages">
        @foreach(\App\Services\Evaluation\StudyQuestionnaire::GROUPS as $key => $group)
            <div><span>{{ $group['label'] }}<small class="table-secondary">{{ $studySummary['counts'][$key] ?? 0 }} observed item rating(s)</small></span><strong>{{ ($studySummary['means'][$key] ?? null) === null ? 'Not scored' : number_format($studySummary['means'][$key], 2).' / 5' }}</strong></div>
        @endforeach
    </div>
    <p class="evaluation-method">Characteristic means include all observed item ratings across revised responses. Not observed is excluded. The overall mean gives each rated characteristic equal weight. Historical generic ratings are reported separately below.</p>
    <details><summary>View results by study question</summary>
        <div class="evaluation-question-summary">
        @foreach(\App\Services\Evaluation\StudyQuestionnaire::GROUPS as $group)
            <h3>{{ $group['label'] }}</h3><dl>
            @foreach($group['items'] as $itemKey => $item)
                @php($itemSummary = $studySummary['items'][$itemKey])
                <div><dt><strong>{{ $item['subcharacteristic'] }}</strong><span class="table-secondary">{{ $item['text'] }}</span></dt><dd>{{ $itemSummary['mean'] === null ? 'Not scored' : number_format($itemSummary['mean'], 2).' / 5' }}<small class="table-secondary">{{ $itemSummary['count'] }} observed rating(s)</small></dd></div>
            @endforeach
            </dl>
        @endforeach
        </div>
    </details>
    <div class="card-header"><h2 class="card-title">Revised evaluation responses</h2><span>{{ $studyEvaluations->total() }} response(s)</span></div>
    <div class="table-container" role="region" aria-label="Revised study evaluation responses" tabindex="0">
        <table class="table"><thead><tr><th>Respondent</th><th>Submitted (PHT)</th><th>Characteristic mean</th><th>Question responses</th></tr></thead><tbody>
        @forelse($studyEvaluations as $record)
            @php($scores = \App\Services\Evaluation\StudyQuestionnaire::scores($record->instrument_response['ratings']))
            @php($recordOverall = \App\Services\Evaluation\StudyQuestionnaire::overall($scores))
            <tr><td><strong>{{ $record->user?->full_name ?? 'Unavailable user' }}</strong><span class="table-secondary">{{ $record->user?->university_id }} · {{ $record->instrument_response['role'] ?? $record->user?->role }}</span></td>
                <td>{{ $record->created_at->copy()->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td>
                <td>{{ $recordOverall === null ? 'Not scored' : number_format($recordOverall, 2).' / 5' }}</td>
                <td><details class="evaluation-record"><summary aria-haspopup="dialog">View all 12 responses</summary>
                    @foreach(\App\Services\Evaluation\StudyQuestionnaire::GROUPS as $key => $group)
                        <h3>{{ $group['label'] }} · {{ $scores[$key] === null ? 'Not scored' : number_format($scores[$key], 2).' / 5' }}</h3>
                        <dl>@foreach($group['items'] as $itemKey => $item)<div><dt>{{ $item['subcharacteristic'] }}<span class="table-secondary">{{ $item['text'] }}</span></dt><dd>{{ ($record->instrument_response['ratings'][$itemKey] ?? null) === null ? 'Not observed' : $record->instrument_response['ratings'][$itemKey].' / 5' }}</dd></div>@endforeach</dl>
                    @endforeach
                    <strong>Comments</strong><p>{{ $record->comments ?: 'No comments provided.' }}</p>
                </details></td>
            </tr>
        @empty<tr><td colspan="4" class="empty-state">No revised-instrument evaluations have been submitted yet.</td></tr>@endforelse
        </tbody></table>
    </div>
    {{ $studyEvaluations->withQueryString()->links() }}
</section>
