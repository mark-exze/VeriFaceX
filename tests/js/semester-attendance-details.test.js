import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeAttendanceDetails } from '../../resources/js/semester-attendance-details.js';

class Element extends EventTarget {
    dataset = {};
    children = [];
    textContent = '';
    disabled = false;
    append(child) { this.children.push(child); }
    replaceChildren(...children) { this.children = children; }
    focus(options) { this.focusOptions = options; }
    click() { this.dispatchEvent(new Event('click')); }
}

function fixture(fetcher) {
    const ids = Object.fromEntries(['attendanceDetailsDialog', 'attendanceDetailsRows', 'attendanceDetailsMessage', 'attendanceDetailsPrevious', 'attendanceDetailsNext', 'attendanceDetailsPage', 'attendanceDetailsStudent'].map(id => [id, new Element()]));
    const close = new Element(), opener = new Element(), dialog = ids.attendanceDetailsDialog;
    opener.dataset = { student: 'Test Student', detailsUrl: '/details?sort=term&direction=desc&retention=all' };
    dialog.showModal = () => { dialog.open = true; };
    dialog.close = () => { dialog.open = false; dialog.dispatchEvent(new Event('close')); };
    dialog.querySelector = () => close;
    const root = { getElementById: id => ids[id], querySelectorAll: () => [opener], createElement: () => new Element() };
    const viewport = { scrollX: 0, scrollY: 640, location: { href: 'https://example.test/summary?page=3&sort=term&direction=desc' }, scrollTo(value) { this.restoredScroll = value; } };
    initializeAttendanceDetails(root, viewport, fetcher);
    return { ids, opener, close, dialog, viewport };
}

const tick = () => new Promise(resolve => setImmediate(resolve));
const payload = page => ({ records: [{ date: '2026-11-23', time: '8:00:00 AM', status: 'Present', course: 'IT 101', section: 'BSIT-1A', session: page, room: 'Room 1' }], total: 51, page, last_page: 2, timezone: 'Asia/Manila' });

test('closing attendance details keeps the summary URL and scroll position without reloading it', async () => {
    const requests = [];
    const f = fixture(async (url, options) => { requests.push({url, options}); return {ok: true, json: async () => payload(1)}; });
    const originalUrl = f.viewport.location.href;
    f.opener.click();
    await tick();
    assert.equal(f.ids.attendanceDetailsRows.children.length, 1);
    assert.equal(f.ids.attendanceDetailsRows.children[0].children[2].textContent, 'Present');
    f.close.click();
    assert.equal(f.dialog.open, false);
    assert.equal(f.viewport.location.href, originalUrl);
    assert.deepEqual(f.viewport.restoredScroll, {left: 0, top: 640, behavior: 'instant'});
    assert.deepEqual(f.opener.focusOptions, {preventScroll: true});
    assert.equal(requests.length, 1);
    assert.equal(requests[0].options.signal.aborted, true);
});

test('detail pagination retains academic filters and does not navigate the summary', async () => {
    const requests = [];
    const f = fixture(async url => { requests.push(url); return {ok: true, json: async () => payload(Number(url.searchParams.get('page')))}; });
    f.opener.click(); await tick();
    f.ids.attendanceDetailsNext.click(); await tick();
    assert.equal(requests[1].searchParams.get('page'), '2');
    assert.equal(requests[1].searchParams.get('retention'), 'all');
    assert.equal(requests[1].searchParams.get('direction'), 'desc');
    assert.equal(f.ids.attendanceDetailsNext.disabled, true);
    assert.equal(f.viewport.location.href, 'https://example.test/summary?page=3&sort=term&direction=desc');
});

test('a response arriving after Close cannot repopulate the closed dialog', async () => {
    let resolve;
    const f = fixture(() => new Promise(done => { resolve = done; }));
    f.opener.click(); f.close.click();
    resolve({ok: true, json: async () => payload(1)}); await tick();
    assert.equal(f.ids.attendanceDetailsRows.children.length, 0);
    assert.equal(f.dialog.open, false);
});
