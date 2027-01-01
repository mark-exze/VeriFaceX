export const CAMERA_A_KEY = 'verifacex.cameraA.deviceId';
export const CAMERA_B_KEY = 'verifacex.cameraB.deviceId';

export function videoInputs(devices) {
    return devices.filter((device) => device.kind === 'videoinput');
}

export function resolveCameraAssignments(devices, rememberedA = null, rememberedB = null) {
    const inputs = videoInputs(devices);
    const ids = inputs.map((device) => device.deviceId);
    const validA = ids.includes(rememberedA) ? rememberedA : null;
    const validB = ids.includes(rememberedB) ? rememberedB : null;
    const cameraA = validA ?? ids.find((id) => id !== validB) ?? ids[0] ?? null;
    const cameraB = (validB && (ids.length < 2 || validB !== cameraA) ? validB : null)
        ?? ids.find((id) => id !== cameraA)
        ?? ids[0]
        ?? null;

    return { inputs, cameraA, cameraB, distinct: inputs.length > 1 && cameraA !== cameraB };
}

export function cameraAvailabilityMessage(count) {
    if (count === 0) return 'No camera is available. Connect or enable a camera, allow browser permission, then refresh camera devices.';
    if (count === 1) return 'One camera is available. Camera A and Camera B can share it by switching; only one monitor can run at a time.';
    return '';
}

export async function enumerateVideoInputsAfterPermission(
    mediaDevices = globalThis.navigator?.mediaDevices,
    permissions = globalThis.navigator?.permissions,
) {
    if (!mediaDevices?.getUserMedia || !mediaDevices?.enumerateDevices) return [];
    try {
        const cameraPermission = await permissions?.query?.({ name: 'camera' });
        if (cameraPermission?.state === 'granted') {
            return videoInputs(await mediaDevices.enumerateDevices());
        }
    } catch {
        // Some browsers do not expose camera through the Permissions API.
    }
    if (!globalThis.__verifacexCameraPermission) {
        globalThis.__verifacexCameraPermission = mediaDevices.getUserMedia({ video: true, audio: false })
            .then((permissionStream) => {
                permissionStream.getTracks().forEach((track) => track.stop());
                return true;
            })
            .catch((error) => {
                globalThis.__verifacexCameraPermission = null;
                throw error;
            });
    }
    await globalThis.__verifacexCameraPermission;

    return videoInputs(await mediaDevices.enumerateDevices());
}

function swappedCameraAssignments(role, selected, cameraA, cameraB) {
    if (!cameraA || !cameraB || cameraA === cameraB) return null;
    if ((role === 'A' && selected === cameraB) || (role === 'B' && selected === cameraA)) {
        return { cameraA: cameraB, cameraB: cameraA };
    }
    return null;
}

export async function swapOccupiedCamera(role, selected, page = document) {
    const a = page.getElementById('attendanceCamera');
    const b = page.getElementById('occupancyVideoInput');
    if (!a || !b) return false;

    const { localStorage, CustomEvent } = page.defaultView;
    const cameraA = localStorage.getItem(CAMERA_A_KEY);
    const cameraB = localStorage.getItem(CAMERA_B_KEY);
    const assignment = swappedCameraAssignments(role, selected, cameraA, cameraB);
    if (!assignment) return false;
    const controls = [a, b];
    const current = role === 'A' ? a : b;
    if (controls.some(control => control.disabled)
        || !Array.from(a.options).some(option => option.value === assignment.cameraA)
        || !Array.from(b.options).some(option => option.value === assignment.cameraB)) {
        current.value = role === 'A' ? cameraA : cameraB;
        page.defaultView.dispatchEvent(new CustomEvent('verifacex:camera-device-warning', {
            detail: { message: 'Wait for both cameras to finish starting, or refresh the camera list, then try swapping again.' },
        }));
        return true;
    }

    controls.forEach(control => { control.disabled = true; });
    try {
        localStorage.setItem(CAMERA_A_KEY, assignment.cameraA);
        localStorage.setItem(CAMERA_B_KEY, assignment.cameraB);
        a.value = assignment.cameraA;
        b.value = assignment.cameraB;
        const restart = [];
        // Both listeners release their old streams before either opens a new one.
        page.defaultView.dispatchEvent(new CustomEvent('verifacex:camera-devices-swapped', { detail: { restart } }));
        await Promise.allSettled(restart.map(start => start()));
    } finally {
        controls.forEach(control => { control.disabled = false; });
    }
    return true;
}
