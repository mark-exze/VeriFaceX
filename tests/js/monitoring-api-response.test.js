import test from 'node:test';
import assert from 'node:assert/strict';
import { readMonitoringResponse } from '../../resources/js/monitoring/api-response.js';

test('HTML server errors explain the outage without exposing HTML or a JSON syntax error', async () => {
    await assert.rejects(readMonitoringResponse(new Response('<!DOCTYPE html><p>private server detail</p>', { status: 503, headers: { 'content-type': 'text/html' } })), error => {
        assert.match(error.message, /temporarily unavailable \(503\)/);
        assert.doesNotMatch(error.message, /DOCTYPE|private|Unexpected token/);
        return true;
    });
});

test('expired sign-in and CSRF sessions are recognized for safe monitoring shutdown', async () => {
    for (const status of [401, 419]) {
        await assert.rejects(readMonitoringResponse(new Response('expired', { status })), error => error.sessionExpired && /sign in again/.test(error.message));
    }
    await assert.rejects(readMonitoringResponse({ redirected: true, status: 200 }), error => error.sessionExpired);
});

test('valid successes and validation errors retain their structured payloads', async () => {
    for (const status of [200, 201, 422]) {
        const payload = { current_occupancy: 3, message: 'test' };
        assert.deepEqual(await readMonitoringResponse(Response.json(payload, { status })), payload);
    }
    await assert.rejects(readMonitoringResponse(new Response('{', { headers: { 'content-type': 'application/json' } })), /incomplete response/);
});
