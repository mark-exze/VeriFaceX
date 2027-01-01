import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import { createModelPreparation } from '../../resources/js/biometrics/model-preparation.js';

const source = readFileSync(new URL('../../resources/js/facial-enrollment.js', import.meta.url), 'utf8')
    .replace(/^import .*;\r?\n/gm, '');

function scannerFixture(checked = true, portrait = false) {
    let resolveCamera;
    let requestedConstraints;
    const elements = new Map();
    const element = id => {
        if (!elements.has(id)) elements.set(id, {
            dataset: {}, style: {}, handlers: {}, classList: { toggle() {} },
            addEventListener(type, handler) { this.handlers[type] = handler; },
            getContext: () => ({ clearRect() {} }),
            setAttribute() {}, removeAttribute() {}, focus() { this.focused = true; },
            showModal() { this.open = true; }, close() { this.open = false; },
        });
        return elements.get(id);
    };
    const trigger = element('trigger');
    trigger.dataset = { enrollmentUrl: '/synthetic-enrollment', studentName: 'Synthetic Student' };
    element('selfEnrollmentConsent').checked = checked;
    const document = {
        body: { style: { overflow: 'auto' } },
        getElementById: element,
        querySelectorAll: selector => selector === '[data-enroll-student]' ? [trigger] : [],
    };
    vm.runInNewContext(source, {
        document, window: { addEventListener() {}, setTimeout() {}, matchMedia: () => ({ matches: portrait }) },
        navigator: { mediaDevices: { getUserMedia: constraints => {
            requestedConstraints = constraints;
            return new Promise(resolve => { resolveCamera = resolve; });
        } } },
        createObstructionDetector: () => ({}),
        createModelPreparation,
        ENROLLMENT_POSES: [{ label: 'Front' }, { label: 'Left' }, { label: 'Right' }],
    });
    return { element, trigger, document, constraints: () => requestedConstraints, resolve: stream => resolveCamera(stream) };
}

test('dedicated scanner opens as a modal and Escape cancels pending camera permission safely', async () => {
    const fixture = scannerFixture();
    const opening = fixture.trigger.handlers.click();
    const dialog = fixture.element('enrollModal');
    assert.equal(dialog.open, true);
    assert.equal(fixture.document.body.style.overflow, 'hidden');
    let prevented = false;
    dialog.handlers.cancel({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(dialog.open, false);
    assert.equal(dialog.style.display, 'none');
    assert.equal(fixture.document.body.style.overflow, 'auto');
    let stopped = 0;
    fixture.resolve({ getTracks: () => [{ stop() { stopped += 1; } }] });
    await opening;
    assert.equal(stopped, 1);
    assert.equal(fixture.element('enrollmentVideo').srcObject, null);
    assert.equal(fixture.element('captureSample').disabled, true);
});

test('student consent gate applies to keyboard-triggered scanner actions', async () => {
    const fixture = scannerFixture(false);
    await fixture.trigger.handlers.click();
    assert.equal(fixture.element('enrollModal').open, undefined);
    assert.equal(fixture.element('selfEnrollmentConsent').focused, true);
});

test('Cancel button closes the scanner without leaving a pending stream active', async () => {
    const fixture = scannerFixture();
    const opening = fixture.trigger.handlers.click();
    fixture.element('cancelEnrollment').handlers.click();
    let stopped = false;
    fixture.resolve({ getTracks: () => [{ stop() { stopped = true; } }] });
    await opening;
    assert.equal(stopped, true);
    assert.equal(fixture.element('enrollModal').open, false);
});

test('portrait phones request a taller front camera frame while desktops retain landscape', async () => {
    for (const portrait of [true, false]) {
        const fixture = scannerFixture(true, portrait);
        const opening = fixture.trigger.handlers.click();
        const request = fixture.constraints();
        assert.equal(request.video.width.ideal, portrait ? 720 : 960);
        assert.equal(request.video.height.ideal, portrait ? 960 : 720);
        assert.equal(request.video.aspectRatio.ideal, portrait ? 3 / 4 : 4 / 3);
        assert.equal(request.video.facingMode, 'user');
        fixture.element('cancelEnrollment').handlers.click();
        fixture.resolve({ getTracks: () => [{ stop() {} }] });
        await opening;
    }
});
