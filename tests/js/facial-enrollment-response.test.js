import assert from 'node:assert/strict';
import test from 'node:test';
import { readJsonResponse } from '../../resources/js/http/json-response.js';

test('reads a clean enrollment JSON response', async () => {
    const payload = await readJsonResponse(new Response('{"success":true}', { status: 200 }));

    assert.deepEqual(payload, { success: true });
});

test('recovers valid JSON after local PHP diagnostic markup', async () => {
    const body = '<br /> <b>Warning</b>: local diagnostic<br />\n{"success":true,"template_count":3}';
    const payload = await readJsonResponse(new Response(body, { status: 200 }));

    assert.deepEqual(payload, { success: true, template_count: 3 });
});

test('does not expose HTML when the response contains no JSON', async () => {
    await assert.rejects(
        () => readJsonResponse(new Response('<!doctype html><h1>Expired</h1>', { status: 419 })),
        /Your session expired/,
    );
});
