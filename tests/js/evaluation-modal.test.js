import test from 'node:test';
import assert from 'node:assert/strict';
import vm from 'node:vm';
import { readFileSync } from 'node:fs';

const template = readFileSync(new URL('../../resources/views/student/partials/evaluation-modal.blade.php', import.meta.url), 'utf8');
const source = template.match(/<script>([\s\S]*?)<\/script>/)[1]
    .replace(/@json\(\(string\) auth\(\)->id\(\)\)/g, '"fixture-user"')
    .replace(/@json\(hash\('sha256', csrf_token\(\)\)\)/g, '"fixture-session"')
    .replace(/@if\(\(\$evaluationPortal[^\n]*\)[\s\S]*?@endif/, 'window.completeInstructorLogout();');

function fixture() {
    let now = 0, tick, stored, logout = 0, calls = 0, overlay = false;
    const handlers = {};
    const element = id => ({ id, disabled: false, open: false, focus() {},
        addEventListener(name, fn) { handlers[id + ':' + name] = fn; },
        showModal() { this.open = true; }, close() { this.open = false; },
        querySelector() { return submit; } });
    const submit = element('submit');
    const elements = Object.fromEntries(['studentEvaluationModal', 'studentEvaluationForm', 'skipStudentEvaluation', 'evaluationModalError'].map(id => [id, element(id)]));
    const document = { hidden: false, activeElement: { focus() {} }, body: { style: { overflow: '' } },
        getElementById(id) { return elements[id]; },
        querySelector(selector) { return selector === '.page-content' ? { prepend() {} } : null; },
        querySelectorAll() { return overlay ? [{}] : []; },
        addEventListener(name, fn) { handlers[name] = fn; }, createElement() { return { setAttribute() {} }; } };
    const window = { completeInstructorLogout() { logout++; } };
    vm.runInNewContext(source, { document, window, location: { pathname: '/instructor/dashboard', search: '' },
        Date: { now: () => now }, localStorage: { getItem: () => stored, setItem(k, v) { stored = v; } },
        getComputedStyle: () => ({ display: 'flex' }), URLSearchParams, FormData: class {},
        setInterval(fn) { tick = fn; }, fetch: async () => { calls++; return { ok: true, json: async () => ({ message: 'Saved' }) }; } });
    return { document, window, elements, handlers, setOverlay(value) { overlay = value; },
        advance(seconds) { for (let i = 0; i < seconds; i++) { now += 1000; tick(); } },
        get logout() { return logout; }, get calls() { return calls; } };
}

test('evaluation counts visible use, avoids overlapping dialogs and reminds after ten minutes', () => {
    const f = fixture(), modal = f.elements.studentEvaluationModal;
    f.document.hidden = true; f.advance(90); assert.equal(modal.open, false);
    f.document.hidden = false; f.advance(59); assert.equal(modal.open, false);
    f.setOverlay(true); f.advance(1); assert.equal(modal.open, false);
    f.setOverlay(false); f.advance(1); assert.equal(modal.open, true);
    f.handlers['skipStudentEvaluation:click'](); assert.equal(modal.open, false);
    f.advance(599); assert.equal(modal.open, false);
    f.advance(1); assert.equal(modal.open, true);
});

test('logout skip invokes instructor cleanup and successful save suppresses further prompts', async () => {
    const f = fixture();
    assert.equal(f.window.studentEvaluation.beforeLogout(), true);
    assert.equal(f.elements.skipStudentEvaluation.textContent, 'Skip and log out');
    f.handlers['skipStudentEvaluation:click'](); assert.equal(f.logout, 1);
    const g = fixture(); g.advance(60);
    const submit = g.handlers['studentEvaluationForm:submit'];
    const event = { preventDefault() {} };
    await Promise.all([submit(event), submit(event)]);
    assert.equal(g.calls, 1); assert.equal(g.elements.studentEvaluationModal.open, false);
    g.advance(700); assert.equal(g.elements.studentEvaluationModal.open, false);
    assert.equal(g.window.studentEvaluation.beforeLogout(), false);
});

test('Escape dismisses without submitting and submit during logout runs cleanup once', async () => {
    const f = fixture(); f.advance(60);
    let prevented = false;
    f.handlers['studentEvaluationModal:cancel']({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true); assert.equal(f.elements.studentEvaluationModal.open, false);
    assert.equal(f.logout, 0);
    f.window.studentEvaluation.beforeLogout();
    await f.handlers['studentEvaluationForm:submit']({ preventDefault() {} });
    assert.equal(f.logout, 1); assert.equal(f.calls, 1);
});
