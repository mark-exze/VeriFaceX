import test from 'node:test';
import assert from 'node:assert/strict';
import { renderCameraFrame } from '../../resources/js/occupancy/camera-frame.js';
import { PersonTracker } from '../../resources/js/occupancy/person-tracker.js';
import { personDisplayBox, drawTrackedPeople, ActiveColorAllocator } from '../../resources/js/monitoring/detection-overlay.js';

const person = (x, y = 50) => ({ class: 'person', score: 0.9, bbox: [x - 10, y - 20, 20, 40] });
const frame = { width: 100, height: 100 };

test('reordered detections retain the closest identities instead of swapping people', () => {
    const tracker = new PersonTracker();
    const initial = tracker.update([person(40), person(80)], frame);
    const next = tracker.update([person(60), person(42)], frame);
    assert.deepEqual(next.tracks.map(track => track.id), [initial.tracks[1].id, initial.tracks[0].id]);
    assert.deepEqual(next.events, []);
});

test('entry and exit survive brief missing detections and do not repeat while stationary', () => {
    const tracker = new PersonTracker();
    tracker.update([person(35)], frame);
    tracker.update([], frame);
    assert.equal(tracker.update([person(65)], frame).events[0].direction, 'IN');
    assert.deepEqual(tracker.update([person(65)], frame).events, []);
    tracker.update([], frame);
    assert.equal(tracker.update([person(35)], frame).events[0].direction, 'OUT');
});

test('center display box keeps the same centroid and leaves full body tracking intact', () => {
    const bbox = [10, 20, 80, 180];
    const center = personDisplayBox(bbox, 'center');
    assert.deepEqual(center, [38, 98, 24, 24]);
    assert.equal(personDisplayBox(bbox, 'full'), bbox);
    const calls = [];
    const track = { id: 1, bbox };
    drawTrackedPeople({ strokeRect: (...args) => calls.push(args) }, [track], new ActiveColorAllocator(), 'center');
    assert.deepEqual(calls, [center]);
    assert.deepEqual(track.bbox, [10, 20, 80, 180]);
});

test('bounded analysis preserves rotated crop geometry for high resolution webcams', () => {
    for (const rotation of [0, 90, 180, 270]) {
        const calls = [];
        const context = Object.fromEntries(['save', 'restore', 'clearRect', 'translate', 'rotate', 'drawImage'].map(name => [name, (...args) => calls.push([name, ...args])]));
        const canvas = { getContext: () => context };
        renderCameraFrame({ videoWidth: 1920, videoHeight: 1080 }, canvas, rotation, 'original', 640);
        assert.equal(Math.max(canvas.width, canvas.height), 640);
        assert.equal(Math.min(canvas.width, canvas.height), 360);
        const image = calls.find(call => call[0] === 'drawImage');
        assert.deepEqual(image.slice(2), [-320, -180, 640, 360]);
    }
});
