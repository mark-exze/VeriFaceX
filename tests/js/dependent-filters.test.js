import test from 'node:test';
import assert from 'node:assert/strict';
import { clearChildFilters, initializeDependentFilters } from '../../resources/js/dependent-filters.js';

const tick = () => new Promise(resolve => setImmediate(resolve));
function fixture() {
    const fields = [
        { name: 'date_from', tagName: 'INPUT', value: '2026-11-10' },
        { name: 'program', tagName: 'SELECT', value: 'BSIT', options: [] },
        { name: 'year_level', tagName: 'SELECT', value: '4', options: [] },
        { name: 'offering_ids[]', tagName: 'SELECT', multiple: true, options: [{value: '1', selected: true}] },
        { name: 'per_page', tagName: 'SELECT', value: '25', options: [] },
    ];
    fields.namedItem = name => fields.find(field => field.name === name);
    fields.forEach(field => { field.replaceChildren = (...options) => { field.options = options; }; });
    const handlers = {};
    const form = { elements: fields, dataset: { dependentFilters: 'faces', filterUrl: '/filter-options' },
        append(status) { this.status = status; }, setAttribute() {}, removeAttribute() {},
        addEventListener(name, callback) { handlers[name] = callback; } };
    return { form, fields, handlers };
}

test('changing a parent clears single and multiple children without changing pagination or dates', () => {
    const {form, fields} = fixture();
    clearChildFilters(form, ['date_from', 'program', 'year_level', 'offering_ids[]'], 'program');
    assert.equal(fields[0].value, '2026-11-10');
    assert.equal(fields[1].value, 'BSIT');
    assert.equal(fields[2].value, '');
    assert.equal(fields[3].options[0].selected, false);
    assert.equal(fields[4].value, '25');
});

test('dependent choices discard stale responses, preserve selected values and report failures', async () => {
    const originals = Object.fromEntries(['document', 'location', 'FormData', 'Option', 'fetch'].map(key => [key, globalThis[key]]));
    const requests = [];
    try {
        globalThis.document = { createElement: () => ({setAttribute() {}}) };
        globalThis.location = { href: 'https://example.test/portal' };
        globalThis.FormData = class { constructor(form) { this.form = form; } *[Symbol.iterator]() { for (const field of this.form.elements) if (!field.multiple) yield [field.name, field.value]; } };
        globalThis.Option = class { constructor(text, value) { this.textContent = text; this.value = value; } };
        globalThis.fetch = () => new Promise(resolve => requests.push(resolve));
        const {form, fields, handlers} = fixture();
        initializeDependentFilters(form);
        let blocked = false;
        handlers.submit({preventDefault() { blocked = true; }});
        assert(blocked);
        handlers.change({target: fields[1], stopImmediatePropagation() {}});
        assert.equal(fields[2].value, '');
        requests[1]({ok: true, json: async () => ({order: ['program', 'year_level'], options: {year_level: [{value: '2', label: 'Year 2'}]}, selected: {year_level: '2'}})});
        await tick();
        requests[0]({ok: true, json: async () => ({order: [], options: {year_level: []}, selected: {}})});
        await tick();
        assert.equal(fields[2].value, '2');
        assert.equal(fields[2].options[1].textContent, 'Year 2');
        handlers.change({target: fields[1], stopImmediatePropagation() {}});
        requests[2]({ok: false});
        await tick();
        assert.match(form.status.textContent, /could not load/);
    } finally {
        for (const [key, value] of Object.entries(originals)) globalThis[key] = value;
    }
});
