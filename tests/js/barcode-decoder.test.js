import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { inflateSync } from 'node:zlib';
import bwipjs from 'bwip-js';
import { BarcodeFormat } from '@zxing/library';
import {
    boundsFromResultPoints,
    CameraABarcodeDecoder,
    createFallbackReader,
    normalizeNativeDetections,
    normalizeZxingFormat,
    normalizeZxingResult,
    rgbaToLuminance,
    scaledRegionPixels,
    zxingErrorCategory,
    ZXING_FALLBACK_FORMATS,
    ZXING_DECODE_REGIONS,
    sharpenBarcodeLuminance,
} from '../../resources/js/attendance/barcode-decoder.js';

const video = { videoWidth: 1280, videoHeight: 720 };
const canvas = () => {
    const draws = [];
    const masks = [];
    return {
        width: 0,
        height: 0,
        draws,
        masks,
        getContext: () => ({
            drawImage: (...args) => draws.push(args),
            getImageData: () => ({ data: new Uint8ClampedArray(1280 * 720 * 4).fill(255) }),
            fillRect: (...args) => masks.push(args),
            set fillStyle(value) {},
        }),
    };
};
const zxingResult = ({ text = 'private-value', format = BarcodeFormat.PDF_417, points = [] } = {}) => ({
    getText: () => text,
    getBarcodeFormat: () => format,
    getResultPoints: () => points,
});
const notFound = () => { const error = new Error('ordinary scan miss'); error.name = 'NotFoundException'; return error; };

const paeth = (left, above, upperLeft) => {
    const prediction = left + above - upperLeft;
    const leftDistance = Math.abs(prediction - left);
    const aboveDistance = Math.abs(prediction - above);
    const upperLeftDistance = Math.abs(prediction - upperLeft);
    return leftDistance <= aboveDistance && leftDistance <= upperLeftDistance ? left : (aboveDistance <= upperLeftDistance ? above : upperLeft);
};

const decodeRgbaPng = (png) => {
    const chunks = [];
    let width;
    let height;
    for (let offset = 8; offset < png.length;) {
        const length = png.readUInt32BE(offset);
        const type = png.toString('ascii', offset + 4, offset + 8);
        const data = png.subarray(offset + 8, offset + 8 + length);
        if (type === 'IHDR') {
            width = data.readUInt32BE(0);
            height = data.readUInt32BE(4);
            assert.equal(data[8], 8);
            assert.equal(data[9], 6);
        }
        if (type === 'IDAT') chunks.push(data);
        offset += length + 12;
    }
    const packed = inflateSync(Buffer.concat(chunks));
    const stride = width * 4;
    const pixels = new Uint8ClampedArray(width * height * 4);
    let inputOffset = 0;
    for (let row = 0; row < height; row += 1) {
        const filter = packed[inputOffset];
        inputOffset += 1;
        for (let column = 0; column < stride; column += 1) {
            const raw = packed[inputOffset + column];
            const target = row * stride + column;
            const left = column >= 4 ? pixels[target - 4] : 0;
            const above = row > 0 ? pixels[target - stride] : 0;
            const upperLeft = row > 0 && column >= 4 ? pixels[target - stride - 4] : 0;
            const predictor = [0, left, above, Math.floor((left + above) / 2), paeth(left, above, upperLeft)][filter];
            pixels[target] = (raw + predictor) & 0xff;
        }
        inputOffset += stride;
    }
    return { width, height, pixels };
};

const pixelCanvas = () => {
    const subject = { width: 0, height: 0, pixels: new Uint8ClampedArray() };
    const context = {
        drawImage: (source) => { subject.pixels = new Uint8ClampedArray(source.pixels); },
        getImageData: () => ({ data: subject.pixels }),
        fillRect: (x, y, width, height) => {
            const left = Math.max(0, Math.floor(x));
            const top = Math.max(0, Math.floor(y));
            const right = Math.min(subject.width, Math.ceil(x + width));
            const bottom = Math.min(subject.height, Math.ceil(y + height));
            for (let row = top; row < bottom; row += 1) {
                for (let column = left; column < right; column += 1) {
                    const offset = (row * subject.width + column) * 4;
                    subject.pixels.set([255, 255, 255, 255], offset);
                }
            }
        },
        set fillStyle(value) {},
    };
    subject.getContext = () => context;
    return subject;
};

test('ZXing target formats explicitly include PDF417 and normalize common formats', () => {
    assert.equal(ZXING_FALLBACK_FORMATS.includes(BarcodeFormat.PDF_417), true);
    assert.equal(normalizeZxingFormat(BarcodeFormat.PDF_417), 'pdf417');
    assert.equal(normalizeZxingFormat(BarcodeFormat.QR_CODE), 'qr_code');
    assert.equal(normalizeZxingFormat(BarcodeFormat.CODE_128), 'code_128');
});

test('fallback regions are full frame first and use only two bounded enlarged ROIs', () => {
    assert.deepEqual(ZXING_DECODE_REGIONS.map(({ name }) => name), ['ZXing Full', 'ZXing Center ROI', 'ZXing Secondary ROI']);
    assert.equal(ZXING_DECODE_REGIONS[0].scale, 1);
    assert.equal(ZXING_DECODE_REGIONS.slice(1).every(({ scale }) => scale >= 1.5 && scale <= 2), true);
});

test('native detections retain all safe geometry in the unified result shape', () => {
    const detections = normalizeNativeDetections([
        { rawValue: 'one', format: 'qr_code', boundingBox: { x: 1, y: 2, width: 3, height: 4 } },
        { rawValue: 'two', format: 'code_128', cornerPoints: [{ x: 5, y: 6 }, { x: 9, y: 10 }] },
    ]);
    assert.equal(detections.length, 2);
    assert.deepEqual(detections[0].boundingBox, { x: 1, y: 2, width: 3, height: 4 });
    assert.equal(detections[1].format, 'code_128');
});

test('ZXing points become a tight bounding box and insufficient points fabricate no box', () => {
    const points = [{ getX: () => 20, getY: () => 30 }, { getX: () => 80, getY: () => 35 }, { getX: () => 75, getY: () => 90 }];
    assert.deepEqual(boundsFromResultPoints(points), { x: 20, y: 30, width: 60, height: 60 });
    assert.equal(boundsFromResultPoints([{ getX: () => 1, getY: () => 2 }]), null);
    assert.deepEqual(normalizeZxingResult(zxingResult({ points })), {
        rawValue: 'private-value',
        format: 'pdf417',
        boundingBox: { x: 20, y: 30, width: 60, height: 60 },
    });
});

test('native results take precedence and preserve multiple detections', async () => {
    let fallbackCalls = 0;
    const decoder = new CameraABarcodeDecoder({
        nativeDetector: { detect: async () => [{ rawValue: 'one' }, { rawValue: 'two' }] },
        fallbackReader: { decodeWithState: () => { fallbackCalls += 1; return zxingResult(); } },
        canvas: canvas(),
    });
    const results = await decoder.decode(video);
    assert.equal(results.length, 2);
    assert.equal(fallbackCalls, 0);
    assert.equal(decoder.lastDecoder, 'Native');
});

test('worker fallback returns results without synchronous pixel decoding on the camera thread', async () => {
    const decoder = new CameraABarcodeDecoder({
        workerFallback: async () => ({ detections: [{ rawValue: 'worker-test', format: 'qr_code' }], source: 'ZXing Full', diagnostics: { zxingAttemptSources: ['ZXing Full'] } }),
        fallbackReader: { decodeWithState: () => { throw new Error('Main thread should remain free'); } },
        canvas: canvas(),
    });
    assert.equal((await decoder.decode(video))[0].rawValue, 'worker-test');
});

test('worker startup failure retains the compatible synchronous scanner', async () => {
    const decoder = new CameraABarcodeDecoder({
        workerFallback: async () => { throw new Error('Workers disabled'); },
        fallbackReader: { decodeWithState: () => zxingResult() }, canvas: canvas(),
    });
    assert.equal((await decoder.decode(video)).length, 1);
    assert.equal(decoder.workerFallback, null);
});

test('mild blur sharpening preserves input pixels and strengthens low contrast edges', () => {
    const input = new Uint8ClampedArray([100, 100, 140, 100, 100, 140, 100, 100, 140]);
    const result = sharpenBarcodeLuminance(input, 3, 3);
    assert.equal(input[4], 100);
    assert.equal(result[4] < input[4], true);
});

test('fallback uses one reusable canvas when native is unavailable or empty', async () => {
    const captureCanvas = canvas();
    let fallbackCalls = 0;
    const fallbackReader = { decodeWithState: () => { fallbackCalls += 1; return zxingResult(); } };
    const fallbackOnly = new CameraABarcodeDecoder({ fallbackReader, canvas: captureCanvas });
    assert.equal((await fallbackOnly.decode(video))[0].format, 'pdf417');
    assert.equal(captureCanvas.width, 1280);
    assert.equal(captureCanvas.height, 720);
    assert.equal(captureCanvas.draws.length, 1);

    const nativeEmpty = new CameraABarcodeDecoder({ nativeDetector: { detect: async () => [] }, fallbackReader, canvas: captureCanvas });
    assert.equal((await nativeEmpty.decode(video)).length, 1);
    assert.equal(fallbackCalls, 2);
});

test('ZXing fallback preserves multiple located results from one captured frame', async () => {
    const results = [
        zxingResult({ text: 'one', format: BarcodeFormat.QR_CODE, points: [{ x: 10, y: 10 }, { x: 40, y: 40 }] }),
        zxingResult({ text: 'two', format: BarcodeFormat.PDF_417, points: [{ x: 70, y: 60 }, { x: 120, y: 90 }] }),
    ];
    const captureCanvas = canvas();
    const decoder = new CameraABarcodeDecoder({
        fallbackReader: { decodeWithState: () => { if (results.length === 0) { const error = new Error('done'); error.name = 'NotFoundException'; throw error; } return results.shift(); } },
        canvas: captureCanvas,
    });
    const detections = await decoder.decode(video);
    assert.deepEqual(detections.map(({ rawValue }) => rawValue), ['one', 'two']);
    assert.deepEqual(detections.map(({ format }) => format), ['qr_code', 'pdf417']);
    assert.equal(captureCanvas.draws.length, 1);
    assert.equal(captureCanvas.masks.length, 2);
});

test('full-frame NotFound advances to center ROI and maps scaled points to native coordinates', async () => {
    const dimensions = [];
    let calls = 0;
    const reader = {
        decodeWithState: (bitmap) => {
            dimensions.push([bitmap.getWidth(), bitmap.getHeight()]);
            calls += 1;
            if (calls === 1 || calls === 3) throw notFound();
            return zxingResult({
                text: 'roi-private-value',
                format: BarcodeFormat.QR_CODE,
                points: [{ x: 175, y: 87.5 }, { x: 525, y: 262.5 }],
            });
        },
    };
    const decoder = new CameraABarcodeDecoder({ fallbackReader: reader, canvas: canvas() });
    const detections = await decoder.decode(video);
    assert.deepEqual(dimensions, [[1280, 720], [1568, 882], [1568, 882]]);
    assert.deepEqual(detections[0].boundingBox, { x: 292, y: 158, width: 200, height: 100 });
    assert.equal(decoder.lastDecoder, 'ZXing Center ROI');
    assert.deepEqual(decoder.lastDiagnostics.zxingAttemptSources, ['ZXing Full', 'ZXing Center ROI', 'ZXing Center ROI']);
    assert.equal(JSON.stringify(decoder.diagnostics(video)).includes('roi-private-value'), false);
});

test('decode guard prevents overlapping native or fallback work', async () => {
    let release;
    const pending = new Promise((resolve) => { release = resolve; });
    const decoder = new CameraABarcodeDecoder({
        nativeDetector: { detect: () => pending },
        fallbackReader: { decodeWithState: () => null },
        canvas: canvas(),
    });
    const first = decoder.decode(video);
    assert.deepEqual(await decoder.decode(video), []);
    release([{ rawValue: 'only', format: 'qr_code' }]);
    assert.equal((await first).length, 1);
});

test('native errors fall back and ZXing exception categories remain safe', async () => {
    const decoder = new CameraABarcodeDecoder({
        nativeDetector: { detect: async () => { const error = new Error('camera details'); error.name = 'OperationError'; throw error; } },
        fallbackReader: { decodeWithState: () => zxingResult() },
        canvas: canvas(),
    });
    assert.equal((await decoder.decode(video)).length, 1);
    const diagnostics = decoder.diagnostics(video);
    assert.equal(diagnostics.nativeError, 'OperationError');
    assert.equal(JSON.stringify(diagnostics).includes('private-value'), false);
    assert.equal(zxingErrorCategory({ name: 'NotFoundException' }), 'NotFound');
    assert.equal(zxingErrorCategory({ name: 'FormatException' }), 'Format');
    assert.equal(zxingErrorCategory({ name: 'ChecksumException' }), 'Checksum');
    assert.equal(zxingErrorCategory(new Error('sensitive details')), 'Other');
});

test('fallback waits for a current video frame without fabricating a result', async () => {
    const captureCanvas = canvas();
    const decoder = new CameraABarcodeDecoder({ fallbackReader: { decodeWithState: () => zxingResult() }, canvas: captureCanvas });
    assert.deepEqual(await decoder.decode({ videoWidth: 1280, videoHeight: 720, readyState: 1 }), []);
    assert.equal(captureCanvas.draws.length, 0);
});

test('RGBA pixels use ZXing-compatible luminance and transparent pixels become white', () => {
    assert.deepEqual([...rgbaToLuminance(new Uint8ClampedArray([
        255, 0, 0, 255,
        0, 255, 0, 255,
        0, 0, 255, 255,
        0, 0, 0, 0,
    ]), 4, 1)], [76, 150, 29, 255]);
    assert.throws(() => rgbaToLuminance(new Uint8ClampedArray(3), 1, 1), /RGBA buffer size/);
});

test('scaled ROI extraction preserves native coordinate transform independently of scale', () => {
    const rgba = new Uint8ClampedArray(1280 * 720 * 4).fill(255);
    const input = scaledRegionPixels(rgba, 1280, 720, ZXING_DECODE_REGIONS[1]);
    assert.deepEqual({ width: input.width, height: input.height }, { width: 1568, height: 882 });
    assert.deepEqual(input.transform, { x: 192, y: 108, scaleX: 1.75, scaleY: 1.75 });
    const result = normalizeZxingResult(zxingResult({ points: [{ x: 0, y: 0 }, { x: 1568, y: 882 }] }), input.transform);
    assert.deepEqual(result.boundingBox, { x: 192, y: 108, width: 896, height: 504 });
});

test('expected ZXing misses are empty while unexpected pixel-decoder failures are rethrown', async () => {
    const missing = new Error('ordinary empty frame');
    missing.name = 'NotFoundException';
    const expectedMiss = new CameraABarcodeDecoder({ fallbackReader: { decodeWithState: () => { throw missing; } }, canvas: canvas() });
    assert.deepEqual(await expectedMiss.decode(video), []);
    assert.equal(expectedMiss.lastDiagnostics.zxingErrorCategory, 'NotFound');

    const unexpected = new Error('Could not create a Canvas element.');
    const failed = new CameraABarcodeDecoder({ fallbackReader: { decodeWithState: () => { throw unexpected; } }, canvas: canvas() });
    await assert.rejects(() => failed.decode(video), unexpected);
    assert.equal(failed.lastDiagnostics.zxingErrorCategory, 'Other');
});

test('production fallback bypasses BrowserMultiFormatReader DOM and MediaStream helpers', () => {
    const source = readFileSync(new URL('../../resources/js/attendance/barcode-decoder.js', import.meta.url), 'utf8');
    assert.doesNotMatch(source, /BrowserMultiFormatReader|decodeFromCanvas|decodeFromVideo|MediaStream/);
    assert.match(source, /RGBLuminanceSource/);
    assert.match(source, /HybridBinarizer/);
    assert.match(source, /BinaryBitmap/);
    assert.match(source, /decodeWithState/);
});

test('Camera A requests HD ideals and keeps one controlled decoder call site', () => {
    const attendance = readFileSync(new URL('../../resources/js/attendance-multifactor.js', import.meta.url), 'utf8');
    assert.match(attendance, /openCameraStream\(\{ deviceId: selected, width: 1280, height: 720/);
    assert.equal((attendance.match(/detector\.decode\(video\)/g) || []).length, 1);
    assert.doesNotMatch(attendance, /detector\.detect\(video\)/);
    assert.match(attendance, /usableValues\.length > 1/);
    assert.match(attendance, /usableValues\.length === 1/);
    assert.match(attendance, /setText\(barcodeScannerStatus, 'Decoder error'\)/);
});

for (const fixture of [
    { bcid: 'qrcode', expectedFormat: 'qr_code', text: 'VERIFACEX-QR-PIXEL-TEST' },
    { bcid: 'pdf417', expectedFormat: 'pdf417', text: 'VERIFACEX-PDF417-PIXEL-TEST' },
    { bcid: 'code128', expectedFormat: 'code_128', text: 'A23-01-00095' },
]) {
    test(`real ${fixture.expectedFormat} pixels decode through the Camera A canvas adapter`, async () => {
        const png = await bwipjs.toBuffer({ bcid: fixture.bcid, text: fixture.text, scale: 4, padding: 16, includetext: false });
        const frame = decodeRgbaPng(png);
        const decoder = new CameraABarcodeDecoder({ canvas: pixelCanvas() });
        const detections = await decoder.decode({ ...frame, videoWidth: frame.width, videoHeight: frame.height, readyState: 2 });
        assert.equal(detections[0]?.rawValue, fixture.text);
        assert.equal(detections[0]?.format, fixture.expectedFormat);
        assert.equal(decoder.lastDecoder, 'ZXing Full');
    });
}

test('a relatively small barcode inside a 1280x720 frame is recovered by the production ROI pixel path', async () => {
    const png = await bwipjs.toBuffer({ bcid: 'qrcode', text: 'VERIFACEX-SMALL-ROI-TEST', scale: 2, padding: 8, includetext: false });
    const barcode = decodeRgbaPng(png);
    const frame = { width: 1280, height: 720, pixels: new Uint8ClampedArray(1280 * 720 * 4).fill(255) };
    const left = Math.floor((frame.width - barcode.width) / 2);
    const top = Math.floor((frame.height - barcode.height) / 2);
    for (let row = 0; row < barcode.height; row += 1) {
        const sourceStart = row * barcode.width * 4;
        const targetStart = ((top + row) * frame.width + left) * 4;
        frame.pixels.set(barcode.pixels.subarray(sourceStart, sourceStart + barcode.width * 4), targetStart);
    }

    const pixelReader = createFallbackReader();
    const reader = {
        decodeWithState: (bitmap) => {
            if (bitmap.getWidth() === 1280 && bitmap.getHeight() === 720) throw notFound();
            return pixelReader.decodeWithState(bitmap);
        },
    };
    const decoder = new CameraABarcodeDecoder({ fallbackReader: reader, canvas: pixelCanvas() });
    const detections = await decoder.decode({ ...frame, videoWidth: frame.width, videoHeight: frame.height, readyState: 2 });
    assert.equal(detections[0]?.rawValue, 'VERIFACEX-SMALL-ROI-TEST');
    assert.equal(decoder.lastDecoder, 'ZXing Center ROI');
    assert.equal(detections[0].boundingBox.x >= left - 10, true);
    assert.equal(detections[0].boundingBox.x + detections[0].boundingBox.width <= left + barcode.width + 10, true);
});

test('enhanced detail scan decodes real mildly blurred barcode pixels', async () => {
    const barcode = decodeRgbaPng(await bwipjs.toBuffer({ bcid: 'qrcode', text: 'BLUR-DETAIL-TEST', scale: 4, padding: 12 }));
    const blurred = new Uint8ClampedArray(barcode.pixels);
    for (let y = 1; y < barcode.height - 1; y++) for (let x = 1; x < barcode.width - 1; x++) {
        const offset = (y * barcode.width + x) * 4;
        for (let channel = 0; channel < 3; channel++) {
            let sum = 0;
            for (let dy = -1; dy <= 1; dy++) for (let dx = -1; dx <= 1; dx++) sum += barcode.pixels[offset + (dy * barcode.width + dx) * 4 + channel];
            blurred[offset + channel] = Math.round(sum / 9);
        }
    }
    const frame = { width: 640, height: 480, pixels: new Uint8ClampedArray(640 * 480 * 4).fill(255) };
    const left = Math.floor((640 - barcode.width) / 2);
    const top = Math.floor((480 - barcode.height) / 2);
    for (let row = 0; row < barcode.height; row++) frame.pixels.set(blurred.subarray(row * barcode.width * 4, (row + 1) * barcode.width * 4), ((top + row) * 640 + left) * 4);
    let calls = 0;
    const pixelReader = createFallbackReader();
    const decoder = new CameraABarcodeDecoder({ canvas: pixelCanvas(), fallbackReader: {
        decodeWithState: bitmap => { if (++calls <= 3) throw notFound(); return pixelReader.decodeWithState(bitmap); },
    } });
    decoder.fallbackFrames = 2;
    const results = await decoder.decode({ ...frame, videoWidth: 640, videoHeight: 480, readyState: 2 });
    assert.equal(results[0]?.rawValue, 'BLUR-DETAIL-TEST');
    assert.equal(decoder.lastDecoder, 'ZXing Detail ROI');
});
