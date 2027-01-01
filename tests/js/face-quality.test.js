import assert from 'node:assert/strict';
import test from 'node:test';
import { captureQualityCandidatesSequence, captureQualitySequence, evaluateEnrollmentPose, evaluateFaceQuality, FACE_QUALITY_CONFIG, MONITORING_FACE_QUALITY_CONFIG, ENROLLMENT_FACE_QUALITY_CONFIG, VERIFICATION_FACE_QUALITY_CONFIG } from '../../resources/js/biometrics/face-quality.js';
import { descriptorDistance, meanStableDescriptor } from '../../resources/js/biometrics/descriptor-distance.js';

const frame = { width: 640, height: 480 };

function cleanDetection(overrides = {}) {
    const positions = Array.from({ length: 68 }, () => ({ x: 320, y: 220 }));
    Object.assign(positions[0], { x: 220, y: 250 });
    Object.assign(positions[16], { x: 420, y: 250 });
    Object.assign(positions[17], { x: 265, y: 165 });
    Object.assign(positions[26], { x: 375, y: 165 });
    Object.assign(positions[33], { x: 320, y: 220 });
    Object.assign(positions[36], { x: 275, y: 190 });
    Object.assign(positions[45], { x: 365, y: 190 });
    Object.assign(positions[48], { x: 290, y: 275 });
    Object.assign(positions[54], { x: 350, y: 275 });
    Object.assign(positions[57], { x: 320, y: 300 });
    Object.assign(positions[8], { x: 320, y: 350 });

    return {
        detection: { score: 0.92, box: { x: 200, y: 80, width: 240, height: 300 } },
        landmarks: { positions },
        descriptor: new Float32Array(128).fill(0.01),
        ...overrides,
    };
}

function resizeDetection(detection, box) {
    const previous = detection.detection.box;
    detection.landmarks.positions = detection.landmarks.positions.map((point) => ({
        x: box.x + ((point.x - previous.x) / previous.width) * box.width,
        y: box.y + ((point.y - previous.y) / previous.height) * box.height,
    }));
    detection.detection.box = box;
    return detection;
}

test('acceptable centered unobstructed geometry passes', () => {
    assert.deepEqual(evaluateFaceQuality(cleanDetection(), frame).reason, null);
    assert.equal(evaluateFaceQuality(cleanDetection(), frame).acceptable, true);
});

test('enrollment pose requires front, then distinct slight-left and slight-right angles', () => {
    const front = cleanDetection();
    assert.equal(evaluateEnrollmentPose(front, 'front').acceptable, true);

    const left = cleanDetection();
    left.landmarks.positions[33].x = 335;
    assert.equal(evaluateEnrollmentPose(left, 'left').acceptable, true);
    assert.equal(evaluateEnrollmentPose(left, 'right').acceptable, false);

    const right = cleanDetection();
    right.landmarks.positions[33].x = 305;
    assert.equal(evaluateEnrollmentPose(right, 'right').acceptable, true);
    assert.equal(evaluateEnrollmentPose(right, 'front').acceptable, false);
});

test('low detector score fails', () => {
    const detection = cleanDetection();
    detection.detection.score = 0.5;
    assert.equal(evaluateFaceQuality(detection, frame).reason, 'low_detection_score');
});

test('too-small face fails', () => {
    const detection = cleanDetection();
    detection.detection.box = { x: 290, y: 200, width: 80, height: 90 };
    assert.equal(evaluateFaceQuality(detection, frame).reason, 'face_too_small');
});

test('monitoring accepts a clear centered face from farther away without weakening enrollment capture', () => {
    const detection = resizeDetection(cleanDetection(), { x: 280, y: 195, width: 80, height: 90 });

    assert.equal(evaluateFaceQuality(detection, frame, FACE_QUALITY_CONFIG).reason, 'face_too_small');
    assert.equal(evaluateFaceQuality(detection, frame, MONITORING_FACE_QUALITY_CONFIG).acceptable, true);
});

test('edge-clipped face fails', () => {
    const detection = cleanDetection();
    detection.detection.box.x = 0;
    assert.equal(evaluateFaceQuality(detection, frame).reason, 'face_off_center');
});

test('obstruction-like lower-face geometry fails', () => {
    const detection = cleanDetection();
    detection.landmarks.positions[48] = { x: 315, y: 275 };
    detection.landmarks.positions[54] = { x: 325, y: 275 };
    detection.landmarks.positions[57] = { x: 320, y: 340 };
    assert.equal(evaluateFaceQuality(detection, frame).reason, 'face_obstructed');
});

test('missing or malformed landmarks fail safely', () => {
    const detection = cleanDetection({ landmarks: { positions: [{ x: 1, y: 1 }] } });
    assert.equal(evaluateFaceQuality(detection, frame).reason, 'landmarks_unreliable');
});

test('capture sequence exposes its existing detections for visual rendering without another inference', async () => {
    const result = cleanDetection();
    let inferenceCalls = 0;
    const rendered = [];
    const outcome = await captureQualitySequence(
        async () => { inferenceCalls += 1; return [result]; },
        frame,
        { ...FACE_QUALITY_CONFIG, stabilitySamples: 1, stabilityDelayMs: 0 },
        (detections) => rendered.push(detections),
    );
    assert.equal(outcome.acceptable, true);
    assert.equal(inferenceCalls, 1);
    assert.equal(rendered.length, inferenceCalls);
    assert.equal(rendered[0][0], result);
});

test('verification candidate sequence retains multiple acceptable faces for server-side matching', async () => {
    const first = cleanDetection();
    const second = cleanDetection();
    second.descriptor = new Float32Array(128).fill(0.02);

    const outcome = await captureQualityCandidatesSequence(
        async () => [first, second],
        frame,
        { ...FACE_QUALITY_CONFIG, stabilitySamples: 1, stabilityDelayMs: 0 },
    );

    assert.equal(outcome.acceptable, true);
    assert.equal(outcome.detections.length, 2);
    assert.equal(outcome.detections[1], second);
});

test('stable face candidates survive reordering across capture frames', async () => {
    const owner = cleanDetection();
    const bystander = cleanDetection();
    bystander.descriptor = new Float32Array(128).fill(0.5);
    let sample = 0;
    const result = await captureQualityCandidatesSequence(async () => ++sample === 1 ? [owner, bystander] : [bystander, owner], frame, { ...MONITORING_FACE_QUALITY_CONFIG, stabilityDelayMs: 0 });
    assert.equal(result.acceptable, true);
    assert.deepEqual(result.detections, [bystander, owner]);
});

test('a different face appearing in the last frame does not satisfy stability', async () => {
    const first = cleanDetection();
    const second = cleanDetection();
    second.descriptor = new Float32Array(128).fill(0.8);
    let sample = 0;
    const result = await captureQualityCandidatesSequence(async () => ++sample === 1 ? [first] : [second], frame, { ...MONITORING_FACE_QUALITY_CONFIG, stabilityDelayMs: 0 });
    assert.equal(result.acceptable, false);
    assert.equal(result.reason, 'unstable_face');
});

test('front-only enrollment averages five consistent frames and leaves source descriptors intact', async () => {
    const faces = [0.038, 0.042, 0.04, 0.037, 0.043].map(value => cleanDetection({ descriptor: new Float32Array(128).fill(value) }));
    let index = 0;
    const result = await captureQualitySequence(async () => [faces[index++]], frame, { ...ENROLLMENT_FACE_QUALITY_CONFIG, stabilityDelayMs: 0 });
    assert(result.acceptable);
    assert.equal(index, 5);
    assert.equal(result.descriptor.length, 128);
    assert(Math.abs(result.descriptor[0] - 0.04) < 0.000001);
    assert.equal(result.detection, faces[4]);
    assert.notEqual(result.descriptor, faces[4].descriptor);
    assert(Math.abs(faces[4].descriptor[0] - 0.043) < 0.000001);
});

test('every enrollment frame must be frontal and belong to the same stable face', async () => {
    const side = cleanDetection();
    side.landmarks.positions[33].x = 345;
    let index = 0;
    const pose = await captureQualitySequence(async () => [++index === 3 ? side : cleanDetection()], frame, { ...ENROLLMENT_FACE_QUALITY_CONFIG, stabilityDelayMs: 0 });
    assert.equal(pose.reason, 'wrong_pose');
    index = 0;
    const identity = await captureQualitySequence(async () => [cleanDetection({ descriptor: new Float32Array(128).fill(++index === 2 ? 0.8 : 0.01) })], frame, { ...ENROLLMENT_FACE_QUALITY_CONFIG, stabilityDelayMs: 0 });
    assert.equal(identity.reason, 'unstable_face');
});

test('single-face verification smooths bounded frame noise without normalizing the model scale', async () => {
    const faces = [0.035, 0.04, 0.045].map(value => cleanDetection({ descriptor: new Float32Array(128).fill(value) }));
    let index = 0;
    const result = await captureQualityCandidatesSequence(async () => [faces[index++]], frame, { ...VERIFICATION_FACE_QUALITY_CONFIG, stabilityDelayMs: 0 });
    assert(result.acceptable);
    const reference = new Float32Array(128);
    assert(descriptorDistance(reference, faces[2].descriptor) > 0.48);
    assert(descriptorDistance(reference, result.descriptors[0]) < 0.48);
    assert(descriptorDistance(new Float32Array(128).fill(0.2), result.descriptors[0]) > 0.48);
});

test('group verification preserves separate descriptors through three reordered frames', async () => {
    const faces = [0.01, 0.1, 0.2, 0.3, 0.4].map(value => cleanDetection({ descriptor: new Float32Array(128).fill(value) }));
    let index = 0;
    const result = await captureQualityCandidatesSequence(async () => ++index % 2 ? faces : [...faces].reverse(), frame, { ...VERIFICATION_FACE_QUALITY_CONFIG, stabilityDelayMs: 0 });
    assert(result.acceptable);
    assert.equal(result.detections.length, 5);
    assert.deepEqual(result.descriptors, faces.map(face => face.descriptor));
});

test('temporal averaging rejects malformed descriptors and gradual identity drift', () => {
    assert.equal(meanStableDescriptor([]), null);
    assert.equal(meanStableDescriptor([Array(127).fill(0)]), null);
    assert.equal(meanStableDescriptor([Array(128).fill('0')]), null);
    assert.equal(meanStableDescriptor([Array(128).fill(NaN)]), null);
    assert.equal(meanStableDescriptor([0, 0.025, 0.05].map(value => new Float32Array(128).fill(value))), null);
});
