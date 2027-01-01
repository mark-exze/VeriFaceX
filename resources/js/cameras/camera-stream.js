let cameraRequestQueue = Promise.resolve();

const wait = (milliseconds) => new Promise((resolve) => setTimeout(resolve, milliseconds));

const errorText = (error) => `${error?.name || ''} ${error?.message || ''}`.toLowerCase();

export function isRecoverableCameraStartError(error) {
    const text = errorText(error);
    return ['aborterror', 'notreadableerror', 'trackstarterror'].includes((error?.name || '').toLowerCase())
        || /timeout|timed out|video source|could not start|device in use|device is busy|failed to start/.test(text);
}

export function isUnavailableCameraError(error) {
    return ['notfounderror', 'overconstrainederror', 'constraintnotseterror'].includes((error?.name || '').toLowerCase());
}

export function cameraStartMessage(error, cameraName = 'Camera') {
    if (error?.name === 'NotAllowedError' || error?.name === 'SecurityError') {
        return `${cameraName} permission is blocked. Allow camera access in the browser, then restart ${cameraName}.`;
    }
    if (isUnavailableCameraError(error)) {
        return `The selected ${cameraName} device is no longer available. Refresh the camera list or reconnect the device.`;
    }
    if (isRecoverableCameraStartError(error)) {
        return `${cameraName} is busy or did not start in time. Close other tabs or apps using the camera, then restart ${cameraName}.`;
    }
    return error?.message || `${cameraName} could not start. Refresh the camera list and try again.`;
}

function videoConstraints(deviceId, width, height, facingMode) {
    return {
        ...(deviceId ? { deviceId: { exact: deviceId } } : {}),
        width: { ideal: width },
        height: { ideal: height },
        ...(!deviceId && facingMode ? { facingMode } : {}),
    };
}

export function openCameraStream({
    mediaDevices = navigator.mediaDevices,
    deviceId = null,
    width = 1280,
    height = 720,
    facingMode = null,
    retryCount = 2,
    retryDelayMs = 350,
} = {}) {
    const request = async () => {
        if (!mediaDevices?.getUserMedia) throw new Error('Camera access is not supported by this browser.');

        let lastError;
        for (let attempt = 0; attempt <= retryCount; attempt += 1) {
            try {
                return await mediaDevices.getUserMedia({
                    video: attempt > 1
                        ? (deviceId ? { deviceId: { exact: deviceId } } : true)
                        : attempt === 0
                        ? videoConstraints(deviceId, width, height, facingMode)
                        : {
                            ...videoConstraints(deviceId, Math.min(width, 640), Math.min(height, 480), facingMode),
                            frameRate: { ideal: 15, max: 15 },
                        },
                    audio: false,
                });
            } catch (error) {
                lastError = error;
                if (!isRecoverableCameraStartError(error) || attempt === retryCount) break;
                await wait(retryDelayMs * (attempt + 1));
            }
        }

        if (deviceId && isUnavailableCameraError(lastError)) {
            return mediaDevices.getUserMedia({
                video: videoConstraints(null, width, height, facingMode),
                audio: false,
            });
        }

        throw lastError;
    };

    const queuedRequest = cameraRequestQueue.catch(() => {}).then(request);
    cameraRequestQueue = queuedRequest.then(() => undefined, () => undefined);
    return queuedRequest;
}
