import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { normalizeFacePixels, readLivenessProbability } from '../../resources/js/biometrics/attendance-liveness.js';

test('the shipped model matches the upstream artifact and runs in WASM', async () => {
    const bytes = readFileSync(new URL('../../public/models/liveness/anti-spoof-mn3.onnx', import.meta.url));
    assert.equal(createHash('sha384').update(bytes).digest('hex'), '6de4534964b723397b3e8c995cadcf43bc007cc2f9930b95ae25f76adccece5d1d4d058d0b15117b9e4a9f758424f92a');
    const ort = await import('onnxruntime-web');
    ort.env.wasm.numThreads = 1;
    const session = await ort.InferenceSession.create(bytes, { executionProviders: ['wasm'] });
    const tensor = new ort.Tensor('float32', normalizeFacePixels(new Uint8Array(128 * 128 * 4)), [1, 3, 128, 128]);
    const output = await session.run({ actual_input_1: tensor });
    assert.ok(readLivenessProbability(output.output1.data) < 0.90);
    tensor.dispose(); output.output1.dispose(); await session.release();
});

test('probability output must be valid and finite', () => {
    assert.equal(readLivenessProbability([0.95, 0.05]), 0.95);
    assert.throws(() => readLivenessProbability([NaN, 0]));
    assert.throws(() => readLivenessProbability([0.95, 0.95]));
});
