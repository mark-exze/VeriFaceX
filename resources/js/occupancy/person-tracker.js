import { OCCUPANCY_CONFIG } from './occupancy-config.js';
import { minimumCostAssignment } from './track-assignment.js';

export const filterPersonDetections = (detections, minimumScore = OCCUPANCY_CONFIG.personConfidenceThreshold) => detections
    .filter((detection) => detection.class === 'person' && detection.score >= minimumScore)
    .map((detection) => ({ bbox: detection.bbox, score: detection.score }));

export const sideOfHorizontalLine = (y, frameHeight, lineRatio, deadZoneRatio) => {
    const normalized = y / frameHeight;
    if (normalized < lineRatio - deadZoneRatio) return 'above';
    if (normalized > lineRatio + deadZoneRatio) return 'below';
    return 'line';
};

const centroid = ([x, y, width, height]) => ({ x: x + width / 2, y: y + height / 2 });
const distance = (a, b) => Math.hypot(a.x - b.x, a.y - b.y);

export class PersonTracker {
    constructor(config = {}) {
        this.config = { ...OCCUPANCY_CONFIG, ...config };
        this.tracks = new Map();
        this.nextTrackId = 1;
        this.frameNumber = 0;
    }

    reset() {
        this.tracks.clear();
        this.nextTrackId = 1;
        this.frameNumber = 0;
    }

    update(detections, frame) {
        this.frameNumber += 1;
        const people = filterPersonDetections(detections, this.config.personConfidenceThreshold);
        const unmatchedTrackIds = new Set(this.tracks.keys());
        const events = [];
        const visibleTracks = [];
        const maximumDistance = Math.hypot(frame.width, frame.height) * this.config.maximumAssociationDistanceRatio;
        const vertical = this.config.lineOrientation === 'vertical';
        const axis = vertical ? 'x' : 'y';
        const extent = vertical ? frame.width : frame.height;
        const side = (point) => sideOfHorizontalLine(point[axis], extent, this.config.linePositionRatio, this.config.lineDeadZoneRatio);
        const existingTracks = [...this.tracks.values()];
        const unmatchedCost = maximumDistance * (people.length + existingTracks.length + 1) * 4;
        const costs = people.map((person) => {
            const current = centroid(person.bbox);
            return [
                ...existingTracks.map((track) => {
                    if (distance(track.centroid, current) >= maximumDistance) return unmatchedCost * 2;
                    const steps = Math.min(2, track.missedFrames + 1);
                    const predicted = {
                        x: track.centroid.x + (track.velocity?.x ?? 0) * steps,
                        y: track.centroid.y + (track.velocity?.y ?? 0) * steps,
                    };
                    return distance(predicted, current);
                }),
                ...people.map(() => unmatchedCost),
            ];
        });
        const matches = new Map();
        minimumCostAssignment(costs).forEach((column, index) => {
            if (column < existingTracks.length && costs[index][column] < unmatchedCost) {
                const track = existingTracks[column];
                matches.set(index, track);
                unmatchedTrackIds.delete(track.id);
            }
        });

        for (const [index, person] of people.entries()) {
            const current = centroid(person.bbox);
            const matched = matches.get(index);

            const track = matched ?? {
                id: this.nextTrackId++,
                centroid: current,
                stableSide: side(current),
                stableCentroid: current,
                missedFrames: 0,
                lastCrossingFrame: Number.NEGATIVE_INFINITY,
            };
            unmatchedTrackIds.delete(track.id);

            const currentSide = side(current);
            const movement = Math.abs(current[axis] - track.stableCentroid[axis]);
            const movedEnough = movement >= extent * this.config.minimumCrossingMovementRatio;
            const entering = (track.stableSide === 'above') !== this.config.reverseDirection;
            const crossingDirection = entering ? 'IN' : 'OUT';
            const cooledDown = crossingDirection !== track.lastCrossingDirection
                || this.frameNumber - track.lastCrossingFrame > this.config.crossingCooldownFrames;

            if (currentSide !== 'line' && track.stableSide !== 'line' && currentSide !== track.stableSide && movedEnough && cooledDown) {
                events.push({
                    trackId: track.id,
                    direction: crossingDirection,
                    personBox: [...person.bbox],
                });
                track.lastCrossingFrame = this.frameNumber;
                track.lastCrossingDirection = crossingDirection;
            }
            if (currentSide !== 'line' && (currentSide === track.stableSide || track.stableSide === 'line' || movedEnough)) {
                track.stableSide = currentSide;
                track.stableCentroid = current;
            }

            if (matched) {
                const steps = track.missedFrames + 1;
                track.velocity = { x: (current.x - track.centroid.x) / steps, y: (current.y - track.centroid.y) / steps };
            }
            track.centroid = current;
            track.bbox = person.bbox;
            track.score = person.score;
            track.missedFrames = 0;
            this.tracks.set(track.id, track);
            visibleTracks.push(track);
        }

        for (const trackId of unmatchedTrackIds) {
            const track = this.tracks.get(trackId);
            track.missedFrames += 1;
            if (track.missedFrames > this.config.maximumMissedFrames) this.tracks.delete(trackId);
        }

        return { events, tracks: visibleTracks };
    }
}
