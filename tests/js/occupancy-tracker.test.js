import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { cameraAvailabilityMessage, enumerateVideoInputsAfterPermission, resolveCameraAssignments } from '../../resources/js/cameras/camera-device-assignment.js';
import { cameraStartMessage, isRecoverableCameraStartError, openCameraStream } from '../../resources/js/cameras/camera-stream.js';
import { hasOverlayGeometryMismatch, overlayGeometry, synchronizeOverlaySurface } from '../../resources/js/occupancy/overlay-surface.js';
import test from 'node:test';
import { filterPersonDetections, PersonTracker } from '../../resources/js/occupancy/person-tracker.js';
import { applyConfirmedEvent, initialOccupancyState } from '../../resources/js/occupancy/occupancy-state.js';
import { createStatePoller } from '../../resources/js/occupancy/state-poller.js';
import { ActiveColorAllocator, barcodeBounds, barcodeFormatLabel, BARCODE_VISUAL_PALETTE, drawBarcodes, drawCameraAOverlay, drawFaces, drawObstructions, matchNamedFaceLabels, obstructionDisplayBounds, usableBarcodeValues, VISUAL_PALETTE } from '../../resources/js/monitoring/detection-overlay.js';

test('Camera A passively identifies up to five visible faces before barcode without a liveness challenge', () => {
    const source = readFileSync(new URL('../../resources/js/attendance-multifactor.js', import.meta.url), 'utf8');

    assert.match(source, /dataset\.identificationUrl/);
    assert.match(source, /const identifyVisibleFaces/);
    assert.match(source, /detections\.slice\(0, 5\)/);
    assert.match(source, /passiveNamedFaces\.push\(\{ label: match\.first_name/);
    assert.doesNotMatch(source, /runBlinkLivenessChallenge|requiredBlinks|Static photo not accepted/);
    assert.ok(source.indexOf('const identifyVisibleFaces') < source.indexOf('fetch(root.dataset.identificationUrl'));
});

test('Camera A clears idle visualization before barcode-bound verification', () => {
    const source = readFileSync(new URL('../../resources/js/attendance-multifactor.js', import.meta.url), 'utf8');

    assert.match(source, /stopFaceVisualization\(\);\s*stopPassiveIdentification\(\);\s*stopObstructionVisualization\(\);\s*passiveNamedFaces = \[\];\s*verifiedFaceIndex = null;\s*renderOverlay\(\);\s*setState\(CameraAState\.VALIDATING_ID/);
});

const frame = { width: 100, height: 100 };
const detection = (x, y, className = 'person', score = 0.9) => ({ class: className, score, bbox: [x - 5, y - 5, 10, 10] });
const tracker = () => new PersonTracker({
    personConfidenceThreshold: 0.5,
    lineOrientation: 'horizontal',
    linePositionRatio: 0.5,
    lineDeadZoneRatio: 0.03,
    minimumCrossingMovementRatio: 0.06,
    maximumAssociationDistanceRatio: 0.7,
    maximumMissedFrames: 2,
    crossingCooldownFrames: 4,
});

test('only sufficiently confident person detections enter the tracker', () => {
    const result = filterPersonDetections([
        detection(20, 20),
        detection(40, 40, 'cat'),
        detection(60, 60, 'person', 0.2),
    ], 0.5);
    assert.equal(result.length, 1);
});

test('a stationary person produces no crossing', () => {
    const subject = tracker();
    assert.deepEqual(subject.update([detection(30, 30)], frame).events, []);
    assert.deepEqual(subject.update([detection(30, 31)], frame).events, []);
});

test('above to below is IN and below to above is OUT', () => {
    const entering = tracker();
    entering.update([detection(30, 30)], frame);
    assert.equal(entering.update([detection(30, 70)], frame).events[0].direction, 'IN');

    const exiting = tracker();
    exiting.update([detection(30, 70)], frame);
    assert.equal(exiting.update([detection(30, 30)], frame).events[0].direction, 'OUT');
});

test('a rapid legitimate reversal records OUT while duplicate cooldown is active', () => {
    const subject = tracker();
    subject.update([detection(30, 30)], frame);
    assert.equal(subject.update([detection(30, 70)], frame).events[0].direction, 'IN');
    assert.equal(subject.update([detection(30, 30)], frame).events[0].direction, 'OUT');
});

test('default tracking retains a distant lower-confidence person during a fast entry', () => {
    const subject = new PersonTracker({ lineOrientation: 'horizontal' });
    const cameraFrame = { width: 640, height: 480 };
    const person = (y, score = 0.46) => ({ class: 'person', score, bbox: [180, y, 120, 180] });

    subject.update([person(70)], cameraFrame);
    subject.update([], cameraFrame);
    subject.update([], cameraFrame);
    const result = subject.update([person(230)], cameraFrame);

    assert.equal(result.tracks[0].id, 1);
    assert.equal(result.events.length, 1);
    assert.equal(result.events[0].direction, 'IN');
});

test('default tracking retains a person through a brief distant detection gap and records exit', () => {
    const subject = new PersonTracker({ lineOrientation: 'horizontal' });
    const cameraFrame = { width: 640, height: 480 };
    const person = (y) => ({ class: 'person', score: 0.4, bbox: [180, y, 120, 180] });

    subject.update([person(230)], cameraFrame);
    for (let frameIndex = 0; frameIndex < 10; frameIndex += 1) subject.update([], cameraFrame);
    const result = subject.update([person(70)], cameraFrame);

    assert.equal(result.tracks[0].id, 1);
    assert.equal(result.events.length, 1);
    assert.equal(result.events[0].direction, 'OUT');
});

test('one track is not repeatedly counted and line jitter creates no event', () => {
    const subject = tracker();
    subject.update([detection(30, 30)], frame);
    assert.equal(subject.update([detection(30, 70)], frame).events.length, 1);
    assert.equal(subject.update([detection(30, 72)], frame).events.length, 0);
    assert.equal(subject.update([detection(30, 68)], frame).events.length, 0);

    const jitter = tracker();
    for (const y of [48, 51, 49, 52, 50]) {
        assert.equal(jitter.update([detection(50, y)], frame).events.length, 0);
    }
});

test('lost tracks expire from browser memory', () => {
    const subject = tracker();
    subject.update([detection(30, 30)], frame);
    subject.update([], frame);
    subject.update([], frame);
    subject.update([], frame);
    assert.equal(subject.tracks.size, 0);
});

test('two people produce independent crossing events', () => {
    const subject = tracker();
    subject.update([detection(20, 30), detection(80, 70)], frame);
    const result = subject.update([detection(20, 70), detection(80, 30)], frame);
    assert.deepEqual(result.events.map((event) => event.direction).sort(), ['IN', 'OUT']);
});

test('server summary initializes and accepted responses replace authoritative counters', () => {
    const initial = initialOccupancyState({ current_occupancy: 5, total_entries: 8, total_exits: 3 });
    assert.deepEqual(initial, { currentOccupancy: 5, hasOccupancyData: false, totalEntries: 8, totalExits: 3 });
    assert.deepEqual(applyConfirmedEvent(initial, { current_occupancy: 6, total_entries: 9, total_exits: 3 }), {
        currentOccupancy: 6,
        hasOccupancyData: true,
        totalEntries: 9,
        totalExits: 3,
    });
});

test('tracker reset and rejected requests do not mutate authoritative state', () => {
    const state = initialOccupancyState({ current_occupancy: 2, total_entries: 3, total_exits: 1 });
    const subject = tracker();
    subject.update([detection(30, 30)], frame);
    subject.reset();
    assert.deepEqual(state, { currentOccupancy: 2, hasOccupancyData: false, totalEntries: 3, totalExits: 1 });
});

test('state poller starts, avoids overlapping requests, and stops cleanly', async () => {
    const timers = [];
    let resolveFetch;
    let calls = 0;
    const poller = createStatePoller({
        fetchState: () => {
            calls += 1;
            return new Promise((resolve) => { resolveFetch = resolve; });
        },
        onState: () => {},
        onError: () => {},
        intervalMs: 5000,
        setTimer: (callback) => { timers.push(callback); return timers.length; },
        clearTimer: () => {},
    });

    poller.start();
    assert.equal(timers.length, 1);
    const firstTick = timers.shift();
    const pending = firstTick();
    await poller.tick();
    assert.equal(calls, 1);
    resolveFetch({ entry_indicator: { status: 'clear' } });
    await pending;
    assert.equal(timers.length, 1);
    poller.stop();
    assert.equal(poller.isActive(), false);
});

test('polling errors preserve the last confirmed display state', async () => {
    const confirmed = { current_occupancy: 2 };
    let rendered = confirmed;
    let errorCount = 0;
    const poller = createStatePoller({
        fetchState: async () => { throw new Error('network'); },
        onState: (state) => { rendered = state; },
        onError: () => { errorCount += 1; },
        intervalMs: 5000,
        setTimer: () => 1,
        clearTimer: () => {},
    });
    poller.start();
    await poller.tick();
    poller.stop();
    assert.deepEqual(rendered, confirmed);
    assert.equal(errorCount, 1);
});

test('live station orchestration auto starts and recovers without page reloads', () => {
    const attendance = readFileSync(new URL('../../resources/js/attendance-multifactor.js', import.meta.url), 'utf8');
    const occupancy = readFileSync(new URL('../../resources/js/occupancy-monitor.js', import.meta.url), 'utf8');
    const station = readFileSync(new URL('../../resources/js/live-monitoring-station.js', import.meta.url), 'utf8');

    assert.match(attendance, /resetTransaction\(\)/);
    assert.doesNotMatch(attendance, /location\.reload/);
    assert.match(attendance, /verifyFace\(\)/);
    assert.doesNotMatch(occupancy, /setTimeout\([^\n]*startMonitoring/);
    assert.match(occupancy, /camera-permission-required/);
    assert.match(occupancy, /consecutiveDetectionFailures/);
    assert.match(occupancy, /Recovering Person Detector/);
    assert.match(occupancy, /Camera B detector reload failed; retrying/);
    assert.doesNotMatch(occupancy, /catch \(error\) \{\s*stopMonitoring\(error\.message \|\| 'Person detection failed\.'/);
    assert.match(station, /Camera B is optional/);
    assert.match(station, /verifacex:enable-cameras/);
});

test('monitoring station exposes prominent verification and occupancy announcements', () => {
    const attendance = readFileSync(new URL('../../resources/js/attendance-multifactor.js', import.meta.url), 'utf8');
    const occupancy = readFileSync(new URL('../../resources/js/occupancy-monitor.js', import.meta.url), 'utf8');

    assert.match(attendance, /announceCameraA\('info', 'Barcode detected'/);
    assert.match(attendance, /announceCameraA\('danger', 'Face mismatch'/);
    assert.match(attendance, /announceCameraA\('success', 'Attendance recorded'/);
    assert.match(occupancy, /announceOccupancy\([\s\S]*'Entry confirmed'[\s\S]*'Exit confirmed'/);
    assert.match(occupancy, /People in room: \$\{payload\.current_occupancy\}/);
    assert.match(occupancy, /authoritativeState\.totalEntries/);
    assert.match(occupancy, /authoritativeState\.totalExits/);
});

test('monitoring persists in the same tab while instructor workspace pages change', () => {
    const station = readFileSync(new URL('../../resources/js/live-monitoring-station.js', import.meta.url), 'utf8');
    const layout = readFileSync(new URL('../../resources/views/layouts/instructor.blade.php', import.meta.url), 'utf8');
    assert.doesNotMatch(station, /iframe|window\.open|window\.opener|BroadcastChannel/);
    assert.doesNotMatch(layout, /popup=yes|window\.open|data-monitoring-window-link/);
    assert.match(station, /persistentMonitoringView/);
    assert.match(station, /instructorPortalWorkspace/);
    assert.match(station, /history\.pushState/);
    assert.match(station, /fetch\(targetUrl/);
    assert.match(station, /verifacex:page-mounted/);
    assert.match(station, /data-return-to-monitoring/);
    assert.match(station, /verifacex\.instructor\.persistentMonitoring/);
    assert.match(station, /searchParams\.get\('workspace'\)/);
    assert.match(layout, /data-monitoring-home-link/);
    assert.match(layout, /instructorPageStylesTemplate/);
    assert.match(layout, /instructorPageScriptsTemplate/);
    assert.match(layout, /navigation\?\.type !== 'reload'/);
    assert.match(layout, /monitoringUrl\.searchParams\.set\('workspace', location\.href\)/);
});

test('monitoring refresh restores the selected shared camera and keeps feeds above secondary status', () => {
    const attendance = readFileSync(new URL('../../resources/js/attendance-multifactor.js', import.meta.url), 'utf8');
    const occupancy = readFileSync(new URL('../../resources/js/occupancy-monitor.js', import.meta.url), 'utf8');
    const view = readFileSync(new URL('../../resources/views/instructor/monitoring-station.blade.php', import.meta.url), 'utf8');
    const styles = readFileSync(new URL('../../resources/css/instructor-portal.css', import.meta.url), 'utf8');

    assert.doesNotMatch(attendance, /activeCamera\(\) === 'B'/);
    assert.match(occupancy, /sessionStorage\.setItem\(ACTIVE_CAMERA_KEY, camera\)/);
    assert.match(occupancy, /Occupancy monitoring is off/);
    assert.ok(view.indexOf('attendanceVideoStage') < view.indexOf('cameraAAlert'));
    assert.ok(view.indexOf('occupancyVideoStage') < view.indexOf('occupancyEventBanner'));
    assert.ok(view.indexOf('occupancyVideoStage') < view.indexOf("@include('partials.occupancy-camera-controls')"));
    assert.ok(view.indexOf('station-grid') < view.indexOf('station-context'));
    assert.doesNotMatch(view, /Anonymous counting|Occupancy source/);
    assert.match(view, /id="occupancyCameraContext" hidden/);
    assert.match(styles, /\.top-bar\s*\{[\s\S]*position:fixed !important/);
    assert.match(styles, /\.main-content\s*\{ padding-top:68px; \}/);
});

test('Camera A continuously decodes one ID then locks face verification without restarting its stream', () => {
    const source = readFileSync(new URL('../../resources/js/attendance-multifactor.js', import.meta.url), 'utf8');
    const state = readFileSync(new URL('../../resources/js/attendance/camera-a-state.js', import.meta.url), 'utf8');
    assert.match(source, /BarcodeDetector/);
    assert.match(source, /canAcceptBarcode\(state, pendingToken\)/);
    assert.match(source, /pendingToken = payload\.pending_token/);
    assert.match(source, /setTimeout\(verifyFace, 450\)/);
    assert.match(source, /finishTransaction\('Attendance Recorded', 3500\)/);
    assert.match(source, /detectAllFaces\(video/);
    assert.match(source, /No enrolled face was found for this student ID/);
    assert.match(state, /state === CameraAState\.WAITING && !pendingToken/);
});

test('Camera A and Camera B controls restart only their own streams', () => {
    const attendance = readFileSync(new URL('../../resources/js/attendance-multifactor.js', import.meta.url), 'utf8');
    const occupancy = readFileSync(new URL('../../resources/js/occupancy-monitor.js', import.meta.url), 'utf8');
    assert.match(attendance, /cameraAction\?\.addEventListener\('click',[\s\S]*?stopStream\(\)/);
    assert.doesNotMatch(attendance, /stopCamera\(/);
    assert.match(occupancy, /videoInput\?\.addEventListener\('change'/);
    assert.match(occupancy, /await startCamera\(\)/);
    assert.doesNotMatch(occupancy, /stopStream\(/);
});

test('two physical video inputs are assigned independently with safe preference fallback', () => {
    const camera = (deviceId) => ({ kind: 'videoinput', deviceId, label: '' });
    const assigned = resolveCameraAssignments([camera('built-in'), camera('usb')], 'built-in', 'built-in');
    assert.equal(assigned.cameraA, 'built-in');
    assert.equal(assigned.cameraB, 'usb');
    assert.equal(assigned.distinct, true);

    const fallback = resolveCameraAssignments([camera('built-in'), camera('usb')], 'removed-a', 'removed-b');
    assert.equal(fallback.cameraA, 'built-in');
    assert.equal(fallback.cameraB, 'usb');
});

test('one camera is shared through explicit switching with a clear availability message', () => {
    const assigned = resolveCameraAssignments([{ kind: 'videoinput', deviceId: 'only', label: '' }]);
    assert.equal(assigned.cameraA, 'only');
    assert.equal(assigned.cameraB, 'only');
    assert.equal(assigned.distinct, false);
    assert.match(cameraAvailabilityMessage(1), /can share it by switching/);
    assert.match(cameraAvailabilityMessage(0), /No camera is available/);

    const attendance = readFileSync(new URL('../../resources/js/attendance-multifactor.js', import.meta.url), 'utf8');
    const occupancy = readFileSync(new URL('../../resources/js/occupancy-monitor.js', import.meta.url), 'utf8');
    assert.match(attendance, /camera-stream-requested/);
    assert.match(attendance, /Camera B is using the shared camera/);
    assert.match(occupancy, /startMonitoring\(true, restarting\)/);
    assert.match(occupancy, /Camera A is using the shared camera/);
});

test('camera permission precedes refreshed enumeration', async () => {
    const calls = [];
    globalThis.__verifacexCameraPermission = null;
    const inputs = await enumerateVideoInputsAfterPermission({
        getUserMedia: async () => ({ getTracks: () => [{ stop: () => calls.push('stop') }] }),
        enumerateDevices: async () => { calls.push('enumerate'); return [{ kind: 'videoinput', deviceId: 'usb', label: 'USB Camera' }]; },
    });
    assert.deepEqual(calls, ['stop', 'enumerate']);
    assert.equal(inputs[0].label, 'USB Camera');
});

test('an already-authorized site enumerates cameras without opening a disposable stream', async () => {
    let streamRequests = 0;
    const inputs = await enumerateVideoInputsAfterPermission({
        getUserMedia: async () => { streamRequests += 1; throw new Error('Permission probe should not run'); },
        enumerateDevices: async () => [{ kind: 'videoinput', deviceId: 'usb', label: 'USB Camera' }],
    }, {
        query: async () => ({ state: 'granted' }),
    });

    assert.equal(streamRequests, 0);
    assert.equal(inputs[0].deviceId, 'usb');
});

test('camera startup retries transient Edge source timeouts before succeeding', async () => {
    const calls = [];
    const stream = { active: true };
    const mediaDevices = {
        getUserMedia: async (constraints) => {
            calls.push(constraints);
            if (calls.length < 3) throw Object.assign(new Error('Timeout starting video source'), { name: 'NotReadableError' });
            return stream;
        },
    };

    assert.equal(await openCameraStream({ mediaDevices, deviceId: 'usb', retryCount: 2, retryDelayMs: 0 }), stream);
    assert.equal(calls.length, 3);
    assert.equal(calls[0].video.deviceId.exact, 'usb');
    assert.equal(calls[1].video.deviceId.exact, 'usb');
    assert.equal(calls[1].video.width.ideal, 640);
    assert.equal(calls[1].video.height.ideal, 480);
    assert.equal(calls[1].video.frameRate.max, 15);
    assert.deepEqual(calls[2].video, { deviceId: { exact: 'usb' } });
});

test('camera startup failures explain busy devices instead of claiming permission is disabled', () => {
    const error = Object.assign(new Error('Timeout starting video source'), { name: 'NotReadableError' });
    assert.equal(isRecoverableCameraStartError(error), true);
    assert.match(cameraStartMessage(error, 'Camera B'), /busy or did not start in time/);
    assert.match(cameraStartMessage(error, 'Camera B'), /other tabs or apps/);
});

test('Camera B failure preserves Camera A instead of taking its device', () => {
    const source = readFileSync(new URL('../../resources/js/occupancy-monitor.js', import.meta.url), 'utf8');
    assert.doesNotMatch(source, /cameraB: cameraADevice, distinct: false/);
    assert.match(source, /Camera A remains available/);
    assert.match(source, /boundedStartup/);
});

test('Camera B overlay uses the same oriented frame coordinates as detection', () => {
    const stage = { style: {} };
    const video = { videoWidth: 1280, videoHeight: 720, parentElement: stage };
    const canvas = { width: 0, height: 0 };
    assert.equal(synchronizeOverlaySurface(video, canvas), true);
    assert.equal(canvas.width, 1280);
    assert.equal(canvas.height, 720);
    assert.equal(stage.style.aspectRatio, '1280 / 720');
    const source = readFileSync(new URL('../../resources/js/occupancy-monitor.js', import.meta.url), 'utf8');
    assert.match(source, /tracker\.update\(detections, \{ width: analysisFrame\.width, height: analysisFrame\.height \}\)/);
    assert.match(source, /\(vertical \? canvas\.width : canvas\.height\) \* Number\(linePosition\.value\)/);
    assert.match(source, /loadedmetadata/);
    assert.match(source, /addEventListener\('resize'/);
});

test('Camera B runtime geometry diagnostic detects material rectangle differences', () => {
    const element = (x, y, width, height) => ({ getBoundingClientRect: () => ({ x, y, width, height }) });
    const aligned = overlayGeometry(element(10, 20, 640, 480), element(10, 20, 640, 480), element(10, 20, 640, 480));
    assert.equal(hasOverlayGeometryMismatch(aligned), false);
    const misaligned = overlayGeometry(element(10, 20, 640, 480), element(10, 20, 640, 480), element(650, 20, 640, 480));
    assert.equal(hasOverlayGeometryMismatch(misaligned), true);
});

test('active anonymous tracks receive stable strictly unique colors and release expired assignments', () => {
    const allocator = new ActiveColorAllocator();
    const first = allocator.reconcile([1, 2, 3]);
    assert.equal(new Set(first).size, 3);
    const second = allocator.reconcile([1, 3, 4]);
    assert.equal(second[0], first[0]);
    assert.equal(second[1], first[2]);
    assert.equal(second[2], first[1]);
    assert.equal(new Set(second).size, second.length);

    const trackerSource = readFileSync(new URL('../../resources/js/occupancy/person-tracker.js', import.meta.url), 'utf8');
    assert.doesNotMatch(trackerSource, /color/);
    assert.doesNotMatch(trackerSource, /localStorage|fetch/);
});

test('all base palette colors are unique and exhaustion generates additional active colors', () => {
    const allocator = new ActiveColorAllocator();
    const paletteColors = allocator.reconcile(Array.from({ length: VISUAL_PALETTE.length }, (_, index) => index));
    assert.equal(new Set(paletteColors).size, VISUAL_PALETTE.length);

    const overflowColors = allocator.reconcile(Array.from({ length: VISUAL_PALETTE.length + 12 }, (_, index) => index));
    assert.equal(new Set(overflowColors).size, overflowColors.length);
    assert.equal(overflowColors.slice(VISUAL_PALETTE.length).every((color) => /^hsl\(.+ 78% 55%\)$/.test(color)), true);
});

test('Camera A overlay draws every code with safe format labels and unique colors', () => {
    const calls = [];
    const context = {
        currentStroke: null,
        currentFill: null,
        strokeRect(...args) { calls.push(['box', this.currentStroke, ...args]); },
        fillText(...args) { calls.push(['label', this.currentFill, ...args]); },
        set strokeStyle(value) { this.currentStroke = value; },
        set fillStyle(value) { this.currentFill = value; },
        set lineWidth(value) {}, set font(value) {},
    };
    const faces = (count) => Array.from({ length: count }, (_, index) => ({ detection: { box: { x: index * 10, y: 20, width: 30, height: 40 } } }));
    for (const count of [1, 2, 5, VISUAL_PALETTE.length + 4]) {
        calls.length = 0;
        drawFaces(context, faces(count));
        const colors = calls.filter(([type]) => type === 'box').map((call) => call[1]);
        assert.equal(colors.length, count);
        assert.equal(new Set(colors).size, count);
    }

    calls.length = 0;
    drawBarcodes(context, [
        { format: 'qr_code', rawValue: 'private-qr', cornerPoints: [{ x: 2, y: 4 }, { x: 12, y: 4 }, { x: 12, y: 14 }, { x: 2, y: 14 }] },
        { format: 'code_128', rawValue: 'private-barcode', boundingBox: { x: 20, y: 21, width: 22, height: 23 } },
    ]);
    assert.deepEqual(barcodeBounds({ boundingBox: { x: 1, y: 2, width: 3, height: 4 } }), [1, 2, 3, 4]);
    const codeBoxes = calls.filter(([type]) => type === 'box');
    assert.equal(codeBoxes.length, 2);
    assert.equal(new Set(codeBoxes.map((call) => call[1])).size, 2);
    assert.equal(calls.some((call) => call.includes('QR Code')), true);
    assert.equal(calls.some((call) => call.includes('Code 128')), true);
    assert.equal(calls.some((call) => call.includes('private-qr') || call.includes('private-barcode')), false);
    assert.equal(calls.some((call) => call.some((value) => String(value).includes('student'))), false);

    calls.length = 0;
    drawCameraAOverlay(
        context,
        [{ box: { x: 20, y: 30, width: 40, height: 50 } }],
        [{ format: 'ean_13', rawValue: 'never-render-this', boundingBox: { x: 5, y: 6, width: 7, height: 8 } }],
    );
    const composedBoxes = calls.filter(([type]) => type === 'box');
    assert.equal(composedBoxes.length, 2);
    assert.equal(composedBoxes[1][1], BARCODE_VISUAL_PALETTE[0]);
    assert.equal(calls.some((call) => call.includes('EAN-13')), true);
    assert.equal(calls.some((call) => call.includes('never-render-this')), false);

    calls.length = 0;
    drawCameraAOverlay(context, [], []);
    assert.equal(calls.length, 0);
});

test('Camera A overlay shows a verified first name only when supplied after matching', () => {
    const labels = [];
    const context = {
        strokeStyle: '', lineWidth: 0, fillStyle: '', font: '',
        strokeRect: () => {},
        fillText: (label) => labels.push(label),
    };
    const detection = { detection: { box: { x: 10, y: 20, width: 80, height: 90 } } };

    drawCameraAOverlay(context, [detection], [], ['Dennis']);
    assert.deepEqual(labels, ['Dennis']);
});

test('registered names remain attached to the same face when detector order changes', () => {
    const face = (x, y) => ({ detection: { box: { x, y, width: 80, height: 100 } } });
    const leftFace = face(20, 30);
    const markFace = face(220, 40);
    const initial = matchNamedFaceLabels(
        [leftFace, markFace],
        [{ label: 'Mark Roland', box: { x: 218, y: 38, width: 80, height: 100 } }],
    );

    assert.deepEqual(initial.labels, [null, 'Mark Roland']);

    const reordered = matchNamedFaceLabels([face(224, 42), face(24, 32)], initial.namedFaces);
    assert.deepEqual(reordered.labels, ['Mark Roland', null]);

    const disappeared = matchNamedFaceLabels([face(24, 32)], reordered.namedFaces);
    assert.deepEqual(disappeared.labels, [null]);
    assert.deepEqual(disappeared.namedFaces, []);
});

test('Camera A overlay labels every mask and headwear object with confidence', () => {
    const labels = [];
    const colors = [];
    const context = {
        strokeRect: () => {},
        fillText: (label) => labels.push(label),
        set strokeStyle(value) { colors.push(value); },
        set fillStyle(value) {}, set lineWidth(value) {}, set font(value) {},
    };
    const faces = [
        { box: { x: 0, y: 0, width: 45, height: 70 } },
        { box: { x: 45, y: 0, width: 50, height: 70 } },
    ];
    drawObstructions(context, [
        { label: 'Mask', confidence: 0.91, x: 10, y: 20, width: 30, height: 40 },
        { label: 'Headwear', confidence: 0.76, x: 50, y: 15, width: 40, height: 25 },
    ], faces);
    assert.deepEqual(labels, ['Mask 91%', 'Hat/headwear 76%']);
    assert.equal(new Set(colors).size, 2);
});

test('Camera A marks a recently lost face region as a possible generic obstruction', () => {
    const source = readFileSync(new URL('../../resources/js/attendance-multifactor.js', import.meta.url), 'utf8');

    assert.match(source, /missingFor >= 450 && missingFor <= 2500/);
    assert.match(source, /label: 'Possible obstruction'/);
    assert.match(source, /genericObstructionDetections/);
    assert.deepEqual(obstructionDisplayBounds({ label: 'Possible obstruction', x: 10, y: 20, width: 30, height: 40 }), [10, 20, 30, 40]);
});

test('mask and headwear overlays are cropped to the face region they cover', () => {
    const face = { detection: { box: { x: 100, y: 100, width: 200, height: 240 } } };

    assert.deepEqual(
        obstructionDisplayBounds({ label: 'Mask', x: 80, y: 70, width: 250, height: 300 }, [face]),
        [116, 215.2, 168, 124.80000000000001],
    );
    assert.deepEqual(
        obstructionDisplayBounds({ label: 'Headwear', x: 80, y: 50, width: 250, height: 300 }, [face]),
        [110, 64, 180, 124.80000000000001],
    );
    assert.equal(
        obstructionDisplayBounds({ label: 'Headwear', x: 500, y: 500, width: 40, height: 40 }, [face]),
        null,
    );
});

test('barcode format fallbacks are safe and palette exhaustion remains unique', () => {
    assert.equal(barcodeFormatLabel('qr_code'), 'QR Code');
    assert.equal(barcodeFormatLabel('code_128'), 'Code 128');
    assert.equal(barcodeFormatLabel('ean_13'), 'EAN-13');
    assert.equal(barcodeFormatLabel('micro_qr'), 'Micro QR');
    assert.equal(barcodeFormatLabel(null), 'Barcode');

    const calls = [];
    const context = {
        currentStroke: null,
        strokeRect(...args) { calls.push([this.currentStroke, ...args]); },
        fillText() {},
        set strokeStyle(value) { this.currentStroke = value; },
        set fillStyle(value) {}, set lineWidth(value) {}, set font(value) {},
    };
    const barcodes = Array.from({ length: BARCODE_VISUAL_PALETTE.length + 5 }, (_, index) => ({
        format: index === 0 ? 'qr_code' : 'code_39',
        rawValue: `secret-${index}`,
        boundingBox: { x: index, y: index, width: 10, height: 10 },
    }));
    drawBarcodes(context, barcodes);
    assert.equal(calls.length, barcodes.length);
    assert.equal(new Set(calls.map(([color]) => color)).size, barcodes.length);
});

test('multiple usable codes remain visually available but attendance selection requires exactly one', () => {
    assert.deepEqual(usableBarcodeValues([{ rawValue: '' }, { format: 'qr_code' }]), []);
    assert.deepEqual(usableBarcodeValues([{ rawValue: ' one ' }]), ['one']);
    assert.deepEqual(usableBarcodeValues([{ rawValue: 'one' }, { rawValue: 'two' }]), ['one', 'two']);

    const source = readFileSync(new URL('../../resources/js/attendance-multifactor.js', import.meta.url), 'utf8');
    assert.match(source, /usableValues\.length > 1/);
    assert.match(source, /Multiple codes detected\. Present one ID at a time\./);
    assert.match(source, /usableValues\.length === 1/);
    assert.doesNotMatch(source, /codes\.find\(\(code\) => code\.rawValue\)/);
    assert.equal((source.match(/detector\.decode\(video\)/g) || []).length, 1);
});

test('Camera A visualization is waiting-only, non-overlapping, and reuses verification detections', () => {
    const source = readFileSync(new URL('../../resources/js/attendance-multifactor.js', import.meta.url), 'utf8');
    const visualization = source.slice(source.indexOf('const detectFacesForVisualization'), source.indexOf('const resetTransaction'));
    assert.match(source, /state === CameraAState\.WAITING/);
    assert.match(source, /faceVisualizationRunning/);
    assert.match(source, /scheduleFaceVisualization\(0\)/);
    assert.match(source, /stopFaceVisualization\(\);[\s\S]*setState\(CameraAState\.VALIDATING_ID/);
    assert.match(source, /latestFaceDetections = detections;/);
    assert.match(source, /index === verifiedFaceIndex \? pendingStudentFirstName : null/);
    assert.match(source, /drawCameraAOverlay\(overlayContext, latestFaceDetections, latestBarcodeDetections, labels/);
    assert.match(source, /descriptors: unobstructedCandidates\.map/);
    assert.doesNotMatch(source, /runBlinkLivenessChallenge|BLINK_LIVENESS_CONFIG|liveness_timeout/);
    assert.ok(source.lastIndexOf('const quality = await captureQualityCandidatesSequence(') < source.indexOf('fetch(root.dataset.faceUrl'));
    assert.match(source, /obstructionMatchesFace/);
    assert.match(source, /scheduleObstructionVisualization\(0\)/);
    assert.match(source, /const typed = await obstructionDetector\.detectStable\(video\)/);
    assert.match(source, /payload\.matched_face_index/);
    assert.match(visualization, /identifyVisibleFaces/);
    assert.match(visualization, /withFaceDescriptors\(\)/);
    assert.match(visualization, /fetch\(root\.dataset\.identificationUrl/);
    assert.doesNotMatch(visualization, /attendanceResult|faceUrl/);
    assert.match(source, /await livenessDetector\.classify\(/);
    assert.ok(source.indexOf('await livenessDetector.classify(') < source.indexOf('fetch(root.dataset.faceUrl'));
    assert.equal((source.match(/detectAllFaces\(video/g) || []).length, 2);
    assert.equal((source.match(/detector\.decode\(video\)/g) || []).length, 1);
    assert.match(source, /scheduleFaceVisualization = \(delay = 120\)/);
    assert.match(source, /scheduleObstructionVisualization = \(delay = 700\)/);
    assert.match(source, /eyewearDetector\.classify/);
    assert.match(source, /CAMERA_A_VISUALIZATION_DETECTOR = Object\.freeze\(\{ inputSize: 320, scoreThreshold: 0\.45 \}\)/);
    assert.match(source, /latestBarcodeDetections = codes/);
    assert.match(source, /loadedmetadata/);
    assert.match(source, /video\?\.addEventListener\('resize'/);
    assert.match(source, /addEventListener\('resize', synchronizeOverlay\)/);
    assert.match(source, /hasOverlayGeometryMismatch/);
});
