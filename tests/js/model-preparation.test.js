import test from 'node:test';
import assert from 'node:assert/strict';
import { createModelPreparation } from '../../resources/js/biometrics/model-preparation.js';

test('preparation starts independent face and obstruction work in parallel and deduplicates concurrent opens', async () => {
    const started = [], release = [];
    const preparation = createModelPreparation(Object.fromEntries(['face', 'landmarks', 'recognition', 'obstruction'].map(name => [name, () => {
        started.push(name);
        return new Promise(resolve => release.push(resolve));
    }])));
    const idle = preparation.load();
    const open = preparation.load();
    await Promise.resolve();
    assert.deepEqual(started, ['face', 'landmarks', 'recognition', 'obstruction']);
    assert.equal(preparation.completed, 0);
    release.forEach(resolve => resolve());
    await Promise.all([idle, open]);
    assert.equal(preparation.completed, 4);
    await preparation.load();
    assert.equal(started.length, 4);
});

test('reopening retries only a failed model while preserving successfully loaded checks', async () => {
    let faceCalls = 0, obstructionCalls = 0;
    const updates = [];
    const preparation = createModelPreparation({
        face: async () => { faceCalls += 1; },
        obstruction: async () => { if (++obstructionCalls === 1) throw new Error('offline'); },
    }, (done, total) => updates.push([done, total]));
    await assert.rejects(preparation.load(), /offline/);
    assert.equal(preparation.completed, 1);
    await preparation.load();
    assert.equal(faceCalls, 1);
    assert.equal(obstructionCalls, 2);
    assert.equal(preparation.completed, preparation.total);
    assert.deepEqual(updates, [[1, 2], [2, 2]]);
});

test('a slow security model keeps preparation pending after facial models finish', async () => {
    let release;
    let completed = false;
    const preparation = createModelPreparation({
        face: async () => {},
        obstruction: () => new Promise(resolve => { release = resolve; }),
    });
    const loading = preparation.load().then(() => { completed = true; });
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(preparation.completed, 1);
    assert.equal(completed, false);
    release();
    await loading;
    assert.equal(completed, true);
});
