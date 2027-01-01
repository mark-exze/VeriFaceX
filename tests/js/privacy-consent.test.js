import test from 'node:test';
import assert from 'node:assert/strict';
import {enhancePrivacyConsent} from '../../resources/js/privacy-consent.js';

test('consent requires every checkbox and responds to unchecking and restored page state', () => {
    const handlers = {}, pageHandlers = {};
    const checks = Array.from({length: 3}, () => ({checked: false}));
    const button = {attrs: {}, setAttribute(key, value) { this.attrs[key] = value; }}, progress = {};
    const form = {
        querySelectorAll: () => checks,
        querySelector: selector => selector === '[data-consent-confirm]' ? button : progress,
        addEventListener: (event, callback) => { handlers[event] = callback; },
    };
    const previousWindow = globalThis.window;
    globalThis.window = {addEventListener: (event, callback) => { pageHandlers[event] = callback; }};
    try {
        enhancePrivacyConsent({querySelectorAll: () => [form], querySelector: () => null});
        assert.equal(button.attrs['aria-disabled'], 'true');
        checks[0].checked = checks[1].checked = true;
        handlers.change();
        assert.equal(button.attrs['aria-disabled'], 'true');
        let prevented = false;
        handlers.submit({preventDefault: () => { prevented = true; }});
        assert.equal(prevented, true);
        checks[2].checked = true;
        handlers.input();
        assert.equal(button.attrs['aria-disabled'], 'false');
        button.attrs['aria-disabled'] = 'true';
        handlers.submit({preventDefault: () => { throw new Error('Complete consent must submit'); }});
        assert.equal(button.attrs['aria-disabled'], 'false');
        checks[1].checked = false;
        pageHandlers.pageshow();
        assert.equal(button.attrs['aria-disabled'], 'true');
        assert.equal(progress.textContent, '2 of 3 statements confirmed.');
    } finally {
        globalThis.window = previousWindow;
    }
});

test('consent overlay is moved outside the portal before its background is made inert', () => {
    const previousDocument = globalThis.document;
    const background = {tagName: 'DIV', contains: () => false};
    const script = {tagName: 'SCRIPT', contains: () => false};
    let focused = false;
    const dialog = {focus: () => { focused = true; }, addEventListener() {}};
    const overlay = {inert: true, contains: node => node === overlay, querySelector: () => dialog};
    let appended;
    globalThis.document = {body: {style: {}, children: [background, script, overlay], append: node => { appended = node; }}};
    try {
        enhancePrivacyConsent({querySelectorAll: () => [], querySelector: () => overlay});
        assert.equal(appended, overlay);
        assert.equal(overlay.inert, false);
        assert.equal(background.inert, true);
        assert.equal(script.inert, undefined);
        assert.equal(focused, true);
    } finally {
        globalThis.document = previousDocument;
    }
});
