import test from 'node:test';
import assert from 'node:assert/strict';
import { canAutoStartOccupancy } from '../../resources/js/occupancy/auto-start.js';

test('separate Camera B starts only after Camera A is ready', () => {
    const assignment = { cameraB: 'usb2', distinct: true };
    const state = { eligible: true, cameraAReady: true, hasCameraA: true, stopped: false, attempted: false };
    assert(canAutoStartOccupancy(assignment, state));
    for (const change of [{ cameraAReady: false }, { eligible: false }, { stopped: true }, { attempted: true }]) {
        assert.equal(canAutoStartOccupancy(assignment, { ...state, ...change }), false);
    }
    assert.equal(canAutoStartOccupancy({ cameraB: 'usb1', distinct: false }, state), false);
    assert.equal(canAutoStartOccupancy({ cameraB: null, distinct: false }, state), false);
});

test('standalone occupancy can automatically start its sole camera', () => {
    assert(canAutoStartOccupancy({ cameraB: 'usb1', distinct: false }, {
        eligible: true, cameraAReady: false, hasCameraA: false, stopped: false, attempted: false,
    }));
});
