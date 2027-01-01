import test from 'node:test';
import assert from 'node:assert/strict';
import { createModelFetch, loadOccupancyGraph } from '../../resources/js/occupancy/model-loader.js';

test('model file download recovers from network and temporary server failures', async () => {
    let calls = 0;
    const download = createModelFetch(async () => {
        calls += 1;
        if (calls === 1) throw new TypeError('Failed to fetch');
        return new Response('weights', { status: calls === 2 ? 503 : 200 });
    }, async () => {});
    assert.equal(await (await download('/weights')).text(), 'weights');
    assert.equal(calls, 3);
});

test('missing files fail without pointless retries and offline failures remain bounded', async () => {
    let calls = 0;
    await assert.rejects(createModelFetch(async () => {
        calls += 1;
        return new Response('', { status: 404 });
    }, async () => {})('/model'), /model files are unavailable/);
    assert.equal(calls, 1);
    calls = 0;
    await assert.rejects(createModelFetch(async () => {
        calls += 1;
        throw new TypeError('offline');
    }, async () => {})('/model'), /Check the internet connection/);
    assert.equal(calls, 3);
});

test('body download failures are retried, not treated as a completed file', async () => {
    let calls = 0;
    const download = createModelFetch(async () => {
        calls += 1;
        return calls === 1
            ? { ok: true, arrayBuffer: async () => { throw new Error('connection lost'); } }
            : new Response('complete');
    }, async () => {});
    assert.equal(await (await download('/weights')).text(), 'complete');
    assert.equal(calls, 2);
});

test('graph allocation failure retries on CPU after successful WebGL readiness', async () => {
    const calls = [];
    const graph = {};
    assert.equal(await loadOccupancyGraph({
        getBackend: () => 'webgl',
        setBackend: async name => { calls.push(name); return true; },
        ready: async () => {},
        loadGraphModel: async (url, options) => {
            assert.equal(typeof options.fetchFunc, 'function');
            if (!calls.length) throw new Error('GPU allocation failed');
            return graph;
        },
    }, '/model'), graph);
    assert.deepEqual(calls, ['cpu']);
});

test('download errors do not trigger backend switching or extra full downloads', async () => {
    await assert.rejects(loadOccupancyGraph({
        loadGraphModel: async () => { throw new Error('Camera B model download failed.'); },
        setBackend: async () => { assert.fail('must not switch backend for network failures'); },
    }, '/model'), /model download failed/);
});
