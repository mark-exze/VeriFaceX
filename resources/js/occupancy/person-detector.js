import { loadOccupancyGraph } from './model-loader.js';

// The bundled SSD graph returns COCO class scores (person is column zero)
// and normalized [top, left, bottom, right] boxes. Keep confidence separate
// from overlap suppression, unlike coco-ssd 2.2.3's detect() wrapper.
export function decodePeople(scores, boxes, classCount, width, height, minimumScore = 0.38, overlapThreshold = 0.6, limit = 40) {
    const candidates = [];
    for (let index = 0; index < boxes.length / 4; index += 1) {
        const score = scores[index * classCount];
        if (!Number.isFinite(score) || score < minimumScore) continue;
        const [top, left, bottom, right] = boxes.subarray
            ? boxes.subarray(index * 4, index * 4 + 4)
            : boxes.slice(index * 4, index * 4 + 4);
        const x = Math.max(0, Math.min(1, left)) * width;
        const y = Math.max(0, Math.min(1, top)) * height;
        const w = Math.max(0, Math.min(1, right) * width - x);
        const h = Math.max(0, Math.min(1, bottom) * height - y);
        if (w > 0 && h > 0) candidates.push({ class: 'person', score, bbox: [x, y, w, h] });
    }
    candidates.sort((a, b) => b.score - a.score);
    const people = [];
    for (const candidate of candidates) {
        const [x, y, w, h] = candidate.bbox;
        const duplicate = people.some(({ bbox: [px, py, pw, ph] }) => {
            const intersection = Math.max(0, Math.min(x + w, px + pw) - Math.max(x, px))
                * Math.max(0, Math.min(y + h, py + ph) - Math.max(y, py));
            return intersection / (w * h + pw * ph - intersection) > overlapThreshold;
        });
        if (!duplicate) people.push(candidate);
        if (people.length >= limit) break;
    }
    return people;
}

export async function loadPersonDetector(tf, modelUrl, signal) {
    const model = await loadOccupancyGraph(tf, modelUrl, signal);
    return {
        async detect(frame, limit = 40, minimumScore = 0.38) {
            const input = tf.tidy(() => tf.expandDims(tf.browser.fromPixels(frame)));
            let outputs;
            try {
                outputs = await model.executeAsync(input);
                const [scoreTensor, boxTensor] = outputs;
                if (scoreTensor.shape.length !== 3 || boxTensor.shape.at(-1) !== 4
                    || scoreTensor.shape[1] * 4 !== boxTensor.size) {
                    throw new Error('Unsupported people-detection model output.');
                }
                const [scores, boxes] = await Promise.all([scoreTensor.data(), boxTensor.data()]);
                return decodePeople(scores, boxes, scoreTensor.shape[2], frame.width, frame.height, minimumScore, 0.6, limit);
            } finally {
                input.dispose();
                if (outputs) tf.dispose(outputs);
            }
        },
        dispose() { model.dispose(); },
    };
}
