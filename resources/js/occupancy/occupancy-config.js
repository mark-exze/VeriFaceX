export const OCCUPANCY_CONFIG = Object.freeze({
    personConfidenceThreshold: 0.38,
    inferenceIntervalMs: 100,
    maximumAnalysisDimension: 640,
    linePositionRatio: 0.5,
    lineOrientation: 'vertical',
    reverseDirection: false,
    lineDeadZoneRatio: 0.025,
    minimumCrossingMovementRatio: 0.04,
    maximumAssociationDistanceRatio: 0.34,
    maximumMissedFrames: 15,
    crossingCooldownFrames: 12,
});
