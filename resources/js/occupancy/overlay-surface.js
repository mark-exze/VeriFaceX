export function synchronizeOverlaySurface(video, canvas, stage = video?.parentElement) {
    const width = Number(video?.videoWidth) || 0;
    const height = Number(video?.videoHeight) || 0;
    if (!width || !height || !canvas) return false;

    canvas.width = width;
    canvas.height = height;
    if (stage) stage.style.aspectRatio = `${width} / ${height}`;

    return true;
}

export function overlayGeometry(stage, video, canvas) {
    const rectangle = (element) => {
        const { x, y, width, height } = element.getBoundingClientRect();
        return { x, y, width, height };
    };

    return { stage: rectangle(stage), video: rectangle(video), canvas: rectangle(canvas) };
}

export function hasOverlayGeometryMismatch(geometry, tolerance = 1.5) {
    return [geometry.video, geometry.canvas].some((rectangle) =>
        ['x', 'y', 'width', 'height'].some((key) => Math.abs(rectangle[key] - geometry.stage[key]) > tolerance));
}
