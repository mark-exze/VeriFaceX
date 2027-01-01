import test from 'node:test';
import assert from 'node:assert/strict';
import { uniqueEvents, displayTime } from '../../resources/js/admin-live-monitor.js';

test('live feed deduplicates stable record IDs and orders original event timestamps', () => {
    const old = { id: 'verification:1', occurred_at: '2026-10-29T01:00:00Z', received_at: '2026-10-29T02:00:00Z' };
    const recent = { id: 'occupancy:1', occurred_at: '2026-10-29T01:10:00Z' };
    assert.deepEqual(uniqueEvents([old, recent, old]), [recent, old]);
});

test('missing and invalid monitoring timestamps never masquerade as current activity', () => {
    assert.equal(displayTime(null), 'Not recorded');
    assert.equal(displayTime('invalid'), 'Not recorded');
    assert.notEqual(displayTime('2026-10-29T01:00:00Z'), 'Not recorded');
});
