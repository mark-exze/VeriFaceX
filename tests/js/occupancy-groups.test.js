import test from 'node:test';
import assert from 'node:assert/strict';
import { decodePeople, loadPersonDetector } from '../../resources/js/occupancy/person-detector.js';
import { PersonTracker } from '../../resources/js/occupancy/person-tracker.js';
import { minimumCostAssignment } from '../../resources/js/occupancy/track-assignment.js';

const frame = { width: 200, height: 200 };
const person = (x, y = 100) => ({ class: 'person', score: 0.9, bbox: [x - 10, y - 20, 20, 40] });

test('overlapping people survive separately while duplicate boxes and nonpeople are excluded', () => {
    // First two overlap by 43%; the old wrapper's 38% IoU cutoff removed one.
    const scores = new Float32Array([0.9, 0.1, 0.85, 0.1, 0.8, 0.1, 0.1, 0.99]);
    const boxes = new Float32Array([0.1, 0.1, 0.9, 0.6, 0.1, 0.3, 0.9, 0.8, 0.1, 0.11, 0.9, 0.61, 0.1, 0.1, 0.9, 0.6]);
    const detections = decodePeople(scores, boxes, 2, 200, 200);
    assert.equal(detections.length, 2);
    assert.equal(detections.every(person => person.class === 'person'), true);
});

test('global assignment avoids losing a second person when the closest pair strands them', () => {
    assert.deepEqual(minimumCostAssignment([[1, 2, 100, 100], [2, 200, 100, 100]]), [1, 0]);
    assert.deepEqual(minimumCostAssignment([]), []);
});

test('raw overlapping detections produce two distinct crossing events through the full pipeline', () => {
    const tracker = new PersonTracker({ linePositionRatio: 0.6 });
    const scores = new Float32Array([0.9, 0.1, 0.85, 0.1]);
    const boxes = new Float32Array([0.1, 0.1, 0.9, 0.6, 0.1, 0.3, 0.9, 0.8]);
    tracker.update(decodePeople(scores, boxes, 2, 200, 200), frame);
    const moved = Float32Array.from(boxes, (value, index) => index % 2 === 1 ? value + 0.3 : value);
    const result = tracker.update(decodePeople(scores, moved, 2, 200, 200), frame);
    assert.equal(result.events.length, 2);
    assert.equal(result.events.every(event => event.direction === 'IN'), true);
});

test('four people crossing together each emit an entry and an exit', () => {
    const tracker = new PersonTracker();
    const ys = [25, 75, 125, 175];
    tracker.update(ys.map(y => person(65, y)), frame);
    tracker.update(ys.map(y => person(90, y)), frame);
    const entered = tracker.update([...ys].reverse().map(y => person(115, y)), frame);
    assert.equal(entered.events.length, 4);
    assert.equal(new Set(entered.events.map(event => event.trackId)).size, 4);
    assert.equal(entered.events.every(event => event.direction === 'IN'), true);
    const exited = tracker.update(ys.map(y => person(65, y)), frame);
    assert.equal(exited.events.length, 4);
    assert.equal(exited.events.every(event => event.direction === 'OUT'), true);
});

test('consecutive people following the same path keep distinct motion tracks', () => {
    const tracker = new PersonTracker();
    const positions = [[50], [70, 30], [90, 50], [110, 70, 30], [130, 90, 50], [150, 110, 70], [170, 130, 90], [150, 110]];
    const events = positions.flatMap(xs => tracker.update(xs.map(x => person(x)), frame).events);
    assert.equal(events.filter(event => event.direction === 'IN').length, 3);
    assert.equal(events.filter(event => event.direction === 'OUT').length, 0);
    assert.equal(new Set(events.map(event => event.trackId)).size, 3);
});

test('detector releases tensors when graph execution fails', async () => {
    let disposed = false;
    const detector = await loadPersonDetector({
        loadGraphModel: async () => ({ executeAsync: async () => { throw new Error('Lost GPU'); } }),
        tidy: fn => fn(),
        browser: { fromPixels: () => ({}) },
        expandDims: () => ({ dispose: () => { disposed = true; } }),
    }, '/models/people-detection/model.json');
    await assert.rejects(detector.detect(frame), /Lost GPU/);
    assert.equal(disposed, true);
});
