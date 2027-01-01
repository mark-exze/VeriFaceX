import test from 'node:test';
import assert from 'node:assert/strict';
import {initializeFilterForms} from '../../resources/js/filter-forms.js';

function fixture(from = '', to = '') {
    const events = {};
    const field = (name, value, type = 'date') => ({name, value, type, disabled: false, addEventListener(event, fn) { this[event] = fn; }, setCustomValidity(message) { this.error = message; }});
    const fields = [field('date_from', from), field('date_to', to), field('page', '4', 'hidden'), field('available_page', '2', 'hidden'), field('offering_id', '8', 'hidden'), field('per_page', '25', 'hidden')];
    fields.namedItem = name => fields.find(f => f.name === name);
    const form = {dataset: {}, elements: fields, addEventListener: (event, fn) => { events[event] = fn; }, checkValidity: () => !fields[1].error, reportValidity() { this.reported = true; }};
    return {form, fields, events, root: {querySelectorAll: () => [form]}};
}

test('filter date boundaries reject reversed ranges and clear after correction', () => {
    const f = fixture('2026-11-08', '2026-11-01');
    initializeFilterForms(f.root);
    assert.equal(f.fields[1].min, '2026-11-08');
    assert.match(f.fields[1].error, /end date/);
    let stopped = false;
    f.events.submit({preventDefault: () => { stopped = true; }});
    assert(stopped && f.form.reported);
    f.fields[1].value = '2026-11-09';
    f.fields[1].input();
    assert.equal(f.fields[1].error, '');
});

test('applying filters resets pagination without discarding report or offering context', () => {
    const f = fixture();
    initializeFilterForms(f.root);
    initializeFilterForms(f.root);
    f.events.submit({preventDefault() { assert.fail('valid form'); }});
    assert(f.fields[2].disabled && f.fields[3].disabled);
    assert.equal(f.fields[4].disabled, false);
    assert.equal(f.fields[5].disabled, false);
});
