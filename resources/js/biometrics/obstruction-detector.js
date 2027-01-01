let runtimePromise;
const loadRuntime = () => runtimePromise ??= import('onnxruntime-web/webgpu').then((runtime) => {
    runtime.env.wasm.numThreads = 1;
    return runtime;
}).catch((error) => {
    runtimePromise = null;
    throw error;
});

export const OBSTRUCTION_CLASSES = Object.freeze(['Headwear', 'Mask']);
export const OBSTRUCTION_CONFIG = Object.freeze({
    inputSize: 640,
    confidenceThreshold: 0.80,
    confidenceThresholds: Object.freeze({ Headwear: 0.80, Mask: 0.80 }),
    iouThreshold: 0.45,
});

const intersection = (first, second) => {
    const left = Math.max(first.x, second.x);
    const top = Math.max(first.y, second.y);
    const right = Math.min(first.x + first.width, second.x + second.width);
    const bottom = Math.min(first.y + first.height, second.y + second.height);
    return Math.max(0, right - left) * Math.max(0, bottom - top);
};

export const boxIou = (first, second) => {
    const overlap = intersection(first, second);
    const union = first.width * first.height + second.width * second.height - overlap;
    return union > 0 ? overlap / union : 0;
};

export const obstructionMatchesFace = (obstruction, face) => {
    const centerX = obstruction.x + obstruction.width / 2;
    const centerY = obstruction.y + obstruction.height / 2;
    const expanded = {
        x: face.x - face.width * 0.2,
        y: face.y - face.height * 0.3,
        width: face.width * 1.4,
        height: face.height * 1.45,
    };
    return (centerX >= expanded.x && centerX <= expanded.x + expanded.width
        && centerY >= expanded.y && centerY <= expanded.y + expanded.height)
        || intersection(obstruction, expanded) / Math.max(1, obstruction.width * obstruction.height) >= 0.35;
};

export function nonMaximumSuppression(detections, threshold = OBSTRUCTION_CONFIG.iouThreshold) {
    const pending = [...detections].sort((a, b) => b.confidence - a.confidence);
    const accepted = [];
    while (pending.length) {
        const candidate = pending.shift();
        accepted.push(candidate);
        for (let index = pending.length - 1; index >= 0; index -= 1) {
            if (pending[index].classId === candidate.classId && boxIou(pending[index], candidate) > threshold) pending.splice(index, 1);
        }
    }
    return accepted;
}

export const stableObstructionDetections = (previous, current, minimumIou = 0.25) => current.filter((detection) => previous.some((candidate) => (
    candidate.classId === detection.classId && boxIou(candidate, detection) >= minimumIou
)));

export function decodeYoloOutput(data, dimensions, transform, config = OBSTRUCTION_CONFIG) {
    const channels = dimensions[1];
    const candidates = dimensions[2];
    if (channels !== 4 + OBSTRUCTION_CLASSES.length) throw new Error(`Unexpected obstruction model output: ${dimensions.join('x')}`);
    const detections = [];
    for (let index = 0; index < candidates; index += 1) {
        const scores = OBSTRUCTION_CLASSES.map((_, classId) => {
            const value = data[(4 + classId) * candidates + index];
            // Ultralytics YOLOv8 ONNX exports already contain post-sigmoid
            // class probabilities. Applying sigmoid again turns tiny negative
            // background noise into ~50% confidence and floods the overlay.
            return Number.isFinite(value) ? Math.min(1, Math.max(0, value)) : 0;
        });
        const confidence = Math.max(...scores);
        const classId = scores.indexOf(confidence);
        const label = OBSTRUCTION_CLASSES[classId];
        const confidenceThreshold = config.confidenceThresholds?.[label] ?? config.confidenceThreshold;
        if (confidence < confidenceThreshold) continue;
        const centerX = data[index];
        const centerY = data[candidates + index];
        const width = data[2 * candidates + index];
        const height = data[3 * candidates + index];
        if (!Number.isFinite(centerX) || !Number.isFinite(centerY)
            || !Number.isFinite(width) || !Number.isFinite(height)
            || width <= 2 || height <= 2
            || width > config.inputSize * 1.25 || height > config.inputSize * 1.25) continue;
        detections.push({
            classId,
            label,
            confidence,
            x: Math.max(0, (centerX - width / 2 - transform.padX) / transform.scale),
            y: Math.max(0, (centerY - height / 2 - transform.padY) / transform.scale),
            width: width / transform.scale,
            height: height / transform.scale,
        });
    }
    return nonMaximumSuppression(detections, config.iouThreshold);
}

export function createObstructionDetector(modelUrl, config = OBSTRUCTION_CONFIG) {
    let sessionPromise = null;
    let inferencePromise = null;
    let previousDetections = [];
    let ort;
    const canvas = document.createElement('canvas');
    canvas.width = config.inputSize;
    canvas.height = config.inputSize;
    const context = canvas.getContext('2d', { willReadFrequently: true });
    const load = () => {
        if (!sessionPromise) {
            sessionPromise = (async () => {
                ort = await loadRuntime();
                if (navigator.gpu) {
                    try {
                        return await ort.InferenceSession.create(modelUrl, { executionProviders: ['webgpu'] });
                    } catch {
                        // Older devices and drivers retain the portable WASM fallback.
                    }
                }
                return ort.InferenceSession.create(modelUrl, { executionProviders: ['wasm'] });
            })().catch((error) => {
                sessionPromise = null;
                throw error;
            });
        }
        return sessionPromise;
    };
    const detectNow = async (source) => {
        const session = await load();
        const width = source.videoWidth || source.naturalWidth || source.width;
        const height = source.videoHeight || source.naturalHeight || source.height;
        const scale = Math.min(config.inputSize / width, config.inputSize / height);
        const drawWidth = Math.round(width * scale);
        const drawHeight = Math.round(height * scale);
        const padX = Math.floor((config.inputSize - drawWidth) / 2);
        const padY = Math.floor((config.inputSize - drawHeight) / 2);
        context.fillStyle = '#727272';
        context.fillRect(0, 0, config.inputSize, config.inputSize);
        context.drawImage(source, padX, padY, drawWidth, drawHeight);
        const pixels = context.getImageData(0, 0, config.inputSize, config.inputSize).data;
        const tensorData = new Float32Array(3 * config.inputSize * config.inputSize);
        const plane = config.inputSize * config.inputSize;
        for (let index = 0; index < plane; index += 1) {
            tensorData[index] = pixels[index * 4] / 255;
            tensorData[plane + index] = pixels[index * 4 + 1] / 255;
            tensorData[plane * 2 + index] = pixels[index * 4 + 2] / 255;
        }
        const inputName = session.inputNames[0];
        const output = await session.run({ [inputName]: new ort.Tensor('float32', tensorData, [1, 3, config.inputSize, config.inputSize]) });
        const result = output[session.outputNames[0]];
        return decodeYoloOutput(result.data, result.dims, { scale, padX, padY }, config);
    };
    const detect = (source) => {
        if (!inferencePromise) inferencePromise = detectNow(source).finally(() => { inferencePromise = null; });
        return inferencePromise;
    };
    const detectStable = async (source) => {
        const current = await detect(source);
        const stable = stableObstructionDetections(previousDetections, current);
        previousDetections = current;
        return stable;
    };
    return { load, detect, detectStable };
}

export const obstructionMessage = (detections) => {
    const labels = [...new Set(detections.map(({ label }) => ({ Headwear: 'hat/headwear', Mask: 'mask', Eyeglasses: 'eyeglasses', Sunglasses: 'sunglasses' })[label] || 'possible obstruction'))];
    if (labels.length === 1 && labels[0] === 'eyeglasses') return 'Eyeglasses detected. Adjust them if they obscure the eyes and try again.';
    return labels.length ? `${labels.join(' and ')} detected. Remove the obstruction and try again.` : null;
};

export const isBlockingObstruction = (detection) => detection.label !== 'Eyeglasses';
