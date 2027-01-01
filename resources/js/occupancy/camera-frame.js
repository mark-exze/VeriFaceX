export const rotatedFrameSize = (width, height, rotation) => Number(rotation) % 180 === 0
    ? { width, height } : { width: height, height: width };

export function renderCameraFrame(video, target, rotation = 0, ratio = 'original', maximumDimension = Infinity) {
    const size = rotatedFrameSize(video.videoWidth, video.videoHeight, rotation);
    if (!size.width || !size.height) return false;
    const ratios = { '16/9': 16 / 9, '4/3': 4 / 3, '9/16': 9 / 16, '3/4': 3 / 4 };
    const selectedRatio = ratios[ratio];
    if (selectedRatio) {
        if (size.width / size.height > selectedRatio) size.width = Math.round(size.height * selectedRatio);
        else size.height = Math.round(size.width / selectedRatio);
    }
    const scale = Math.min(1, maximumDimension / Math.max(size.width, size.height));
    size.width = Math.max(1, Math.round(size.width * scale));
    size.height = Math.max(1, Math.round(size.height * scale));
    if (target.width !== size.width) target.width = size.width;
    if (target.height !== size.height) target.height = size.height;
    const context = target.getContext('2d');
    context.save();
    context.clearRect(0, 0, size.width, size.height);
    context.translate(size.width / 2, size.height / 2);
    context.rotate(Number(rotation) * Math.PI / 180);
    context.drawImage(video, -video.videoWidth * scale / 2, -video.videoHeight * scale / 2, video.videoWidth * scale, video.videoHeight * scale);
    context.restore();
    return true;
}
