const app = document.getElementById('activityApp');
if (app) {
    const tab = crypto.randomUUID(); // Per-document lease; a refreshed page can recover after 45 seconds.
    const panel = document.getElementById('activityPanel');
    const notice = document.getElementById('activityMessage');
    const saveLabel = document.getElementById('activitySave');
    const timer = document.getElementById('activityTimer');
    const fullscreen = document.getElementById('activityFullscreen');
    const dialog = document.getElementById('activitySubmitDialog');
    let state, phase, busy = false, dirty = false, debounce, queue = Promise.resolve(), lastSync = performance.now(), serverAtSync = 0, departed = false, expectedFocus = false;
    const message = text => { notice.textContent = text || ''; notice.hidden = !text; };
    const element = (tag, text, className) => { const el = document.createElement(tag); if (text !== undefined) el.textContent = text; if (className) el.className = className; return el; };
    const actionButton = (text, handler, secondary = false) => { const b = element('button', text, 'btn ' + (secondary ? 'btn-secondary' : 'btn-primary')); b.type = 'button'; b.addEventListener('click', handler); return b; };
    const answers = () => {
        const values = {};
        panel.querySelectorAll('[data-question]').forEach(input => { (values[input.dataset.question] ||= [])[Number(input.dataset.slot)] = input.value; });
        return values;
    };
    async function request(action, data = {}) {
        const response = await fetch(`${app.dataset.endpoint}/${action}`, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': app.dataset.csrf }, body: JSON.stringify({tab, stage: state?.current?.number, ...data}) });
        const result = await response.json();
        if (result.attempt_id) { state = result; serverAtSync = Date.parse(result.server_time); lastSync = performance.now(); render(); updateClock(); }
        if (!response.ok) throw new Error(result.error || Object.values(result.errors || {}).flat()[0] || result.message || 'The request could not be saved.');
        return result;
    }
    function enqueue(action, data) {
        const payload = {stage: state?.current?.number, ...data};
        const job = queue.catch(() => {}).then(() => request(action, payload)); queue = job;
        return job;
    }
    async function safe(action, data) {
        try { message(''); return await enqueue(action, data); }
        catch (error) { message(error.message || 'Connection lost. Reconnect to continue.'); saveLabel.textContent = navigator.onLine ? 'Not saved — retry' : 'Connection Lost'; throw error; }
    }
    async function save() {
        if (!dirty || state?.current?.status !== 'active' || state.current.busy) return;
        const value = answers(); dirty = false; saveLabel.textContent = 'Saving…';
        try { await safe('save', {answers: value}); saveLabel.textContent = 'Saved'; }
        catch { dirty = true; }
    }
    async function start() {
        if (busy) return; busy = true; expectedFocus = true;
        try {
            if (!document.fullscreenElement && document.documentElement.requestFullscreen) {
                try { await document.documentElement.requestFullscreen(); } catch { message('Fullscreen is unavailable. The timer and best-effort monitoring still apply.'); }
            }
            await safe('start');
        } catch {} finally { busy = false; expectedFocus = false; }
    }
    function render() {
        document.getElementById('activityProgress').replaceChildren(...state.stages.map(s => element('li', `${s.number}. ${s.name} · ${s.status}`)));
        document.getElementById('activityInterruptions').textContent = `${state.interruptions} recorded interruption(s)`;
        const current = state.current;
        const nextPhase = state.complete ? 'complete' : `${current.number}:${current.status}:${current.busy}`;
        fullscreen.hidden = !(current?.status === 'active' && !current.busy && !document.fullscreenElement && document.documentElement.requestFullscreen);
        if (phase === nextPhase) return;
        phase = nextPhase; panel.oninput = null; panel.replaceChildren(); timer.textContent = '';
        if (state.complete) {
            panel.append(element('h2', 'Activity results'), element('p', `Total: ${state.total} / ${state.maximum}`));
            state.stages.forEach(s => panel.append(element('p', `${s.name}: ${s.score}/${s.maximum} — ${s.status}`)));
            panel.append(element('p', 'Focus-event metadata is available for administrator review. It is incomplete and is not proof of misconduct.'));
            if (state.review) state.review.forEach((stage, n) => { panel.append(element('h3', `Stage ${n + 1} answer review`)); stage.questions.forEach(q => panel.append(element('p', `${q.prompt}: ${q.answers.map(group => group.join(' / ')).join('; ')}`))); });
            saveLabel.textContent = 'Complete'; return;
        }
        panel.append(element('h2', `Stage ${current.number} — ${state.stages[current.number - 1].name}`));
        if (current.busy) {
            panel.append(element('p', 'Another tab controls this stage. Close the other tab, then recover after its 45-second lease expires. Your timer does not stop.'), actionButton('Try to recover', start)); return;
        }
        if (current.status === 'locked') {
            panel.append(element('h3', 'Identify the Student'), element('p', `Who is the rightful owner of this student ID number? ${current.student_id_number}`));
            const form = element('form'), label = element('label', 'Owner’s full name'), input = element('input'); input.name = 'name'; input.maxLength = 200; input.required = true; input.autocomplete = 'off'; label.append(input); form.append(label);
            const b = element('button', 'Verify identity', 'btn btn-primary'); b.type = 'submit'; form.append(b);
            form.addEventListener('submit', async event => { event.preventDefault(); if (busy) return; busy = true; b.disabled = true; try { await safe('unlock', {name: input.value}); } catch {} finally { busy = false; b.disabled = false; } }); panel.append(form, element('p', 'This challenge awards no points. The stage timer has not started.')); saveLabel.textContent = 'Not started';
        } else if (current.status === 'ready') {
            panel.append(element('p', current.instructions), element('p', '5 minutes for all questions. Each numbered question is worth 2 points. Enumeration is all-or-nothing; duplicate answers do not fill multiple items.'), element('p', 'This activity records tab switching, leaving fullscreen, and other detectable interruptions. Stay on this page while answering.'), element('p', 'Monitoring is best-effort event metadata only. No screenshots, screen recording, webcam or microphone capture. System shortcuts and other applications cannot be reliably blocked or detected.'), actionButton('Start Stage', start)); saveLabel.textContent = 'Ready — timer has not started';
        } else {
            panel.append(element('p', current.instructions));
            current.questions.forEach((q, i) => {
                const field = element('fieldset', undefined, 'activity-question'); field.append(element('legend', `${i + 1}. ${q.prompt}`));
                if (q.pattern || q.scramble) field.append(element('p', q.pattern || q.scramble, 'activity-pattern'));
                for (let slot = 0; slot < q.slots; slot++) { const label = element('label', q.slots > 1 ? `Answer ${slot + 1}` : 'Your answer'), input = element('input'); input.dataset.question = i; input.dataset.slot = slot; input.maxLength = 200; input.autocomplete = 'off'; input.value = current.answers?.[i]?.[slot] || ''; label.append(input); field.append(label); }
                panel.append(field);
            });
            panel.oninput = () => { dirty = true; clearTimeout(debounce); debounce = setTimeout(save, 550); saveLabel.textContent = 'Saving…'; };
            panel.append(actionButton('Submit Stage', () => { expectedFocus = true; dialog.showModal(); document.getElementById('activityCancelSubmit').focus(); })); saveLabel.textContent = 'Saved';
        }
    }
    document.getElementById('activityCancelSubmit').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => { expectedFocus = false; });
    document.getElementById('activityConfirmSubmit').addEventListener('click', async event => {
        if (busy) return; busy = true; event.target.disabled = true; const values = answers();
        try { await safe('submit', {answers: values}); dirty = false; dialog.close(); } catch {} finally { busy = false; event.target.disabled = false; }
    });
    const sendEvent = event => {
        if (state?.current?.status !== 'active' || state.current.busy) return;
        enqueue('event', {event}).catch(() => {});
    };
    function interruption(type) { if (expectedFocus || departed || state?.current?.status !== 'active') return; departed = true; sendEvent(type); }
    function returned() { if (!departed || document.hidden || !document.hasFocus()) return; departed = false; sendEvent('return'); message('An interruption was recorded for review. The timer continued.'); }
    document.addEventListener('visibilitychange', () => document.hidden ? interruption('hidden') : returned());
    window.addEventListener('blur', () => setTimeout(() => { if (!document.hasFocus()) interruption('blur'); }, 150));
    window.addEventListener('focus', returned);
    document.addEventListener('fullscreenchange', () => { if (!document.fullscreenElement) interruption('fullscreen_exit'); else returned(); if (state) render(); });
    window.addEventListener('pagehide', () => {
        if (state?.current?.status !== 'active' || state.current.busy) return;
        fetch(`${app.dataset.endpoint}/event`, {method:'POST',keepalive:true,credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':app.dataset.csrf,Accept:'application/json'},body:JSON.stringify({tab,stage:state.current.number,event:'page_exit'})}).catch(()=>{});
    });
    fullscreen.addEventListener('click', async () => { expectedFocus = true; try { await document.documentElement.requestFullscreen(); departed = false; sendEvent('return'); } catch { message('Fullscreen was not entered. Use this button to try again.'); } finally { expectedFocus = false; if (state) render(); } });
    window.addEventListener('offline', () => { saveLabel.textContent = 'Connection Lost'; });
    window.addEventListener('online', () => { save().then(() => safe('state').catch(()=>{})); });
    function updateClock() {
        if (!state?.current?.deadline) return;
        const left = Math.max(0, Math.ceil((Date.parse(state.current.deadline) - serverAtSync - (performance.now() - lastSync))/1000));
        timer.textContent = `${Math.floor(left/60)}:${String(left%60).padStart(2,'0')}`;
        if (left === 0 && !busy) { busy = true; safe('state').catch(()=>{}).finally(()=>{busy=false;}); }
    }
    setInterval(updateClock, 1000);
    setInterval(() => {
        if (state?.current?.status === 'active' && !state.current.busy) { save().then(()=>safe('heartbeat').catch(()=>{})); }
        else if (!state?.complete) safe('state').catch(()=>{});
    }, 15000);
    safe('state').catch(()=>{panel.append(actionButton('Retry connection',()=>safe('state').catch(()=>{})));});
}
