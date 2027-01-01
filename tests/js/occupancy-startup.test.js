import test from 'node:test';
import assert from 'node:assert/strict';
import { boundedStartup } from '../../resources/js/occupancy/startup.js';
import { createModelFetch } from '../../resources/js/occupancy/model-loader.js';

test('model startup resolves normally and times out stalled initialization', async () => {
    const model = { dispose() {} };
    assert.equal(await boundedStartup(async () => model, 100), model);
    await assert.rejects(boundedStartup(() => new Promise(() => {}), 5), /timed out/);
});

test('timed out startup aborts downloads and disposes a model that finishes late', async () => {
    let disposed = false;
    let aborted = false;
    await assert.rejects(boundedStartup(signal => new Promise(resolve => {
        signal.addEventListener('abort', () => { aborted = true; });
        setTimeout(() => resolve({ dispose() { disposed = true; } }), 20);
    }), 5), /timed out/);
    await new Promise(resolve => setTimeout(resolve, 30));
    assert(aborted);
    assert(disposed);
});

test('cancelled model download never retries or starts another fetch', async () => {
    const controller = new AbortController();
    let requests = 0;
    const download = createModelFetch(async (url, options) => {
        requests++;
        controller.abort();
        assert(options.signal.aborted);
        throw new Error('cancelled');
    }, async () => {}, controller.signal);
    await assert.rejects(download('/model'), /cancelled/);
    assert.equal(requests, 1);
});
