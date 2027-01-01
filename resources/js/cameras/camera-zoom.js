export const cameraZoomRange = (track) => {
    let zoom;
    try {
        zoom = track?.getCapabilities?.().zoom;
    } catch {
        return null;
    }
    if (!zoom || !Number.isFinite(zoom.min) || !Number.isFinite(zoom.max) || zoom.max <= zoom.min) return null;
    return { min: zoom.min, max: zoom.max, step: zoom.step > 0 ? zoom.step : 0.1 };
};

export const applyCameraZoom = async (track, value) => {
    const range = cameraZoomRange(track);
    const zoom = Number(value);
    if (!range || !Number.isFinite(zoom) || zoom < range.min || zoom > range.max) throw new Error('Camera zoom is outside the supported range.');
    await track.applyConstraints({ advanced: [{ zoom }] });
    return track.getSettings?.().zoom ?? zoom;
};
