@php
    $studentEvaluationRecorded = \App\Models\SoftwareEvaluation::where('user_id', auth()->id())->exists();
@endphp
@if(!$studentEvaluationRecorded)
<dialog id="studentEvaluationModal" aria-labelledby="evaluationModalTitle" aria-describedby="evaluationModalDescription">
    <form id="studentEvaluationForm" action="{{ route('evaluation.store') }}" method="POST">
        @csrf
        <header><span class="section-kicker">Your feedback</span><h2 id="evaluationModalTitle">Help improve VeriFaceX</h2><p id="evaluationModalDescription">Rate your experience using the {{ $evaluationPortal ?? 'student' }} portal. You can skip this and respond later.</p></header>
        <div class="evaluation-modal-body">
            @include('evaluation.partials.questions')
            <label class="evaluation-comments">Comments or recommendations<textarea class="form-input" name="comments" rows="3" maxlength="2000"></textarea></label>
            <p id="evaluationModalError" role="alert" hidden></p>
        </div>
        <footer><button type="button" class="btn btn-secondary" id="skipStudentEvaluation" autofocus>Maybe later</button><button type="submit" class="btn btn-primary">Submit evaluation</button></footer>
    </form>
</dialog>
<style>
#studentEvaluationModal{margin:auto;width:min(640px,calc(100% - 24px));max-height:calc(100dvh - 32px);padding:0;border:1px solid var(--vx-border);border-radius:18px;background:var(--vx-surface);color:var(--vx-text);box-shadow:0 24px 70px #0004}
#studentEvaluationModal::backdrop{background:#10251dcc;backdrop-filter:blur(3px)}
#studentEvaluationForm{display:flex;flex-direction:column;max-height:calc(100dvh - 34px)}
#studentEvaluationForm header{padding:22px 24px 16px;border-bottom:1px solid var(--vx-border)}
#studentEvaluationForm h2{font-size:1.25rem;margin:5px 0 8px}
#studentEvaluationForm p{font-size:.8rem;line-height:1.5;color:var(--vx-text-muted)}
#studentEvaluationForm .evaluation-modal-body{overflow-y:auto;padding:16px 24px;overscroll-behavior:contain}
#studentEvaluationForm fieldset{min-width:0;margin:18px 0;padding:12px;border:1px solid var(--vx-border);border-radius:10px}
#studentEvaluationForm legend{padding:0 5px;font-size:.85rem;font-weight:700}
.evaluation-ratings{display:flex;gap:10px;margin-top:12px}.evaluation-ratings label{flex:1;position:relative;cursor:pointer}.evaluation-ratings input{position:absolute;opacity:0}.evaluation-ratings span{display:grid;place-items:center;min-height:40px;border:1px solid var(--vx-border);border-radius:8px}.evaluation-ratings input:checked+span{background:var(--vx-brand);color:white}.evaluation-ratings input:focus-visible+span{outline:3px solid var(--vx-brand);outline-offset:2px}.evaluation-comments{display:grid;gap:8px;font-size:.85rem;font-weight:600}
#studentEvaluationForm footer{display:flex;justify-content:flex-end;gap:10px;padding:14px 24px;border-top:1px solid var(--vx-border)}
#evaluationModalError{color:var(--vx-danger-strong)!important;margin-top:12px}
@media(max-width:480px){#studentEvaluationForm header,#studentEvaluationForm .evaluation-modal-body{padding:16px}#studentEvaluationForm footer{padding:12px}.evaluation-ratings{gap:6px}}
</style>
@include('evaluation.partials.question-styles')
<script>
(() => {
    const modal = document.getElementById('studentEvaluationModal');
    const form = document.getElementById('studentEvaluationForm');
    const skip = document.getElementById('skipStudentEvaluation');
    const error = document.getElementById('evaluationModalError');
    const key = 'verifacex.evaluation.' + @json((string) auth()->id());
    const session = @json(hash('sha256', csrf_token()));
    const read = () => { try { return JSON.parse(localStorage.getItem(key)) || {}; } catch { return {}; } };
    let state = read(), logoutPending = false, saving = false, previousFocus, previousOverflow;
    const write = () => { try { localStorage.setItem(key, JSON.stringify(state)); } catch {} };
    const returning = Boolean(state.seen && state.session !== session);
    state.seen = true; state.session = session; state.elapsed ||= 0; state.done = false;
    // A new authenticated session may follow a skipped logout prompt.
    if (returning) state.next = 0;
    write();
    const safe = () => !document.hidden && !document.querySelector('#consentModalOverlay')
        && !location.pathname.includes('face-enrollment')
        && ![...document.querySelectorAll('.modal-overlay')].some(el => getComputedStyle(el).display !== 'none')
        && !document.querySelector('dialog[open]');
    function open(forLogout = false) {
        if (state.done || modal.open || (!forLogout && !safe())) return false;
        logoutPending = forLogout; previousFocus = document.activeElement; previousOverflow = document.body.style.overflow;
        skip.textContent = forLogout ? 'Skip and log out' : 'Maybe later';
        modal.showModal(); document.body.style.overflow = 'hidden'; skip.focus(); return true;
    }
    function close() {
        modal.close(); document.body.style.overflow = previousOverflow; previousFocus?.focus();
        state.next = Date.now() + 600000; write();
        if (logoutPending) {
            @if(($evaluationPortal ?? 'student') === 'instructor')
            window.completeInstructorLogout();
            @else
            document.getElementById('logout-form').requestSubmit();
            @endif
        }
    }
    skip.addEventListener('click', () => { if (!saving) close(); });
    modal.addEventListener('cancel', event => { event.preventDefault(); if (!saving) close(); });
    form.addEventListener('submit', async event => {
        event.preventDefault(); if (saving) return;
        saving = true; error.hidden = true;
        const submit = form.querySelector('[type="submit"]'); submit.disabled = true; skip.disabled = true;
        try {
            const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const result = await response.json();
            if (!response.ok) throw new Error(response.status === 422 ? Object.values(result.errors || {}).flat().join(' ') : 'Unable to save your evaluation. Please try again or skip.');
            state.done = true;
            if (!logoutPending) {
                const notice = document.createElement('div');
                notice.className = 'alert alert-success'; notice.setAttribute('role', 'status');
                notice.textContent = result.message;
                document.querySelector('.page-content').prepend(notice);
            }
            close();
        } catch (failure) {
            error.textContent = failure.message || 'Unable to save. Please try again.'; error.hidden = false;
        } finally { saving = false; submit.disabled = false; skip.disabled = false; }
    });
    window.studentEvaluation = { beforeLogout: () => open(true) };
    let lastTick = Date.now(), hiddenAt = null, returnPending = returning || new URLSearchParams(location.search).has('evaluate');
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) hiddenAt = Date.now();
        else { if (hiddenAt && Date.now() - hiddenAt >= 60000) returnPending = true; lastTick = Date.now(); }
    });
    setInterval(() => {
        const now = Date.now();
        if (!document.hidden && !modal.open) state.elapsed += Math.min(now - lastTick, 2000);
        lastTick = now;
        const shared = read(); if (shared.done) state.done = true;
        state.next = Math.max(state.next || 0, shared.next || 0);
        write();
        if (!state.done && now >= (state.next || 0) && (returnPending || state.elapsed >= 60000)) {
            if (open()) returnPending = false;
        }
    }, 1000);
})();
</script>
@endif
