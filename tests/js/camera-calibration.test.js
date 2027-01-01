import test from 'node:test';
import assert from 'node:assert/strict';
import { PersonTracker } from '../../resources/js/occupancy/person-tracker.js';
import { cameraZoomRange, applyCameraZoom } from '../../resources/js/cameras/camera-zoom.js';
import { rotatedFrameSize, renderCameraFrame } from '../../resources/js/occupancy/camera-frame.js';

test('camera rotation keeps portrait and landscape dimensions consistent with detection', () => {
    assert.deepEqual(rotatedFrameSize(640, 480, 0), { width: 640, height: 480 });
    assert.deepEqual(rotatedFrameSize(640, 480, 90), { width: 480, height: 640 });
    assert.deepEqual(rotatedFrameSize(640, 480, 180), { width: 640, height: 480 });
    assert.deepEqual(rotatedFrameSize(640, 480, 270), { width: 480, height: 640 });
    const calls = [];
    const context = Object.fromEntries(['save', 'restore', 'clearRect', 'translate', 'rotate', 'drawImage'].map(method => [method, (...args) => calls.push([method, ...args])]));
    const canvas = { getContext: () => context };
    const video = { videoWidth: 640, videoHeight: 480 };
    assert.equal(renderCameraFrame(video, canvas, 90), true);
    assert.equal(canvas.width, 480);
    assert.equal(canvas.height, 640);
    assert.deepEqual(calls.find(call => call[0] === 'translate'), ['translate', 240, 320]);
    assert.deepEqual(calls.find(call => call[0] === 'rotate'), ['rotate', Math.PI / 2]);
    assert.equal(renderCameraFrame({ videoWidth: 0, videoHeight: 0 }, canvas), false);
});

test('slow crossing retains its starting side until minimum movement is reached', () => {
    const tracker = new PersonTracker({ lineOrientation: 'horizontal', lineDeadZoneRatio: 0.01, minimumCrossingMovementRatio: 0.08 });
    tracker.update([person(80, 47)], frame);
    assert.deepEqual(tracker.update([person(80, 52)], frame).events, []);
    assert.equal(tracker.update([person(80, 56)], frame).events[0].direction, 'IN');
});

const person = (x, y) => ({ class: 'person', score: 0.9, bbox: [x - 5, y - 5, 10, 10] });
const frame = { width: 200, height: 100 };

test('portrait fills its frame with centered cropping and vertical is the default', () => {
    const calls = [];
    const context = Object.fromEntries(['save', 'restore', 'clearRect', 'translate', 'rotate', 'drawImage'].map(method => [method, (...args) => calls.push([method, ...args])]));
    const canvas = { getContext: () => context };
    renderCameraFrame({ videoWidth: 640, videoHeight: 480 }, canvas, 0, '9/16');
    assert.equal(canvas.width, 270);
    assert.equal(canvas.height, 480);
    assert.deepEqual(calls.find(call => call[0] === 'translate'), ['translate', 135, 240]);
    const tracker = new PersonTracker({ maximumAssociationDistanceRatio: 1 });
    assert.equal(tracker.config.lineOrientation, 'vertical');
    tracker.update([person(60, 40)], frame);
    assert.equal(tracker.update([person(140, 40)], frame).events[0].direction, 'IN');
});

test('vertical crossings use frame width and support reversed entry direction', () => {
    for (const reverseDirection of [false, true]) {
        const tracker = new PersonTracker({ lineOrientation: 'vertical', reverseDirection, maximumAssociationDistanceRatio: 1 });
        tracker.update([person(60, 40)], frame);
        assert.equal(tracker.update([person(140, 40)], frame).events[0].direction, reverseDirection ? 'OUT' : 'IN');
        assert.equal(tracker.update([person(60, 40)], frame).events[0].direction, reverseDirection ? 'IN' : 'OUT');
    }
});

test('vertical line ignores motion along the line and reset prevents calibration crossings', () => {
    const tracker = new PersonTracker({ lineOrientation: 'vertical', maximumAssociationDistanceRatio: 1 });
    tracker.update([person(60, 20)], frame);
    assert.deepEqual(tracker.update([person(60, 80)], frame).events, []);
    tracker.config.linePositionRatio = 0.25;
    tracker.reset();
    assert.deepEqual(tracker.update([person(60, 80)], frame).events, []);
});

test('horizontal reversed direction counts top to bottom as exit', () => {
    const tracker = new PersonTracker({ lineOrientation: 'horizontal', reverseDirection: true, maximumAssociationDistanceRatio: 1 });
    tracker.update([person(80, 25)], frame);
    assert.equal(tracker.update([person(80, 75)], frame).events[0].direction, 'OUT');
});

test('hardware zoom validates capabilities and applies the actual supported minimum', async () => {
    let applied;
    const track = { getCapabilities: () => ({ zoom: { min: 0.5, max: 3, step: 0.25 } }), applyConstraints: async (value) => { applied = value; }, getSettings: () => ({ zoom: 0.5 }) };
    assert.deepEqual(cameraZoomRange(track), { min: 0.5, max: 3, step: 0.25 });
    assert.equal(await applyCameraZoom(track, 0.5), 0.5);
    assert.deepEqual(applied, { advanced: [{ zoom: 0.5 }] });
    await assert.rejects(applyCameraZoom(track, -1));
    await assert.rejects(applyCameraZoom(track, Number.NaN));
    assert.equal(cameraZoomRange({}), null);
    assert.equal(cameraZoomRange({ getCapabilities: () => { throw new Error('Unsupported'); } }), null);
    await assert.rejects(applyCameraZoom({}, 1));
});
