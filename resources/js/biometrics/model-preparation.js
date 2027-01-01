// Public model preparation only. Never caches camera images or descriptors.
export function createModelPreparation(jobs, onProgress = () => {}) {
    const pending = new Map();
    const ready = new Set();
    const names = Object.keys(jobs);
    return {
        get completed() { return ready.size; },
        get total() { return names.length; },
        async load() {
            await Promise.all(names.map(name => {
                if (ready.has(name)) return;
                if (!pending.has(name)) {
                    const task = Promise.resolve().then(jobs[name]).then(() => {
                        ready.add(name);
                        onProgress(ready.size, names.length);
                    }).catch(error => {
                        pending.delete(name);
                        throw error;
                    });
                    pending.set(name, task);
                }
                return pending.get(name);
            }));
        },
    };
}
