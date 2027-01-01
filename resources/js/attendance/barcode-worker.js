import { CameraABarcodeDecoder } from './barcode-decoder.js';

const decoder = new CameraABarcodeDecoder({ canvas: new OffscreenCanvas(1, 1) });
self.onmessage = async ({ data: bitmap }) => {
    try {
        const detections = await decoder.decode(bitmap);
        self.postMessage({ detections, source: decoder.lastFallbackSource, diagnostics: decoder.lastDiagnostics });
    } catch {
        self.postMessage({ error: true });
    } finally { bitmap.close(); }
};
