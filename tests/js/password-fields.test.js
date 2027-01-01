import test from 'node:test';
import assert from 'node:assert/strict';
import {enhancePasswordFields} from '../../resources/js/password-fields.js';

function fixture(count = 1) {
    const buttons = [];
    const inputs = Array.from({length: count}, () => {
        const handlers = {};
        const wrapper = {classList: {contains: () => true, add() {}}, append: button => buttons.push(button)};
        return {
            type: 'password', dataset: {}, parentElement: wrapper,
            addEventListener: (event, handler) => { handlers[event] = handler; },
            reset: () => handlers['password-visibility-reset'](),
            ownerDocument: {createElement: () => {
                const attrs = {}, events = {};
                return {attrs, setAttribute: (key, value) => { attrs[key] = value; }, addEventListener: (event, handler) => { events[event] = handler; }, click: () => events.click()};
            }},
        };
    });
    return {inputs, buttons, root: {querySelectorAll: () => inputs}};
}

test('hidden passwords have a closed eyelid; visible passwords have an open eye', () => {
    const f = fixture();
    enhancePasswordFields(f.root);
    const button = f.buttons[0];
    assert.match(button.innerHTML, /M3 8c2 4/);
    assert.doesNotMatch(button.innerHTML, /<circle/);
    assert.equal(button.attrs['aria-label'], 'Show password');
    assert.equal(button.attrs['aria-pressed'], 'false');
    button.click();
    assert.equal(f.inputs[0].type, 'text');
    assert.match(button.innerHTML, /<circle/);
    assert.match(button.innerHTML, /M5 9 3 6m6 1-1-3m7 3 1-3m3 5 2-3/);
    assert.doesNotMatch(button.innerHTML, /M3 8c2 4/);
    assert.equal(button.attrs['aria-label'], 'Hide password');
    assert.equal(button.attrs['aria-pressed'], 'true');
    button.click();
    assert.equal(f.inputs[0].type, 'password');
    assert.match(button.innerHTML, /M3 8c2 4/);
});

test('each password control is independent and reset restores the closed eye', () => {
    const f = fixture(3);
    enhancePasswordFields(f.root);
    enhancePasswordFields(f.root);
    assert.equal(f.buttons.length, 3);
    f.buttons[1].click();
    assert.deepEqual(f.inputs.map(input => input.type), ['password', 'text', 'password']);
    f.inputs[1].reset();
    assert.equal(f.inputs[1].type, 'password');
    assert.match(f.buttons[1].innerHTML, /M3 8c2 4/);
    assert.equal(f.buttons[1].attrs['aria-pressed'], 'false');
});
