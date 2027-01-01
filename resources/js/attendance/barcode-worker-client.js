export function createBarcodeWorkerFallback() {
    if (!globalThis.Worker || !globalThis.OffscreenCanvas || !globalThis.createImageBitmap) return null;
    let worker;
    let pending;
    const decode = async (video) => {
        worker ??= new Worker(new URL('./barcode-worker.js', import.meta.url), { type: 'module' });
        const bitmap = await createImageBitmap(video);
        return new Promise((resolve, reject) => {
            pending = reject;
            worker.onmessage = ({ data }) => {
                pending = null;
                if (data.error) reject(new Error('Barcode worker could not decode this frame.'));
                else resolve(data);
            };
            worker.onerror = () => { pending = null; worker?.terminate(); worker = null; reject(new Error('Barcode worker unavailable.')); };
            try { worker.postMessage(bitmap, [bitmap]); } catch (error) { bitmap.close(); pending = null; reject(error); }
        });
    };
    decode.dispose = () => { worker?.terminate(); worker = null; pending?.(new Error('Barcode scanner stopped.')); pending = null; };
    return decode;
}
