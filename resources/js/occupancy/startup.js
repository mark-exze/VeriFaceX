export async function boundedStartup(load, milliseconds = 45000) {
    let expired = false;
    let timer;
    const controller = new AbortController();
    const pending = Promise.resolve().then(() => load(controller.signal)).then(result => {
        if (expired) { result?.dispose?.(); throw new Error('Occupancy startup cancelled.'); }
        return result;
    });
    try {
        return await Promise.race([pending, new Promise((resolve, reject) => {
            timer = setTimeout(() => {
                expired = true;
                controller.abort();
                reject(new Error('Camera B model loading timed out. Barcode and face verification remain available. Retry Camera B when the connection is stable.'));
            }, milliseconds);
        })]);
    } finally { clearTimeout(timer); }
}
