const paths = [
    [0, 16], [17, 21], [22, 26], [27, 30], [31, 35],
    [36, 41, true], [42, 47, true], [48, 59, true], [60, 67, true],
];

// Reveal actual detected points progressively; never draw an invented face mesh.
export function drawLandmarkOverlay(context, points, width, height, progress = 1) {
    context.clearRect(0, 0, width, height);
    if (!Array.isArray(points) || points.length !== 68 || points.some(p => !Number.isFinite(p?.x) || !Number.isFinite(p?.y))) return 0;
    const count = Math.max(0, Math.min(68, Math.floor(progress * 68)));
    context.save();
    context.strokeStyle = '#68f5b8';
    context.lineWidth = Math.max(1.5, width / 400);
    for (const [start, end, closed] of paths) {
        const last = Math.min(end, count - 1);
        if (last <= start) continue;
        context.beginPath();
        context.moveTo(points[start].x, points[start].y);
        for (let i = start + 1; i <= last; i++) context.lineTo(points[i].x, points[i].y);
        if (closed && last === end) context.closePath();
        context.stroke();
    }
    for (const point of points.slice(0, count)) {
        context.beginPath();
        context.arc(point.x, point.y, Math.max(3.2, width / 170), 0, Math.PI * 2);
        context.fillStyle = '#f4fff9';
        context.fill();
        context.strokeStyle = '#087a55';
        context.stroke();
    }
    context.restore();
    return count;
}
