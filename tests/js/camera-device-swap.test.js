import assert from 'node:assert/strict';
import test from 'node:test';
import { CAMERA_A_KEY, CAMERA_B_KEY, swapOccupiedCamera } from '../../resources/js/cameras/camera-device-assignment.js';

function station(selectedBy, selected) {
    const options = ['cam1', 'cam2', 'cam3'].map(value => ({ value }));
    const a = { options, value: selectedBy === 'A' ? selected : 'cam1', disabled: false };
    const b = { options, value: selectedBy === 'B' ? selected : 'cam2', disabled: false };
    const devices = new Map([[CAMERA_A_KEY, 'cam1'], [CAMERA_B_KEY, 'cam2']]);
    const view = new EventTarget();
    view.CustomEvent = CustomEvent;
    view.localStorage = { getItem: key => devices.get(key), setItem: (key, value) => devices.set(key, value) };
    const page = { defaultView: view, getElementById: id => ({ attendanceCamera: a, occupancyVideoInput: b })[id] };
    return { a, b, devices, view, page };
}

test('selecting the other monitor’s device swaps both roles and releases both feeds before reopening', async () => {
    for (const [role, selected] of [['A', 'cam2'], ['B', 'cam1']]) {
        const { a, b, devices, view, page } = station(role, selected);
        const order = [];
        for (const monitor of ['A', 'B']) {
            view.addEventListener('verifacex:camera-devices-swapped', event => {
                order.push(`stop ${monitor}`);
                event.detail.restart.push(() => {
                    assert.equal(a.disabled, true);
                    assert.equal(b.disabled, true);
                    order.push(`start ${monitor}`);
                });
            });
        }

        assert.equal(await swapOccupiedCamera(role, selected, page), true);
        assert.deepEqual(order, ['stop A', 'stop B', 'start A', 'start B']);
        assert.deepEqual([a.value, b.value], ['cam2', 'cam1']);
        assert.deepEqual([devices.get(CAMERA_A_KEY), devices.get(CAMERA_B_KEY)], ['cam2', 'cam1']);
        assert.equal(a.disabled || b.disabled, false);
    }
});

test('a free third device stays on the normal selection path, and a busy monitor blocks swaps', async () => {
    const { a, b, devices, page } = station('A', 'cam3');
    assert.equal(await swapOccupiedCamera('A', 'cam3', page), false);

    b.disabled = true;
    a.value = 'cam2';
    assert.equal(await swapOccupiedCamera('A', 'cam2', page), true);
    assert.equal(a.value, 'cam1');
    assert.equal(devices.get(CAMERA_B_KEY), 'cam2');
});
