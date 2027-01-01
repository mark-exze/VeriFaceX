import test from 'node:test';
import assert from 'node:assert/strict';
import { initializeDetectorBackend } from '../../resources/js/occupancy/detector-backend.js';

test('PC detection falls back when WebGL is unavailable, throws, or fails readiness', async () => {
    for (const failure of ['false', 'throw', 'ready']) {
        const calls = [];
        let selected;
        const backend = await initializeDetectorBackend({
            async setBackend(name) {
                calls.push(name);
                selected = name;
                if (name === 'webgl' && failure === 'throw') throw new Error('GPU unavailable');
                return !(name === 'webgl' && failure === 'false');
            },
            async ready() {
                if (selected === 'webgl' && failure === 'ready') throw new Error('GPU initialization failed');
            },
        });
        assert.equal(backend, 'cpu');
        assert.deepEqual(calls, ['webgl', 'cpu']);
    }
});

test('working WebGL remains selected', async () => {
    const calls = [];
    assert.equal(await initializeDetectorBackend({
        async setBackend(name) { calls.push(name); return true; },
        async ready() {},
    }), 'webgl');
    assert.deepEqual(calls, ['webgl']);
});

test('unavailable detection backends produce an actionable failure', async () => {
    await assert.rejects(initializeDetectorBackend({
        async setBackend() { return false; },
        async ready() {},
    }), /People detection could not initialize/);
});
