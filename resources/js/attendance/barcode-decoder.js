import {
    BarcodeFormat,
    BinaryBitmap,
    ChecksumException,
    DecodeHintType,
    FormatException,
    HybridBinarizer,
    MultiFormatReader,
    NotFoundException,
    RGBLuminanceSource,
} from '@zxing/library';
import { barcodeFormats } from './camera-a-state.js';

export const ZXING_FALLBACK_FORMATS = Object.freeze([
    BarcodeFormat.PDF_417,
    BarcodeFormat.QR_CODE,
    BarcodeFormat.DATA_MATRIX,
    BarcodeFormat.AZTEC,
    BarcodeFormat.CODE_128,
    BarcodeFormat.CODE_39,
    BarcodeFormat.CODE_93,
    BarcodeFormat.CODABAR,
    BarcodeFormat.EAN_13,
    BarcodeFormat.EAN_8,
    BarcodeFormat.ITF,
    BarcodeFormat.UPC_A,
    BarcodeFormat.UPC_E,
]);

export const ZXING_DECODE_REGIONS = Object.freeze([
    Object.freeze({ name: 'ZXing Full', xRatio: 0, yRatio: 0, widthRatio: 1, heightRatio: 1, scale: 1 }),
    Object.freeze({ name: 'ZXing Center ROI', xRatio: 0.15, yRatio: 0.15, widthRatio: 0.7, heightRatio: 0.7, scale: 1.75 }),
    Object.freeze({ name: 'ZXing Secondary ROI', xRatio: 0.1, yRatio: 0.2, widthRatio: 0.8, heightRatio: 0.6, scale: 1.75 }),
]);

const ZXING_FORMAT_NAMES = Object.freeze({
    [BarcodeFormat.PDF_417]: 'pdf417',
    [BarcodeFormat.QR_CODE]: 'qr_code',
    [BarcodeFormat.DATA_MATRIX]: 'data_matrix',
    [BarcodeFormat.AZTEC]: 'aztec',
    [BarcodeFormat.CODE_128]: 'code_128',
    [BarcodeFormat.CODE_39]: 'code_39',
    [BarcodeFormat.CODE_93]: 'code_93',
    [BarcodeFormat.CODABAR]: 'codabar',
    [BarcodeFormat.EAN_13]: 'ean_13',
    [BarcodeFormat.EAN_8]: 'ean_8',
    [BarcodeFormat.ITF]: 'itf',
    [BarcodeFormat.UPC_A]: 'upc_a',
    [BarcodeFormat.UPC_E]: 'upc_e',
});

export const normalizeZxingFormat = (format) => ZXING_FORMAT_NAMES[format]
    ?? String(BarcodeFormat[format] ?? format ?? '').toLowerCase().replace(/_+/g, '_');

export const boundsFromResultPoints = (points) => {
    const normalized = (points ?? []).map((point) => ({
        x: Number(point?.getX?.() ?? point?.x),
        y: Number(point?.getY?.() ?? point?.y),
    })).filter((point) => Number.isFinite(point.x) && Number.isFinite(point.y));
    if (normalized.length < 2) return null;
    const xs = normalized.map((point) => point.x);
    const ys = normalized.map((point) => point.y);
    const left = Math.min(...xs);
    const top = Math.min(...ys);
    return { x: left, y: top, width: Math.max(...xs) - left, height: Math.max(...ys) - top };
};

export const normalizeNativeDetections = (detections) => detections.map((detection) => ({
    rawValue: detection.rawValue,
    format: detection.format,
    boundingBox: detection.boundingBox,
    cornerPoints: detection.cornerPoints,
}));

export const normalizeZxingResult = (result, transform = null) => ({
    rawValue: result.getText(),
    format: normalizeZxingFormat(result.getBarcodeFormat()),
    boundingBox: boundsFromResultPoints((result.getResultPoints() ?? []).map((point) => {
        const x = Number(point?.getX?.() ?? point?.x);
        const y = Number(point?.getY?.() ?? point?.y);
        if (!transform) return { x, y };
        return {
            x: transform.x + (x / transform.scaleX),
            y: transform.y + (y / transform.scaleY),
        };
    })),
});

export const createFallbackReader = () => {
    const hints = new Map();
    hints.set(DecodeHintType.POSSIBLE_FORMATS, ZXING_FALLBACK_FORMATS);
    hints.set(DecodeHintType.TRY_HARDER, true);
    const reader = new MultiFormatReader();
    reader.setHints(hints);
    return reader;
};

export const rgbaToLuminance = (rgba, width, height) => {
    const pixelCount = width * height;
    if (!rgba || rgba.length !== pixelCount * 4) throw new TypeError('RGBA buffer size does not match frame dimensions.');
    const luminance = new Uint8ClampedArray(pixelCount);
    for (let pixel = 0, rgbaOffset = 0; pixel < pixelCount; pixel += 1, rgbaOffset += 4) {
        const red = rgba[rgbaOffset];
        const green = rgba[rgbaOffset + 1];
        const blue = rgba[rgbaOffset + 2];
        const alpha = rgba[rgbaOffset + 3];
        luminance[pixel] = alpha === 0
            ? 0xff
            : (306 * red + 601 * green + 117 * blue + 0x200) >> 10;
    }
    return luminance;
};

export const sharpenBarcodeLuminance = (pixels, width, height) => {
    const output = new Uint8ClampedArray(pixels);
    for (let y = 1; y < height - 1; y += 1) {
        for (let x = 1; x < width - 1; x += 1) {
            const index = y * width + x;
            output[index] = 3 * pixels[index] - (pixels[index - 1] + pixels[index + 1] + pixels[index - width] + pixels[index + width]) / 2;
        }
    }
    return output;
};

export const decodeRgbaPixels = (reader, rgba, width, height, sharpen = false) => {
    const luminance = rgbaToLuminance(rgba, width, height);
    const source = new RGBLuminanceSource(sharpen ? sharpenBarcodeLuminance(luminance, width, height) : luminance, width, height);
    return reader.decodeWithState(new BinaryBitmap(new HybridBinarizer(source)));
};

export const scaledRegionPixels = (rgba, frameWidth, frameHeight, region) => {
    const x = Math.max(0, Math.floor(frameWidth * region.xRatio));
    const y = Math.max(0, Math.floor(frameHeight * region.yRatio));
    const width = Math.min(frameWidth - x, Math.max(1, Math.round(frameWidth * region.widthRatio)));
    const height = Math.min(frameHeight - y, Math.max(1, Math.round(frameHeight * region.heightRatio)));
    if (x === 0 && y === 0 && width === frameWidth && height === frameHeight && region.scale === 1) {
        return { data: rgba, width, height, transform: null };
    }

    const outputWidth = Math.max(1, Math.round(width * region.scale));
    const outputHeight = Math.max(1, Math.round(height * region.scale));
    const scaleX = outputWidth / width;
    const scaleY = outputHeight / height;
    const output = new Uint8ClampedArray(outputWidth * outputHeight * 4);
    for (let outputY = 0; outputY < outputHeight; outputY += 1) {
        const sourceY = y + Math.min(height - 1, Math.floor(outputY / scaleY));
        for (let outputX = 0; outputX < outputWidth; outputX += 1) {
            const sourceX = x + Math.min(width - 1, Math.floor(outputX / scaleX));
            const sourceOffset = ((sourceY * frameWidth) + sourceX) * 4;
            const outputOffset = ((outputY * outputWidth) + outputX) * 4;
            output[outputOffset] = rgba[sourceOffset];
            output[outputOffset + 1] = rgba[sourceOffset + 1];
            output[outputOffset + 2] = rgba[sourceOffset + 2];
            output[outputOffset + 3] = rgba[sourceOffset + 3];
        }
    }
    return {
        data: output,
        width: outputWidth,
        height: outputHeight,
        transform: { x, y, scaleX, scaleY },
    };
};

export const zxingErrorCategory = (error) => {
    if (error instanceof NotFoundException || error?.name === 'NotFoundException') return 'NotFound';
    if (error instanceof FormatException || error?.name === 'FormatException') return 'Format';
    if (error instanceof ChecksumException || error?.name === 'ChecksumException') return 'Checksum';
    return 'Other';
};

export class CameraABarcodeDecoder {
    constructor({ nativeDetector = null, fallbackReader = createFallbackReader(), canvas, fallbackEvery = 1, nativeSupportedFormats = [], workerFallback = null } = {}) {
        this.nativeDetector = nativeDetector;
        this.fallbackReader = fallbackReader;
        this.canvas = canvas;
        this.fallbackEvery = Math.max(1, fallbackEvery);
        this.nativeEmptyScans = 0;
        this.decoding = false;
        this.lastDecoder = null;
        this.lastScanCount = 0;
        this.nativeSupportedFormats = nativeSupportedFormats;
        this.lastDiagnostics = {};
        this.workerFallback = workerFallback;
        this.fallbackFrames = 0;
    }

    async decode(video) {
        if (this.decoding) return [];
        this.decoding = true;
        this.lastFallbackSource = null;
        this.lastDiagnostics = {
            nativeAvailable: Boolean(this.nativeDetector),
            nativeConfiguredFormats: this.nativeSupportedFormats,
            nativeResultCount: 0,
            nativeError: null,
            zxingReady: Boolean(this.fallbackReader),
            zxingAttempted: false,
            zxingResultCount: 0,
            zxingErrorCategory: null,
            zxingAttemptSources: [],
            resolution: `${Number(video?.videoWidth) || 0}x${Number(video?.videoHeight) || 0}`,
            decoderUsed: 'None',
        };
        try {
            if (this.nativeDetector) {
                try {
                    const nativeResults = normalizeNativeDetections(await this.nativeDetector.detect(video));
                    this.lastDiagnostics.nativeResultCount = nativeResults.length;
                    if (nativeResults.length > 0) {
                        this.nativeEmptyScans = 0;
                        return this.record(nativeResults, 'Native');
                    }
                    this.nativeEmptyScans += 1;
                    if ((this.nativeEmptyScans - 1) % this.fallbackEvery !== 0) return this.record([], 'None');
                } catch (error) {
                    this.lastDiagnostics.nativeError = error?.name || 'Error';
                    this.nativeEmptyScans += 1;
                }
            }

            this.lastDiagnostics.zxingAttempted = true;
            let fallbackResults;
            if (this.workerFallback) {
                try {
                    const result = await this.workerFallback(video);
                    fallbackResults = result.detections;
                    this.lastFallbackSource = result.source;
                    Object.assign(this.lastDiagnostics, {
                        zxingAttemptSources: result.diagnostics.zxingAttemptSources,
                        zxingErrorCategory: result.diagnostics.zxingErrorCategory,
                    });
                } catch {
                    this.workerFallback.dispose?.();
                    this.workerFallback = null;
                    fallbackResults = this.decodeFallback(video);
                }
            } else fallbackResults = this.decodeFallback(video);
            this.lastDiagnostics.zxingResultCount = fallbackResults.length;
            return this.record(fallbackResults, fallbackResults.length > 0 ? this.lastFallbackSource : 'None');
        } finally {
            this.decoding = false;
        }
    }

    decodeFallback(video) {
        const width = Number(video?.videoWidth ?? video?.width);
        const height = Number(video?.videoHeight ?? video?.height);
        if (Number(video?.readyState ?? 2) < 2 || !width || !height || !this.canvas || !this.fallbackReader) return [];
        if (this.canvas.width !== width) this.canvas.width = width;
        if (this.canvas.height !== height) this.canvas.height = height;
        const context = this.canvas.getContext('2d', { willReadFrequently: true });
        context.drawImage(video, 0, 0, width, height);
        const detections = [];
        let imageData = context.getImageData(0, 0, width, height);
        const decodedValues = new Set();
        const attempts = ZXING_DECODE_REGIONS.map((region) => ({ region, maskedRetry: false }));
        this.fallbackFrames += 1;
        if (this.fallbackFrames % 3 === 0) attempts.push({
            region: { name: 'ZXing Detail ROI', xRatio: 0.25, yRatio: 0.2, widthRatio: 0.5, heightRatio: 0.6, scale: 2 },
            sharpen: true, maskedRetry: false,
        });
        while (attempts.length > 0) {
            const attempt = attempts.shift();
            let detection;
            try {
                const input = scaledRegionPixels(imageData.data, width, height, attempt.region);
                this.lastDiagnostics.zxingAttemptSources.push(attempt.region.name);
                detection = normalizeZxingResult(
                    decodeRgbaPixels(this.fallbackReader, input.data, input.width, input.height, attempt.sharpen),
                    input.transform,
                );
            } catch (error) {
                this.lastDiagnostics.zxingErrorCategory = zxingErrorCategory(error);
                if (this.lastDiagnostics.zxingErrorCategory === 'Other') throw error;
                continue;
            }
            if (!detection.rawValue || decodedValues.has(detection.rawValue)) continue;
            decodedValues.add(detection.rawValue);
            detections.push(detection);
            this.lastFallbackSource ??= attempt.region.name;

            const box = detection.boundingBox;
            attempts.length = 0;
            if (!box || box.width <= 0 || box.height <= 0) continue;
            const padding = Math.max(8, Math.min(box.width, box.height) * 0.08);
            context.fillStyle = '#fff';
            context.fillRect(box.x - padding, box.y - padding, box.width + padding * 2, box.height + padding * 2);
            imageData = context.getImageData(0, 0, width, height);
            if (!attempt.maskedRetry) attempts.push({ region: attempt.region, sharpen: attempt.sharpen, maskedRetry: true });
        }
        return detections;
    }

    record(detections, decoder) {
        this.lastDecoder = decoder;
        this.lastScanCount = detections.length;
        this.lastDiagnostics.decoderUsed = decoder;
        return detections;
    }

    dispose() { this.workerFallback?.dispose?.(); }

    diagnostics(video, trackSettings = {}) {
        return {
            ...this.lastDiagnostics,
            resolution: `${Number(video?.videoWidth) || 0}x${Number(video?.videoHeight) || 0}`,
            track: {
                width: trackSettings.width ?? null,
                height: trackSettings.height ?? null,
                frameRate: trackSettings.frameRate ?? null,
                facingMode: trackSettings.facingMode ?? null,
            },
        };
    }
}

export const createCameraABarcodeDecoder = async ({ BarcodeDetectorClass = globalThis.BarcodeDetector, canvas = document.createElement('canvas'), workerFallback = null } = {}) => {
    let nativeDetector = null;
    let nativeSupportedFormats = [];
    if (BarcodeDetectorClass?.getSupportedFormats) {
        nativeSupportedFormats = await BarcodeDetectorClass.getSupportedFormats();
        const enabled = barcodeFormats.filter((format) => nativeSupportedFormats.includes(format));
        if (enabled.length > 0) nativeDetector = new BarcodeDetectorClass({ formats: enabled });
    }
    return {
        decoder: new CameraABarcodeDecoder({ nativeDetector, canvas, nativeSupportedFormats, workerFallback }),
        diagnostics: {
            nativeAvailable: Boolean(nativeDetector),
            nativeSupportedFormats,
            zxingFallbackReady: true,
        },
    };
};
