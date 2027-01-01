export async function initializeDetectorBackend(tf) {
    for (const backend of ['webgl', 'cpu']) {
        try {
            if (!await tf.setBackend(backend)) continue;
            await tf.ready();
            return backend;
        } catch {
            // PCs with disabled hardware acceleration can still use CPU detection.
        }
    }
    throw new Error('People detection could not initialize. Restart the browser and try again.');
}
