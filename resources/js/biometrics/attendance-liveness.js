export const LIVENESS_MODEL = 'anti-spoof-mn3-v1';
export const LIVENESS_MINIMUM = 0.90;
const SIZE = 128;
const MEAN = [151.2405, 119.5950, 107.8395];
const SCALE = [63.0105, 56.4570, 55.0035];

export function normalizeFacePixels(pixels) {
    if (pixels.length !== SIZE * SIZE * 4) throw new Error('Invalid face crop');
    const plane = SIZE * SIZE;
    const data = new Float32Array(plane * 3);
    for (let i = 0; i < plane; i++) {
        for (let channel = 0; channel < 3; channel++) data[channel * plane + i] = (pixels[i * 4 + channel] - MEAN[channel]) / SCALE[channel];
    }
    return data;
}

export function readLivenessProbability(output) {
    if (output?.length !== 2 || !Array.from(output).every(value => Number.isFinite(value) && value >= 0 && value <= 1)
        || Math.abs(output[0] + output[1] - 1) > 0.01) throw new Error('Invalid liveness model output');
    return output[0];
}

export function createPassiveLivenessDetector(modelUrl) {
    let sessionPromise, runtime;
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = SIZE;
    const context = canvas.getContext('2d', { willReadFrequently: true });
    const run = async (session, data) => {
        const tensor = new runtime.Tensor('float32', data, [1, 3, SIZE, SIZE]);
        try {
            const output = await session.run({ actual_input_1: tensor });
            try { return readLivenessProbability(output.output1.data); }
            finally { for (const result of Object.values(output)) result.dispose(); }
        } finally { tensor.dispose(); }
    };
    const load = () => sessionPromise ??= (async () => {
        runtime = await import('onnxruntime-web/webgpu');
        runtime.env.wasm.numThreads = 1;
        const session = await runtime.InferenceSession.create(modelUrl, { executionProviders: ['wasm'] });
        await run(session, new Float32Array(3 * SIZE * SIZE));
        return session;
    })().catch(error => { sessionPromise = null; throw error; });
    const classify = async (frame, box) => {
        const { x, y, width, height } = box;
        if (![x, y, width, height].every(Number.isFinite) || width <= 0 || height <= 0 || x < 0 || y < 0
            || x + width > frame.width || y + height > frame.height) throw new Error('Incomplete face crop');
        context.drawImage(frame, x, y, width, height, 0, 0, SIZE, SIZE);
        const data = normalizeFacePixels(context.getImageData(0, 0, SIZE, SIZE).data);
        return run(await load(), data);
    };
    return { load, classify };
}
