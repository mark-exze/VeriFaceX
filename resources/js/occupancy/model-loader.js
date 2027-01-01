// Retry individual files rather than restarting the entire 18 MB download.
export function createModelFetch(fetchFile = globalThis.fetch, wait = ms => new Promise(resolve => setTimeout(resolve, ms)), signal) {
    return async (url, options = {}) => {
        for (let attempt = 0; attempt < 3; attempt += 1) {
            signal?.throwIfAborted();
            const controller = new AbortController();
            const cancel = () => controller.abort();
            signal?.addEventListener('abort', cancel, { once: true });
            const timer = setTimeout(() => controller.abort(), 60000);
            try {
                const response = await fetchFile(url, { ...options, signal: controller.signal, credentials: 'same-origin' });
                if (!response.ok) {
                    if (response.status < 500 && response.status !== 408 && response.status !== 429) {
                        throw Object.assign(new Error('Camera B model files are unavailable. Refresh after deployment completes.'), { permanent: true });
                    }
                    throw new Error('Temporary model download failure.');
                }
                // Keep the timeout active while the weight file body downloads.
                const body = await response.arrayBuffer();
                return new Response(body, { status: response.status, headers: response.headers });
            } catch (error) {
                if (signal?.aborted) throw error;
                if (error.permanent) throw error;
                if (attempt === 2) throw new Error('Camera B model download failed. Check the internet connection, then press Start Camera B to retry.');
            } finally {
                clearTimeout(timer);
                signal?.removeEventListener('abort', cancel);
            }
            await wait(500 * (attempt + 1));
        }
    };
}

export async function loadOccupancyGraph(tf, modelUrl, signal) {
    const options = { fetchFunc: createModelFetch(undefined, undefined, signal) };
    try {
        return await tf.loadGraphModel(modelUrl, options);
    } catch (error) {
        if (signal?.aborted) throw error;
        if (/model (download|files)/i.test(error.message)) throw error;
        // Backend readiness can succeed even when GPU weight allocation fails.
        if (tf.getBackend?.() !== 'cpu' && await tf.setBackend('cpu')) {
            await tf.ready();
            return tf.loadGraphModel(modelUrl, options);
        }
        throw new Error('Camera B detector could not initialize. Close unused camera tabs and restart the browser.');
    }
}
