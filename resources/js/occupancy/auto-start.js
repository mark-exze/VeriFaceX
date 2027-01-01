export function canAutoStartOccupancy(assignment, { eligible, cameraAReady, hasCameraA, stopped, attempted }) {
    return Boolean(eligible && !stopped && !attempted && assignment?.cameraB
        && (!hasCameraA || (cameraAReady && assignment.distinct)));
}
