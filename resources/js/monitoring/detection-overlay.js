export const VISUAL_PALETTE = Object.freeze([
    '#22c55e', '#38bdf8', '#f97316', '#e879f9', '#a3e635', '#f43f5e', '#14b8a6', '#facc15',
]);

export const BARCODE_VISUAL_PALETTE = Object.freeze([
    '#facc15', '#fb923c', '#f472b6', '#c084fc', '#2dd4bf', '#60a5fa', '#ef4444', '#84cc16',
]);

export const OBSTRUCTION_COLORS = Object.freeze({ Headwear: '#f97316', Mask: '#ef4444', Eyeglasses: '#0ea5e9', Sunglasses: '#eab308' });

const BARCODE_FORMAT_LABELS = Object.freeze({
    qr_code: 'QR Code',
    code_128: 'Code 128',
    code_39: 'Code 39',
    code_93: 'Code 93',
    ean_13: 'EAN-13',
    ean_8: 'EAN-8',
    upc_a: 'UPC-A',
    upc_e: 'UPC-E',
    itf: 'ITF',
    codabar: 'Codabar',
    data_matrix: 'Data Matrix',
    aztec: 'Aztec',
    pdf417: 'PDF417',
});

export const barcodeFormatLabel = (format) => {
    const normalized = typeof format === 'string' ? format.trim().toLowerCase().slice(0, 40) : '';
    if (!normalized) return 'Barcode';
    if (BARCODE_FORMAT_LABELS[normalized]) return BARCODE_FORMAT_LABELS[normalized];
    const safeWords = normalized.replace(/[^a-z0-9_-]/g, '').split(/[_-]+/).filter(Boolean);
    if (safeWords.length === 0) return 'Barcode';
    const acronyms = new Set(['qr', 'upc', 'ean', 'itf']);
    return safeWords.map((word) => (acronyms.has(word) ? word.toUpperCase() : word.charAt(0).toUpperCase() + word.slice(1))).join(' ');
};

export const usableBarcodeValues = (barcodes) => barcodes
    .map((barcode) => (typeof barcode?.rawValue === 'string' ? barcode.rawValue.trim() : ''))
    .filter(Boolean);

export class ActiveColorAllocator {
    constructor(palette = VISUAL_PALETTE) {
        this.palette = [...new Set(palette)];
        this.assignments = new Map();
        this.generatedIndex = 0;
    }

    clear() {
        this.assignments.clear();
    }

    reconcile(activeKeys) {
        const keys = [...new Set(activeKeys)];
        const active = new Set(keys);
        for (const key of this.assignments.keys()) {
            if (!active.has(key)) this.assignments.delete(key);
        }
        for (const key of keys) {
            if (!this.assignments.has(key)) this.assignments.set(key, this.nextAvailableColor());
        }
        return keys.map((key) => this.assignments.get(key));
    }

    nextAvailableColor() {
        const used = new Set(this.assignments.values());
        const paletteColor = this.palette.find((color) => !used.has(color));
        if (paletteColor) return paletteColor;

        while (true) {
            const hue = (this.generatedIndex * 137.508) % 360;
            this.generatedIndex += 1;
            const color = `hsl(${hue.toFixed(3)} 78% 55%)`;
            if (!used.has(color)) return color;
        }
    }
}

export const barcodeBounds = (barcode) => {
    const box = barcode?.boundingBox;
    if (box && [box.x, box.y, box.width, box.height].every(Number.isFinite)) {
        return [box.x, box.y, box.width, box.height];
    }

    const points = barcode?.cornerPoints;
    if (!Array.isArray(points) || points.length < 2 || !points.every((point) => Number.isFinite(point?.x) && Number.isFinite(point?.y))) return null;
    const xs = points.map((point) => point.x);
    const ys = points.map((point) => point.y);
    const left = Math.min(...xs);
    const top = Math.min(...ys);
    return [left, top, Math.max(...xs) - left, Math.max(...ys) - top];
};

export const drawDetectionBox = (context, bounds, color, label = null) => {
    if (!context || !Array.isArray(bounds) || bounds.length !== 4 || !bounds.every(Number.isFinite)) return;
    context.strokeStyle = color;
    context.lineWidth = 3;
    context.strokeRect(...bounds);
    if (!label) return;
    const [x, y] = bounds;
    context.font = 'bold 14px sans-serif';
    context.fillStyle = color;
    context.fillText(label, x + 4, Math.max(16, y - 7));
};

export const personDisplayBox = (bbox, mode = 'full') => {
    if (mode !== 'center') return bbox;
    const [x, y, width, height] = bbox;
    const size = Math.min(width, height) * 0.3;
    return [x + width / 2 - size / 2, y + height / 2 - size / 2, size, size];
};

export const drawTrackedPeople = (context, tracks, allocator, mode = 'full') => {
    const colors = allocator.reconcile(tracks.map((track) => track.id));
    tracks.forEach((track, index) => drawDetectionBox(context, personDisplayBox(track.bbox, mode), colors[index]));
};

export const drawFaces = (context, detections, labels = []) => {
    const colors = new ActiveColorAllocator().reconcile(detections.map((_, index) => index));
    detections.forEach((result, index) => {
        const box = result?.detection?.box ?? result?.box;
        if (box) drawDetectionBox(context, [box.x, box.y, box.width, box.height], colors[index], labels[index] || `Face ${index + 1}`);
    });
};

const detectedFaceBox = (result) => result?.detection?.box ?? result?.box ?? null;

const faceBoxOverlapRatio = (first, second) => {
    const left = Math.max(first.x, second.x);
    const top = Math.max(first.y, second.y);
    const right = Math.min(first.x + first.width, second.x + second.width);
    const bottom = Math.min(first.y + first.height, second.y + second.height);
    const overlap = Math.max(0, right - left) * Math.max(0, bottom - top);
    const smallerArea = Math.min(first.width * first.height, second.width * second.height);
    return smallerArea > 0 ? overlap / smallerArea : 0;
};

export const matchNamedFaceLabels = (detections, namedFaces, minimumOverlap = 0.25) => {
    const labels = Array(detections.length).fill(null);
    const candidates = [];
    detections.forEach((detection, detectionIndex) => {
        const box = detectedFaceBox(detection);
        if (!box) return;
        namedFaces.forEach((namedFace, namedIndex) => {
            if (namedFace?.label && namedFace?.box) {
                candidates.push({ detectionIndex, namedIndex, box, score: faceBoxOverlapRatio(box, namedFace.box) });
            }
        });
    });

    const assignedDetections = new Set();
    const assignedNames = new Set();
    const trackedNames = [];
    candidates.sort((first, second) => second.score - first.score).forEach((candidate) => {
        if (candidate.score < minimumOverlap
            || assignedDetections.has(candidate.detectionIndex)
            || assignedNames.has(candidate.namedIndex)) return;
        const label = namedFaces[candidate.namedIndex].label;
        labels[candidate.detectionIndex] = label;
        trackedNames.push({ label, box: { ...candidate.box } });
        assignedDetections.add(candidate.detectionIndex);
        assignedNames.add(candidate.namedIndex);
    });

    return { labels, namedFaces: trackedNames };
};

export const drawBarcodes = (context, barcodes) => {
    const colors = new ActiveColorAllocator(BARCODE_VISUAL_PALETTE).reconcile(barcodes.map((_, index) => index));
    barcodes.forEach((barcode, index) => {
        const bounds = barcodeBounds(barcode);
        if (bounds) drawDetectionBox(context, bounds, colors[index], barcodeFormatLabel(barcode.format));
    });
};

const faceBox = detectedFaceBox;

const overlapArea = (first, second) => {
    const left = Math.max(first.x, second.x);
    const top = Math.max(first.y, second.y);
    const right = Math.min(first.x + first.width, second.x + second.width);
    const bottom = Math.min(first.y + first.height, second.y + second.height);
    return Math.max(0, right - left) * Math.max(0, bottom - top);
};

export const obstructionDisplayBounds = (obstruction, faceDetections = []) => {
    const raw = { x: obstruction.x, y: obstruction.y, width: obstruction.width, height: obstruction.height };
    if (obstruction.label === 'Possible obstruction') return [raw.x, raw.y, raw.width, raw.height];
    const face = faceDetections.map(faceBox)
        .filter(Boolean)
        .map((box) => ({ box, overlap: overlapArea(raw, box) }))
        .sort((first, second) => second.overlap - first.overlap)
        .find(({ overlap }) => overlap > 0)?.box;
    // Obstructions are meaningful only when attached to a detected face. This
    // prevents unrelated room objects from producing mask/headwear overlays.
    if (!face) return null;

    const relevant = ['Eyeglasses', 'Sunglasses'].includes(obstruction.label)
        ? { x: face.x + face.width * 0.10, y: face.y + face.height * 0.20, width: face.width * 0.8, height: face.height * 0.40 }
        : obstruction.label === 'Headwear'
        ? { x: face.x + face.width * 0.05, y: face.y - face.height * 0.15, width: face.width * 0.9, height: face.height * 0.52 }
        : { x: face.x + face.width * 0.08, y: face.y + face.height * 0.48, width: face.width * 0.84, height: face.height * 0.52 };
    const left = Math.max(raw.x, relevant.x);
    const top = Math.max(raw.y, relevant.y);
    const right = Math.min(raw.x + raw.width, relevant.x + relevant.width);
    const bottom = Math.min(raw.y + raw.height, relevant.y + relevant.height);

    return right > left && bottom > top
        ? [left, top, right - left, bottom - top]
        : [relevant.x, relevant.y, relevant.width, relevant.height];
};

export const drawObstructions = (context, detections, faceDetections = []) => {
    detections.forEach((detection) => {
        const confidence = Number.isFinite(detection.confidence) ? ` ${Math.round(detection.confidence * 100)}%` : '';
        drawDetectionBox(
            context,
            obstructionDisplayBounds(detection, faceDetections),
            OBSTRUCTION_COLORS[detection.label] || '#ef4444',
            `${detection.label === 'Headwear' ? 'Hat/headwear' : (detection.label || 'Obstruction')}${confidence}`,
        );
    });
};

export const drawCameraAOverlay = (context, faceDetections, barcodeDetections, faceLabels = [], obstructionDetections = []) => {
    drawFaces(context, faceDetections, faceLabels);
    drawBarcodes(context, barcodeDetections);
    drawObstructions(context, obstructionDetections, faceDetections);
};
