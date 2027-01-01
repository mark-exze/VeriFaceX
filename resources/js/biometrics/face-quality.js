import { descriptorDistance, meanStableDescriptor } from './descriptor-distance.js';

export const FACE_DESCRIPTOR_DETECTOR = Object.freeze({ inputSize: 512, scoreThreshold: 0.5 });

/**
 * Capture-quality guidance only. This is not semantic mask/hat classification,
 * liveness detection, or an attendance security boundary.
 * All ratios are normalized to the current video frame or detected face box.
 */
export const FACE_QUALITY_CONFIG = Object.freeze({
    minimumDetectionScore: 0.75, // Reject uncertain Tiny Face Detector results.
    minimumFaceWidthRatio: 0.22, // Face must occupy at least 22% of frame width.
    minimumFaceHeightRatio: 0.28, // Face must occupy at least 28% of frame height.
    minimumEdgeMarginRatio: 0.025, // Keep the detected box at least 2.5% inside every edge.
    maximumCenterOffsetRatio: 0.28, // Face center may deviate at most 28% of frame dimensions.
    minimumJawSpanRatio: 0.55, // Jaw endpoints must span enough of the detected face width.
    minimumEyeSpanRatio: 0.22, // Outer eye landmarks must be sufficiently separated.
    minimumBrowSpanRatio: 0.28, // Brow endpoints must represent the upper facial region.
    minimumLowerFaceHeightRatio: 0.24, // Nose-to-chin region must remain geometrically usable.
    minimumMouthWidthRatio: 0.14, // Mouth landmarks must have usable horizontal spread.
    minimumMouthToChinRatio: 0.08, // Lower-mouth-to-chin region must remain represented.
    stabilitySamples: 2, // Require two quick acceptable detections to reduce single-frame noise.
    stabilityDelayMs: 80,
    maximumTemporalDescriptorDistance: 0.35,
});

/**
 * Live monitoring may observe a face from farther away than guided enrollment.
 * Keep enrollment's stricter framing rules intact while allowing Camera A to
 * verify a clear, stable face that occupies a smaller portion of the frame.
 */
export const MONITORING_FACE_QUALITY_CONFIG = Object.freeze({
    ...FACE_QUALITY_CONFIG,
    minimumDetectionScore: 0.65,
    minimumFaceWidthRatio: 0.11,
    minimumFaceHeightRatio: 0.15,
    maximumCenterOffsetRatio: 0.48,
});

export const ENROLLMENT_FACE_QUALITY_CONFIG = Object.freeze({
    ...FACE_QUALITY_CONFIG,
    stabilitySamples: 5,
    stabilityDelayMs: 100,
    requiredPose: 'front',
    averageDescriptors: true,
});

export const VERIFICATION_FACE_QUALITY_CONFIG = Object.freeze({
    ...MONITORING_FACE_QUALITY_CONFIG,
    stabilitySamples: 3,
    averageDescriptors: true,
});

export const ENROLLMENT_POSES = Object.freeze([
    { key: 'front', label: 'Face the camera' },
    { key: 'left', label: 'Turn slightly to your left' },
    { key: 'right', label: 'Turn slightly to your right' },
]);

export function evaluateEnrollmentPose(result, expectedPose) {
    const positions = result?.landmarks?.positions;
    if (!Array.isArray(positions) || positions.length !== 68 || !positions.every(finitePoint)) {
        return { acceptable: false, reason: 'landmarks_unreliable', pose: null, yawRatio: null };
    }

    const eyeMidpointX = (positions[36].x + positions[45].x) / 2;
    const eyeSpan = Math.abs(positions[45].x - positions[36].x);
    if (!Number.isFinite(eyeSpan) || eyeSpan <= 0) {
        return { acceptable: false, reason: 'landmarks_unreliable', pose: null, yawRatio: null };
    }

    // Positive image displacement corresponds to the participant turning left.
    const yawRatio = (positions[33].x - eyeMidpointX) / eyeSpan;
    const pose = Math.abs(yawRatio) <= 0.10 ? 'front' : (yawRatio >= 0.14 ? 'left' : (yawRatio <= -0.14 ? 'right' : 'between'));

    return {
        acceptable: pose === expectedPose,
        reason: pose === expectedPose ? null : 'wrong_pose',
        pose,
        yawRatio,
    };
}

const distance = (first, second) => Math.hypot(first.x - second.x, first.y - second.y);
const finitePoint = (point) => point && Number.isFinite(point.x) && Number.isFinite(point.y);

export const qualityMessage = (reason) => ({
    no_face: 'No face detected. Center one face in the camera and try again.',
    multiple_faces: 'Multiple faces detected. Only one participant may be visible.',
    low_detection_score: 'Face detection is unclear. Move closer and improve lighting.',
    face_too_small: 'Move closer to the camera.',
    face_off_center: 'Center your face in the camera.',
    landmarks_unreliable: 'Facial details are unclear. Improve lighting and face the camera directly.',
    face_obstructed: 'Face appears obstructed. Please remove or adjust any mask/hat and try again.',
    descriptor_unavailable: 'Facial details are insufficient for verification. Adjust and try again.',
    unstable_face: 'Keep the same face steady and clear while several frames are checked.',
    wrong_pose: 'Look straight at the camera and keep your face centered.',
}[reason] || 'Face capture quality is insufficient. Please adjust and try again.');

export function evaluateFaceQuality(result, frame, config = FACE_QUALITY_CONFIG) {
    const detection = result?.detection;
    const box = detection?.box;
    const score = detection?.score;
    const frameWidth = Number(frame?.width);
    const frameHeight = Number(frame?.height);

    if (!box || !Number.isFinite(score) || !frameWidth || !frameHeight) {
        return { acceptable: false, reason: 'landmarks_unreliable', metrics: {} };
    }

    const metrics = {
        detectionScore: score,
        faceWidthRatio: box.width / frameWidth,
        faceHeightRatio: box.height / frameHeight,
        leftMarginRatio: box.x / frameWidth,
        topMarginRatio: box.y / frameHeight,
        rightMarginRatio: (frameWidth - box.x - box.width) / frameWidth,
        bottomMarginRatio: (frameHeight - box.y - box.height) / frameHeight,
        centerOffsetXRatio: Math.abs(box.x + box.width / 2 - frameWidth / 2) / frameWidth,
        centerOffsetYRatio: Math.abs(box.y + box.height / 2 - frameHeight / 2) / frameHeight,
    };

    if (metrics.detectionScore < config.minimumDetectionScore) return { acceptable: false, reason: 'low_detection_score', metrics };
    if (metrics.faceWidthRatio < config.minimumFaceWidthRatio || metrics.faceHeightRatio < config.minimumFaceHeightRatio) {
        return { acceptable: false, reason: 'face_too_small', metrics };
    }
    if (Math.min(metrics.leftMarginRatio, metrics.topMarginRatio, metrics.rightMarginRatio, metrics.bottomMarginRatio) < config.minimumEdgeMarginRatio
        || metrics.centerOffsetXRatio > config.maximumCenterOffsetRatio
        || metrics.centerOffsetYRatio > config.maximumCenterOffsetRatio) {
        return { acceptable: false, reason: 'face_off_center', metrics };
    }

    const positions = result?.landmarks?.positions;
    if (!Array.isArray(positions) || positions.length !== 68 || !positions.every(finitePoint)) {
        return { acceptable: false, reason: 'landmarks_unreliable', metrics };
    }

    const paddingX = box.width * 0.15;
    const paddingY = box.height * 0.15;
    if (positions.some((point) => point.x < box.x - paddingX
        || point.x > box.x + box.width + paddingX
        || point.y < box.y - paddingY
        || point.y > box.y + box.height + paddingY)) {
        return { acceptable: false, reason: 'landmarks_unreliable', metrics };
    }

    Object.assign(metrics, {
        jawSpanRatio: distance(positions[0], positions[16]) / box.width,
        eyeSpanRatio: distance(positions[36], positions[45]) / box.width,
        browSpanRatio: distance(positions[17], positions[26]) / box.width,
        lowerFaceHeightRatio: distance(positions[33], positions[8]) / box.height,
        mouthWidthRatio: distance(positions[48], positions[54]) / box.width,
        mouthToChinRatio: distance(positions[57], positions[8]) / box.height,
    });

    const keyRegionsUsable = metrics.jawSpanRatio >= config.minimumJawSpanRatio
        && metrics.eyeSpanRatio >= config.minimumEyeSpanRatio
        && metrics.browSpanRatio >= config.minimumBrowSpanRatio
        && metrics.lowerFaceHeightRatio >= config.minimumLowerFaceHeightRatio
        && metrics.mouthWidthRatio >= config.minimumMouthWidthRatio
        && metrics.mouthToChinRatio >= config.minimumMouthToChinRatio;
    if (!keyRegionsUsable) return { acceptable: false, reason: 'face_obstructed', metrics };

    const descriptor = Array.from(result?.descriptor || []);
    if (descriptor.length !== 128 || descriptor.some((value) => !Number.isFinite(value))) {
        return { acceptable: false, reason: 'descriptor_unavailable', metrics };
    }

    return { acceptable: true, reason: null, metrics };
}

export async function captureQualitySequence(detect, frame, config = FACE_QUALITY_CONFIG, onDetections = null) {
    let acceptedDetection = null;
    const descriptors = [];

    for (let sample = 0; sample < config.stabilitySamples; sample += 1) {
        const detections = await detect();
        onDetections?.(detections);
        if (detections.length === 0) return { acceptable: false, reason: 'no_face', metrics: {} };
        if (detections.length > 1) return { acceptable: false, reason: 'multiple_faces', metrics: {} };

        const quality = evaluateFaceQuality(detections[0], frame, config);
        if (!quality.acceptable) return quality;
        if (config.requiredPose && !evaluateEnrollmentPose(detections[0], config.requiredPose).acceptable) {
            return { acceptable: false, reason: 'wrong_pose', metrics: {} };
        }
        descriptors.push(Array.from(detections[0].descriptor));
        if (!meanStableDescriptor(descriptors, config.maximumTemporalDescriptorDistance)) {
            return { acceptable: false, reason: 'unstable_face', metrics: {} };
        }
        acceptedDetection = detections[0];

        if (sample + 1 < config.stabilitySamples) {
            await new Promise((resolve) => globalThis.setTimeout(resolve, config.stabilityDelayMs));
        }
    }

    return { acceptable: true, reason: null, metrics: {}, detection: acceptedDetection,
        descriptor: config.averageDescriptors ? meanStableDescriptor(descriptors, config.maximumTemporalDescriptorDistance) : acceptedDetection.descriptor };
}

export async function captureQualityCandidatesSequence(detect, frame, config = FACE_QUALITY_CONFIG, onDetections = null) {
    let acceptedDetections = [];
    let singleFaceOnly = true;
    const singleFaceDescriptors = [];

    for (let sample = 0; sample < config.stabilitySamples; sample += 1) {
        const detections = await detect();
        const previousDetections = acceptedDetections;
        acceptedDetections = detections
            .map((detection) => ({ detection, quality: evaluateFaceQuality(detection, frame, config) }))
            .filter(({ quality }) => quality.acceptable)
            .map(({ detection }) => detection)
            .slice(0, 5);
        if (sample > 0) {
            const available = new Set(previousDetections);
            acceptedDetections = acceptedDetections.filter(detection => {
                let closest = null;
                let best = config.maximumTemporalDescriptorDistance ?? 0.35;
                for (const previous of available) {
                    const separation = descriptorDistance(detection.descriptor, previous.descriptor);
                    if (separation <= best) { closest = previous; best = separation; }
                }
                if (closest) available.delete(closest);
                return Boolean(closest);
            });
        }
        onDetections?.(acceptedDetections);

        if (detections.length === 0) return { acceptable: false, reason: 'no_face', detections: [] };
        if (acceptedDetections.length === 0) return { acceptable: false, reason: sample > 0 ? 'unstable_face' : 'face_quality', detections: [] };
        singleFaceOnly = singleFaceOnly && detections.length === 1 && acceptedDetections.length === 1;
        if (singleFaceOnly) {
            singleFaceDescriptors.push(Array.from(acceptedDetections[0].descriptor));
            if (!meanStableDescriptor(singleFaceDescriptors, config.maximumTemporalDescriptorDistance)) {
                return { acceptable: false, reason: 'unstable_face', detections: [] };
            }
        }
        if (sample + 1 < config.stabilitySamples) {
            await new Promise((resolve) => globalThis.setTimeout(resolve, config.stabilityDelayMs));
        }
    }

    // Group captures retain separate descriptors; never average different people.
    return { acceptable: true, reason: null, detections: acceptedDetections,
        descriptors: singleFaceOnly && config.averageDescriptors
            ? [meanStableDescriptor(singleFaceDescriptors, config.maximumTemporalDescriptorDistance)]
            : acceptedDetections.map(detection => detection.descriptor) };
}
