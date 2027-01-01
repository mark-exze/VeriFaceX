export function descriptorDistance(a, b) {
    if (a?.length !== 128 || b?.length !== 128) return Infinity;
    const sum = Array.from(a).reduce((total, value, i) => total + (value - b[i]) ** 2, 0);
    return Number.isFinite(sum) ? Math.sqrt(sum) : Infinity;
}

// Keep the existing model's Euclidean scale; do not normalize the mean vector.
export function meanStableDescriptor(descriptors, maximumDistance = 0.35) {
    if (!descriptors.length || descriptors.some(descriptor => descriptor?.length !== 128
        || Array.from(descriptor).some(value => typeof value !== 'number' || !Number.isFinite(value)))) return null;
    for (let index = 0; index < descriptors.length; index++) {
        if (descriptors.slice(0, index).some(previous => descriptorDistance(previous, descriptors[index]) > maximumDistance)) return null;
    }
    return Float32Array.from({ length: 128 }, (_, index) => descriptors.reduce((sum, descriptor) => sum + descriptor[index], 0) / descriptors.length);
}
