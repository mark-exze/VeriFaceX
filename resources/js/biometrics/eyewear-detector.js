// FaceAttribNet independently predicts glasses and sunglasses on a detected face.
// Ordinary corrective glasses are advisory, not grounds to reject attendance.
const SIZE = 128;
const MINIMUM = 0.85;

export function eyewearPrediction(probabilities, box) {
    if (probabilities?.length !== 5 || !Array.from(probabilities).every(value => Number.isFinite(value) && value >= 0 && value <= 1)) return null;
    const sunglasses = probabilities[4] >= MINIMUM;
    if (!sunglasses && probabilities[2] < MINIMUM) return null;
    return {
        classId: sunglasses ? 3 : 2,
        label: sunglasses ? 'Sunglasses' : 'Eyeglasses',
        confidence: sunglasses ? probabilities[4] : probabilities[2],
        x: box.x + box.width * 0.12, y: box.y + box.height * 0.22,
        width: box.width * 0.76, height: box.height * 0.35,
    };
}

export function createEyewearDetector(modelUrl) {
    let runtime, sessionPromise;
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = SIZE;
    const context = canvas.getContext('2d', { willReadFrequently: true });
    const load = () => sessionPromise ??= (async () => {
        runtime = await import('onnxruntime-web/webgpu');
        runtime.env.wasm.numThreads = 1;
        return runtime.InferenceSession.create(modelUrl, { executionProviders: ['wasm'] });
    })().catch(error => { sessionPromise = null; throw error; });
    const classify = async (source, box) => {
        if (!box || ![box.x, box.y, box.width, box.height].every(Number.isFinite) || box.width <= 0 || box.height <= 0) return null;
        const frameWidth = source.videoWidth || source.width;
        const frameHeight = source.videoHeight || source.height;
        const x = Math.max(0, box.x), y = Math.max(0, box.y);
        const width = Math.min(frameWidth, box.x + box.width) - x, height = Math.min(frameHeight, box.y + box.height) - y;
        if (width < 32 || height < 32) return null;
        const scale = Math.min(SIZE / width, SIZE / height);
        const w = Math.floor(width * scale), h = Math.floor(height * scale);
        context.fillStyle = '#000'; context.fillRect(0, 0, SIZE, SIZE);
        context.drawImage(source, x, y, width, height, Math.floor((SIZE - w) / 2), Math.floor((SIZE - h) / 2), w, h);
        const pixels = context.getImageData(0, 0, SIZE, SIZE).data;
        const plane = SIZE * SIZE, data = new Float32Array(plane * 3);
        for (let i = 0; i < plane; i++) {
            for (let channel = 0; channel < 3; channel++) data[channel * plane + i] = pixels[i * 4 + channel] / 255;
        }
        const session = await load();
        const tensor = new runtime.Tensor('float32', data, [1, 3, SIZE, SIZE]);
        try {
            const output = await session.run({ image: tensor });
            try { return eyewearPrediction(output.probability.data, box); }
            finally { for (const result of Object.values(output)) result.dispose(); }
        } finally { tensor.dispose(); }
    };
    return { load, classify };
}
