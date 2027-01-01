@if(\App\Services\Evaluation\StudyQuestionnaire::ready())
    <input type="hidden" name="instrument_version" value="{{ \App\Services\Evaluation\StudyQuestionnaire::VERSION }}">
    <div class="evaluation-instructions">
        <strong>ISO/IEC 25010:2023 · Selected study characteristics</strong>
        <p>Rate statements using only the functions you have personally used or observed. Select <strong>Not observed</strong> when you cannot judge; it is excluded from scores.</p>
        <p>Researcher-developed questions aligned with the study's selected ISO quality sub-characteristics. This is user feedback, not ISO certification or a technical security audit.</p>
        <div class="evaluation-scale" aria-label="Rating scale">1 Strongly disagree · 2 Disagree · 3 Neutral · 4 Agree · 5 Strongly agree</div>
    </div>
    @foreach(\App\Services\Evaluation\StudyQuestionnaire::GROUPS as $groupKey => $group)
        <section class="evaluation-question-group" aria-labelledby="evaluation-group-{{ $groupKey }}">
            <h3 id="evaluation-group-{{ $groupKey }}">{{ $loop->iteration }}. {{ $group['label'] }}</h3>
            @foreach($group['items'] as $itemKey => $item)
                <fieldset class="evaluation-question">
                    <legend>{{ $item['text'] }}</legend>
                    <p class="evaluation-subcharacteristic">{{ $item['subcharacteristic'] }}</p>
                    <div class="evaluation-ratings">
                        @foreach(\App\Services\Evaluation\StudyQuestionnaire::SCALE as $score => $description)
                            <label title="{{ $description }}"><input type="radio" name="ratings[{{ $itemKey }}]" value="{{ $score }}" required aria-label="{{ $score }} — {{ $description }}" @checked((string) old('ratings.'.$itemKey) === (string) $score)><span>{{ $score }}</span></label>
                        @endforeach
                        <label class="evaluation-not-observed"><input type="radio" name="ratings[{{ $itemKey }}]" value="na" required aria-label="Not observed or unable to assess" @checked(old('ratings.'.$itemKey) === 'na')><span>Not observed</span></label>
                    </div>
                    @error('ratings.'.$itemKey)<p class="form-error">{{ $message }}</p>@enderror
                </fieldset>
            @endforeach
        </section>
    @endforeach
@else
    <p class="evaluation-scale">ISO/IEC 25010 · 1 Strongly disagree · 2 Disagree · 3 Neutral · 4 Agree · 5 Strongly agree</p>
    @foreach(\App\Http\Controllers\SoftwareEvaluationController::CHARACTERISTICS as $key => $label)
        <fieldset><legend>{{ $label }}</legend><p>VeriFaceX demonstrates acceptable {{ strtolower($label) }} for its intended attendance-management use.</p><div class="evaluation-ratings">
            @for($score = 1; $score <= 5; $score++)
                <label><input type="radio" name="{{ $key }}" value="{{ $score }}" required><span>{{ $score }}</span></label>
            @endfor
        </div></fieldset>
    @endforeach
@endif
