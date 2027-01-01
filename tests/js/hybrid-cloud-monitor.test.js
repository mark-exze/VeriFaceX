import assert from 'node:assert/strict';
import test from 'node:test';
import vm from 'node:vm';
import { readFileSync } from 'node:fs';
const code = readFileSync(new URL('../../resources/js/hybrid-cloud-monitor.js', import.meta.url), 'utf8');
const flush = () => new Promise(resolve => setImmediate(resolve));
function fixture(fetch) {
    const elements = Object.fromEntries(['hybridMonitorStatus', 'hybridAttendance', 'hybridOccupancy', 'hybridComparison', 'hybridLastEvent'].map(id => [id, { textContent: '' }]));
    const events = {};
    const document = { hidden: false, getElementById(id) { return id === 'hybridCloudMonitor' ? { dataset: { stateUrl: '/api/occupancy/sessions/1' } } : elements[id]; }, addEventListener(name, fn) { events[name] = fn; } };
    vm.runInNewContext(code, { document, window: { addEventListener(name, fn) { events[name] = fn; } }, fetch, setInterval(fn, ms) { assert.equal(ms, 15000); events.tick = fn; } });
    return { elements, events, document };
}
test('cloud monitoring displays saved counts safely and refreshes after reconnection', async () => {
    let calls = 0;
    const f = fixture(async (url, options) => { calls++; assert.equal(options.credentials, 'same-origin'); return { ok: true, json: async () => ({ comparison: { attendance_count: 2, status: 'occupancy_exceeds_attendance' }, has_occupancy_data: true, current_occupancy: 3, status: 'open', last_synchronized_at: '<not markup>' }) }; });
    await flush();
    assert.equal(f.elements.hybridAttendance.textContent, 2);
    assert.equal(f.elements.hybridOccupancy.textContent, 3);
    assert.equal(f.elements.hybridLastEvent.textContent, '<not markup>');
    f.document.hidden = true; await f.events.tick(); assert.equal(calls, 1);
    f.document.hidden = false; await f.events.online(); assert.equal(calls, 2);
});
test('cloud monitoring reports failures without clearing last known values', async () => {
    const f = fixture(async () => { throw new Error('offline'); });
    await flush();
    assert.match(f.elements.hybridMonitorStatus.textContent, /out of date/);
    assert.equal(f.elements.hybridAttendance.textContent, '');
});
