import assert from 'node:assert/strict';
import test from 'node:test';
import { boxIou, decodeYoloOutput, isBlockingObstruction, nonMaximumSuppression, obstructionMatchesFace, obstructionMessage, stableObstructionDetections } from '../../resources/js/biometrics/obstruction-detector.js';
import { eyewearPrediction } from '../../resources/js/biometrics/eyewear-detector.js';
import { readFileSync } from 'node:fs';
import { createHash } from 'node:crypto';

test('decodes YOLOv8 channel-first mask and headwear predictions', () => {
    const candidates = 2;
    const data = new Float32Array([
        320, 100, 320, 100, 200, 40, 160, 40,
        0.8, 0.1, 0.2, 0.9,
    ]);
    const detections = decodeYoloOutput(data, [1, 6, candidates], { scale: 1, padX: 0, padY: 0 });
    assert.equal(detections.length, 2);
    assert.equal(detections[0].label, 'Mask');
    assert.equal(detections[1].label, 'Headwear');
});

test('does not turn negative YOLO background scores into false 50 percent detections', () => {
    const candidates = 3;
    const data = new Float32Array([
        100, 200, 300, 100, 200, 300, 50, 50, 50, 50, 50, 50,
        -0.001, -8, 0.02, -0.002, -10, 0.03,
    ]);

    const detections = decodeYoloOutput(data, [1, 6, candidates], { scale: 1, padX: 0, padY: 0 });

    assert.deepEqual(detections, []);
});

test('uses strict class thresholds to reject confident-looking hair and uncovered-face errors', () => {
    const candidates = 2;
    const data = new Float32Array([
        100, 300, 100, 300, 80, 80, 80, 80,
        0.79, 0.1, 0.05, 0.79,
    ]);

    const detections = decodeYoloOutput(data, [1, 6, candidates], { scale: 1, padX: 0, padY: 0 });

    assert.deepEqual(detections, []);
});

test('requires an obstruction to persist in the same location across frames', () => {
    const previous = [{ classId: 1, label: 'Mask', confidence: 0.91, x: 100, y: 100, width: 80, height: 70 }];
    const stable = { classId: 1, label: 'Mask', confidence: 0.93, x: 104, y: 102, width: 82, height: 68 };
    const random = { classId: 0, label: 'Headwear', confidence: 0.92, x: 400, y: 300, width: 40, height: 40 };

    assert.deepEqual(stableObstructionDetections(previous, [stable, random]), [stable]);
    assert.deepEqual(stableObstructionDetections([], [stable]), []);
});

test('suppresses overlapping detections only within the same class', () => {
    const first = { classId: 0, confidence: 0.9, x: 10, y: 10, width: 100, height: 100 };
    const duplicate = { ...first, confidence: 0.7, x: 12 };
    const mask = { ...first, classId: 1, confidence: 0.8 };
    assert.ok(boxIou(first, duplicate) > 0.9);
    assert.equal(nonMaximumSuppression([duplicate, mask, first]).length, 2);
});

test('associates an obstruction with its nearby face and formats guidance', () => {
    const face = { x: 200, y: 100, width: 200, height: 260 };
    const mask = { label: 'Mask', x: 245, y: 220, width: 110, height: 90 };
    const distant = { label: 'Headwear', x: 5, y: 5, width: 40, height: 30 };
    assert.equal(obstructionMatchesFace(mask, face), true);
    assert.equal(obstructionMatchesFace(distant, face), false);
    assert.equal(obstructionMessage([mask]), 'mask detected. Remove the obstruction and try again.');
});

test('eyewear distinguishes corrective glasses and sunglasses without guessing an obstruction', () => {
    const box = { x: 10, y: 20, width: 120, height: 160 };
    const glasses = eyewearPrediction([0.8, 0.9, 0.92, 0.02, 0.01], box);
    const sunglasses = eyewearPrediction([0.2, 0.2, 0.91, 0.01, 0.96], box);
    assert.equal(glasses.label, 'Eyeglasses');
    assert.equal(isBlockingObstruction(glasses), false);
    assert.equal(sunglasses.label, 'Sunglasses');
    assert.equal(isBlockingObstruction(sunglasses), true);
    assert.equal(eyewearPrediction([0.9, 0.9, 0.2, 0.9, 0.1], box), null);
    assert.match(obstructionMessage([{ label: 'Headwear' }, { label: 'Mask' }]), /hat\/headwear and mask/);
});

test('bundled eyewear model has the pinned checksum and expected ONNX outputs', async () => {
    const bytes = readFileSync(new URL('../../public/models/obstruction-detection/face-attrib-net.onnx', import.meta.url));
    assert.equal(createHash('sha256').update(bytes).digest('hex'), '1bf7c6453bec2fb28e0830f3a76dceb9ffd020124f87b28da5355940a7bc6e48');
    const ort = await import('onnxruntime-web');
    ort.env.wasm.numThreads = 1;
    const session = await ort.InferenceSession.create(bytes, { executionProviders: ['wasm'] });
    const input = new ort.Tensor('float32', new Float32Array(3 * 128 * 128), [1, 3, 128, 128]);
    const output = await session.run({ image: input });
    assert.equal(output.probability.data.length, 5);
    assert.ok(Array.from(output.probability.data).every(value => Number.isFinite(value) && value >= 0 && value <= 1));
    input.dispose(); output.probability.dispose(); await session.release();
});
