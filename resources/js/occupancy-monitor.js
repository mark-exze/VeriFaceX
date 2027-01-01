import * as tf from '@tensorflow/tfjs';
import { loadPersonDetector } from './occupancy/person-detector.js';
import { boundedStartup } from './occupancy/startup.js';
import { canAutoStartOccupancy } from './occupancy/auto-start.js';
import { readMonitoringResponse } from './monitoring/api-response.js';
import * as faceapi from '@vladmandic/face-api';
import { OCCUPANCY_CONFIG } from './occupancy/occupancy-config.js';
import { initialOccupancyState, applyConfirmedEvent } from './occupancy/occupancy-state.js';
import { PersonTracker } from './occupancy/person-tracker.js';
import { createStatePoller } from './occupancy/state-poller.js';
import { hasOverlayGeometryMismatch, overlayGeometry, synchronizeOverlaySurface } from './occupancy/overlay-surface.js';
import { ActiveColorAllocator, drawTrackedPeople } from './monitoring/detection-overlay.js';
import { emitMonitoringAudio } from './monitoring/audio-notifications.js';
import { cameraAvailabilityMessage, CAMERA_A_KEY, CAMERA_B_KEY, enumerateVideoInputsAfterPermission, resolveCameraAssignments, swapOccupiedCamera } from './cameras/camera-device-assignment.js';
import { cameraStartMessage, isRecoverableCameraStartError, openCameraStream } from './cameras/camera-stream.js';
import { cameraZoomRange, applyCameraZoom } from './cameras/camera-zoom.js';
import { renderCameraFrame } from './occupancy/camera-frame.js';
import { initializeDetectorBackend } from './occupancy/detector-backend.js';
import { cameraPreferences } from './cameras/camera-preferences.js';

const root = document.getElementById('occupancyMonitorApp');

if (root) {
    const ACTIVE_CAMERA_KEY = 'verifacex.monitoring.active-camera';
    const rememberActiveCamera = (camera) => { try { window.sessionStorage.setItem(ACTIVE_CAMERA_KEY, camera); } catch { /* Optional refresh recovery. */ } };
    const initial = JSON.parse(document.getElementById('occupancyInitialState').textContent);
    const cameraContext = document.getElementById('occupancyCameraContext');
    const videoInput = document.getElementById('occupancyVideoInput');
    const video = document.getElementById('occupancyVideo');
    const canvas = document.getElementById('occupancyOverlay');
    const videoStage = document.getElementById('occupancyVideoStage') ?? video?.closest('.video-stage');
    const context = canvas?.getContext('2d');
    const startButton = document.getElementById('startOccupancyMonitor');
    const restartInHeader = startButton?.hasAttribute('data-camera-start-restart');
    const stopButton = document.getElementById('stopOccupancyMonitor');
    const status = document.getElementById('occupancyStatus');
    const cameraState = document.getElementById('cameraBStatus');
    const currentCount = document.getElementById('currentOccupancy');
    const occupancyDataState = document.getElementById('occupancyDataState');
    const entryCount = document.getElementById('occupancyEntries');
    const exitCount = document.getElementById('occupancyExits');
    const recentEvents = document.getElementById('occupancyRecentEvents');
    const occupancyEventBanner = document.getElementById('occupancyEventBanner');
    const occupancyEventLabel = document.getElementById('occupancyEventLabel');
    const occupancyEventMessage = document.getElementById('occupancyEventMessage');
    const occupancyEventDetail = document.getElementById('occupancyEventDetail');
    const linePosition = document.getElementById('occupancyLinePosition');
    const lineOrientation = document.getElementById('occupancyLineOrientation');
    const lineDirection = document.getElementById('occupancyLineDirection');
    const zoomInput = document.getElementById('occupancyCameraZoom');
    const zoomHelp = document.getElementById('occupancyZoomHelp');
    const viewRatio = document.getElementById('occupancyViewRatio');
    const viewRotation = document.getElementById('occupancyViewRotation');
    const personBoxMode = document.getElementById('occupancyPersonBox');
    const settings = cameraPreferences({
        getItem: key => window.localStorage.getItem(key),
        setItem: (key, value) => window.localStorage.setItem(key, value),
    }, root.closest('[data-room-id]')?.dataset.roomId || cameraContext?.value || 'default');
    const controls = { position: linePosition, orientation: lineOrientation, direction: lineDirection,
        ratio: viewRatio, rotation: viewRotation, personBox: personBoxMode };
    const restoreSettings = () => {
        const saved = settings.read();
        if (lineOrientation) lineOrientation.value = saved.orientation || 'vertical';
        for (const [name, control] of Object.entries(controls)) if (control && saved[name] !== undefined) control.value = saved[name];
    };
    restoreSettings();
    const saveSettings = () => settings.save(Object.fromEntries(Object.entries(controls)
        .filter(([, control]) => control).map(([name, control]) => [name, control.value])));
    try {
        if (personBoxMode && settings.read().personBox === undefined) personBoxMode.value = window.localStorage.getItem('verifacex.cameraB.personBox') === 'center' ? 'center' : 'full';
    } catch { /* Settings remain available without storage. */ }
    personBoxMode?.addEventListener('change', () => {
        try { window.localStorage.setItem('verifacex.cameraB.personBox', personBoxMode.value); } catch { /* Optional preference. */ }
    });
    for (const control of Object.values(controls)) {
        control?.addEventListener('input', saveSettings);
        control?.addEventListener('change', saveSettings);
    }
    const analysisFrame = document.createElement('canvas');
    const previewFrame = document.createElement('canvas');
    previewFrame.setAttribute('aria-hidden', 'true');
    previewFrame.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;object-fit:contain;pointer-events:none;z-index:1';
    canvas.style.objectFit = 'contain';
    video.style.visibility = 'hidden';
    videoStage?.insertBefore(previewFrame, canvas);
    let previewRequest = null;
    let lastPreviewTime = 0;
    const renderPreview = (time = performance.now()) => {
        if (!stream?.active) return;
        if (time - lastPreviewTime >= 1000 / 30) {
            renderCameraFrame(video, previewFrame, viewRotation?.value ?? 0, viewRatio?.value ?? 'original', 960);
            lastPreviewTime = time;
        }
        previewRequest = window.requestAnimationFrame(renderPreview);
    };
    const settingsDialog = document.getElementById('occupancySettingsDialog');
    const settingsButton = document.getElementById('occupancySettingsButton');
    settingsButton?.addEventListener('click', () => {
        if (!settingsDialog?.open) settingsDialog?.showModal();
    });
    document.getElementById('occupancySettingsClose')?.addEventListener('click', () => settingsDialog?.close());
    settingsDialog?.addEventListener('close', () => settingsButton?.focus());
    let calibrationRevision = 0;
    let zoomChanging = false;
    const comparisonAttendance = document.getElementById('monitorComparisonAttendance');
    const comparisonOccupancy = document.getElementById('monitorComparisonOccupancy');
    const comparisonDifference = document.getElementById('monitorComparisonDifference');
    const comparisonStatus = document.getElementById('monitorComparisonStatus');
    const comparisonMessage = document.getElementById('monitorComparisonMessage');
    const entryIndicatorStatus = document.getElementById('monitorEntryIndicatorStatus');
    const entryIndicatorMagnitude = document.getElementById('monitorEntryIndicatorMagnitude');
    const entryIndicatorMessage = document.getElementById('monitorEntryIndicatorMessage');
    const tracker = new PersonTracker();
    const trackColors = new ActiveColorAllocator();
    let authoritativeState = initialOccupancyState(initial);
    let monitoringEligible = Boolean(initial.monitoring_eligible);
    let stream = null;
    let detector = null;
    let monitoring = false;
    let starting = false;
    let startupVersion = 0;
    let inferenceTimer = null;
    let eventQueue = Promise.resolve();
    let entryEvidenceQueue = Promise.resolve();
    let pendingEntryEvidence = 0;
    let entryEvidenceModelsPromise = null;
    let consecutiveDetectionFailures = 0;

    const entryEvidenceUrl = root.dataset.entryEvidenceUrl
        || root.dataset.eventUrl?.replace(/\/events$/, '/entry-evidence');
    const faceModelPath = root.dataset.faceModelPath || '/models/face-api';

    const loadEntryEvidenceModels = () => {
        if (!entryEvidenceModelsPromise) {
            entryEvidenceModelsPromise = Promise.all([
                faceapi.nets.tinyFaceDetector.loadFromUri(faceModelPath),
                faceapi.nets.faceLandmark68TinyNet.loadFromUri(faceModelPath),
                faceapi.nets.faceRecognitionNet.loadFromUri(faceModelPath),
            ]).catch((error) => {
                entryEvidenceModelsPromise = null;
                throw error;
            });
        }
        return entryEvidenceModelsPromise;
    };

    const freezeEntryFrame = (event) => {
        if (event.direction !== 'IN' || !video?.videoWidth || !video?.videoHeight) return null;
        const frame = document.createElement('canvas');
        frame.width = analysisFrame.width;
        frame.height = analysisFrame.height;
        frame.getContext('2d', { willReadFrequently: true }).drawImage(analysisFrame, 0, 0);
        return { frame, personBox: event.personBox };
    };

    const faceBelongsToEntrant = (detection, personBox) => {
        if (!Array.isArray(personBox) || personBox.length !== 4) return true;
        const [x, y, width, height] = personBox;
        const box = detection.detection.box;
        const centerX = box.x + (box.width / 2);
        const centerY = box.y + (box.height / 2);
        return centerX >= x && centerX <= x + width && centerY >= y && centerY <= y + (height * 0.82);
    };

    const cropFaceSnapshot = (frame, detection) => {
        const source = detection.detection.box;
        const padding = Math.max(source.width, source.height) * 0.22;
        const x = Math.max(0, Math.floor(source.x - padding));
        const y = Math.max(0, Math.floor(source.y - padding));
        const width = Math.min(frame.width - x, Math.ceil(source.width + (padding * 2)));
        const height = Math.min(frame.height - y, Math.ceil(source.height + (padding * 2)));
        const scale = Math.min(1, 320 / Math.max(width, height));
        const crop = document.createElement('canvas');
        crop.width = Math.max(1, Math.round(width * scale));
        crop.height = Math.max(1, Math.round(height * scale));
        crop.getContext('2d').drawImage(frame, x, y, width, height, 0, 0, crop.width, crop.height);
        return crop.toDataURL('image/jpeg', 0.82);
    };

    const cropEntrantSnapshot = (frame, personBox) => {
        const validBox = Array.isArray(personBox) && personBox.length === 4 && personBox.every(Number.isFinite);
        const [boxX, boxY, boxWidth, boxHeight] = validBox ? personBox : [0, 0, frame.width, frame.height];
        const paddingX = boxWidth * 0.14;
        const paddingY = boxHeight * 0.1;
        const x = Math.max(0, Math.floor(boxX - paddingX));
        const y = Math.max(0, Math.floor(boxY - paddingY));
        const width = Math.min(frame.width - x, Math.ceil(boxWidth + (paddingX * 2)));
        const height = Math.min(frame.height - y, Math.ceil(boxHeight + (paddingY * 2)));
        const scale = Math.min(1, 480 / Math.max(width, height));
        const crop = document.createElement('canvas');
        crop.width = Math.max(1, Math.round(width * scale));
        crop.height = Math.max(1, Math.round(height * scale));
        crop.getContext('2d').drawImage(frame, x, y, width, height, 0, 0, crop.width, crop.height);
        return crop.toDataURL('image/jpeg', 0.8);
    };

    const buildEntryEvidence = async (frozen) => {
        if (!frozen) return null;
        try {
            await loadEntryEvidenceModels();
            const detections = await faceapi
                .detectAllFaces(frozen.frame, new faceapi.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.58 }))
                .withFaceLandmarks(true)
                .withFaceDescriptors();
            const entrantFaces = detections.filter((detection) => faceBelongsToEntrant(detection, frozen.personBox));
            if (entrantFaces.length === 0) return { capture_status: 'body_only', face_count: 0, snapshot: cropEntrantSnapshot(frozen.frame, frozen.personBox) };
            if (entrantFaces.length > 1) return { capture_status: 'ambiguous', face_count: entrantFaces.length, snapshot: cropEntrantSnapshot(frozen.frame, frozen.personBox) };
            return {
                capture_status: 'captured',
                face_count: 1,
                descriptor: Array.from(entrantFaces[0].descriptor),
                snapshot: cropFaceSnapshot(frozen.frame, entrantFaces[0]),
            };
        } catch (error) {
            console.warn('A face descriptor could not be created; storing visual entry evidence instead.', error);
            return { capture_status: 'body_only', face_count: 0, snapshot: cropEntrantSnapshot(frozen.frame, frozen.personBox) };
        }
    };

    const submitEntryEvidence = async (occupancyLogId, evidencePromise) => {
        if (!entryEvidenceUrl || !occupancyLogId || !evidencePromise) return;
        const evidence = await evidencePromise;
        const response = await fetch(entryEvidenceUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.csrfToken },
            body: JSON.stringify({ occupancy_log_id: occupancyLogId, ...evidence }),
        });
        if (!response.ok) console.warn('Entry evidence was not stored; occupancy remains recorded.', await response.json().catch(() => ({})));
    };

    const verifyOverlayGeometry = () => {
        if (!videoStage || !video || !canvas) return;
        const geometry = overlayGeometry(videoStage, video, canvas);
        if (import.meta.env.DEV) console.debug('Camera B overlay geometry', geometry);
        if (hasOverlayGeometryMismatch(geometry)) console.warn('Camera B overlay geometry mismatch', geometry);
    };

    const synchronizeAndVerifyOverlay = () => {
        if (!renderCameraFrame(video, analysisFrame, viewRotation?.value ?? 0, viewRatio?.value ?? 'original', OCCUPANCY_CONFIG.maximumAnalysisDimension)) return;
        synchronizeOverlaySurface({ videoWidth: analysisFrame.width, videoHeight: analysisFrame.height }, canvas, videoStage);
        if (videoStage && viewRatio && viewRatio.value !== 'original') videoStage.style.aspectRatio = viewRatio.value;
        window.requestAnimationFrame(verifyOverlayGeometry);
    };

    const setStatus = (message, error = false) => {
        status.textContent = message;
        status.className = error ? 'monitor-status error' : 'monitor-status';
        if (cameraState) cameraState.textContent = error ? (message === 'Permission Required' ? 'Permission Required' : 'Unavailable') : (message === 'Monitoring' ? 'Monitoring' : (message === 'Loading Detector' ? 'Loading Detector' : 'Stopped'));
        if (error) announceOccupancy('danger', 'Camera B needs attention', message, 'The last confirmed server count remains unchanged.');
        else if (message === 'Loading Detector') announceOccupancy('neutral', 'Camera B starting', 'Loading the person detector…', 'Occupancy values will appear after confirmed line crossings.');
        else if (message === 'Monitoring') announceOccupancy('success', 'Camera B live', 'Monitoring room crossings', 'Waiting for a confirmed entry or exit.');
    };

    const announceOccupancy = (tone, label, message, detail) => {
        if (!occupancyEventBanner) return;
        occupancyEventBanner.className = `monitor-alert monitor-alert-${tone}`;
        if (occupancyEventLabel) occupancyEventLabel.textContent = label;
        if (occupancyEventMessage) occupancyEventMessage.textContent = message;
        if (occupancyEventDetail) occupancyEventDetail.textContent = detail;
        const icon = occupancyEventBanner.querySelector('.monitor-alert-icon i');
        if (icon) icon.className = ({ success: 'ri-login-box-line', info: 'ri-logout-box-line', danger: 'ri-error-warning-line', warning: 'ri-alert-line' }[tone] || 'ri-walk-line');
    };

    const renderCounters = () => {
        if (currentCount) currentCount.textContent = authoritativeState.hasOccupancyData ? authoritativeState.currentOccupancy : '—';
        if (occupancyDataState) occupancyDataState.hidden = authoritativeState.hasOccupancyData;
        if (entryCount) entryCount.textContent = authoritativeState.totalEntries;
        if (exitCount) exitCount.textContent = authoritativeState.totalExits;
    };

    const renderComparison = (comparison) => {
        if (!comparisonAttendance || !comparisonOccupancy || !comparisonDifference || !comparisonStatus || !comparisonMessage) return;
        const difference = comparison.difference;
        comparisonAttendance.textContent = comparison.attendance_count;
        comparisonOccupancy.textContent = comparison.occupancy_count ?? '—';
        comparisonDifference.textContent = difference === null ? '—' : (difference > 0 ? `+${difference}` : difference);
        comparisonStatus.textContent = comparison.status === 'match' ? 'Match' : (comparison.status === 'mismatch' ? 'Mismatch' : 'No Occupancy Data');
        comparisonStatus.className = `comparison-badge ${comparison.status}`;
        comparisonMessage.textContent = comparison.status === 'no_occupancy_data'
            ? 'No occupancy observations yet.'
            : (comparison.status === 'match'
                ? 'Observed occupancy matches verified attendance.'
                : `Observed occupancy differs from verified attendance by ${Math.abs(difference)}.`);
    };

    const renderEntryIndicator = (indicator) => {
        if (!entryIndicatorStatus || !entryIndicatorMagnitude || !entryIndicatorMessage) return;
        const labels = { clear: 'Clear', pending_correlation: 'Waiting for Attendance Verification', possible_entry_anomaly: 'Possible Entry Anomaly', no_occupancy_data: 'No Occupancy Data' };
        const badgeClasses = { clear: 'match', pending_correlation: 'mismatch', possible_entry_anomaly: 'mismatch', no_occupancy_data: 'no_occupancy_data' };
        entryIndicatorStatus.textContent = labels[indicator.status] ?? 'No Occupancy Data';
        entryIndicatorStatus.className = `entry-indicator-badge comparison-badge ${badgeClasses[indicator.status] ?? 'no_occupancy_data'} ${indicator.status}`;
        entryIndicatorMagnitude.textContent = indicator.magnitude;
        entryIndicatorMessage.textContent = indicator.status === 'pending_correlation'
            ? 'An entry was observed; waiting briefly for attendance verification.'
            : (indicator.status === 'possible_entry_anomaly'
                ? `Observed occupancy exceeds verified attendance by ${indicator.magnitude} after the correlation window. Review the count discrepancy.`
                : (indicator.status === 'clear'
                    ? 'No unresolved positive entry discrepancy is indicated.'
                    : 'No occupancy observations are available for entry review.'));
    };

    const stopCamera = () => {
        window.cancelAnimationFrame(previewRequest);
        previewRequest = null;
        if (zoomInput) zoomInput.disabled = true;
        if (stream) stream.getTracks().forEach((track) => track.stop());
        stream = null;
        if (video) video.srcObject = null;
    };

    const releaseMonitoringResources = () => {
        startupVersion++;
        monitoring = false;
        poller.stop();
        window.clearTimeout(inferenceTimer);
        inferenceTimer = null;
        stopCamera();
        tracker.reset();
        trackColors.clear();
        if (context) context.clearRect(0, 0, canvas.width, canvas.height);
    };

    const stopMonitoring = (message = 'Monitoring stopped. Server occupancy is preserved.') => {
        releaseMonitoringResources();
        if (startButton) {
            startButton.disabled = starting || !monitoringEligible;
            if (restartInHeader) startButton.textContent = 'Start Camera B';
        }
        if (stopButton) stopButton.disabled = true;
        setStatus(message);
    };

    const populateVideoInputs = async () => {
        const assignment = resolveCameraAssignments(
            await enumerateVideoInputsAfterPermission(),
            window.localStorage.getItem(CAMERA_A_KEY),
            videoInput.value || window.localStorage.getItem(CAMERA_B_KEY),
        );
        videoInput.replaceChildren();
        assignment.inputs.forEach((device, index) => videoInput.add(new Option(device.label || `Camera ${index + 1}`, device.deviceId)));
        if (assignment.cameraB) {
            videoInput.value = assignment.cameraB;
            window.localStorage.setItem(CAMERA_B_KEY, assignment.cameraB);
        }
        if (assignment.inputs.length < 2) window.dispatchEvent(new CustomEvent('verifacex:camera-device-warning', { detail: { message: cameraAvailabilityMessage(assignment.inputs.length) } }));
        return assignment;
    };

    const refreshServerState = async () => {
        if (!root.dataset.stateUrl) return null;
        const response = await fetch(root.dataset.stateUrl, { headers: { Accept: 'application/json' } });
        const payload = await readMonitoringResponse(response);
        if (!response.ok) throw new Error(payload.message || 'Could not verify occupancy monitoring state.');
        authoritativeState = initialOccupancyState(payload);
        monitoringEligible = Boolean(payload.monitoring_eligible);
        renderCounters();
        renderComparison(payload.comparison);
        renderEntryIndicator(payload.entry_indicator);
        if (!monitoringEligible) {
            window.dispatchEvent(new CustomEvent('verifacex:session-closed'));
            throw new Error('This attendance session is no longer open for monitoring.');
        }
        return payload;
    };

    const poller = createStatePoller({
        fetchState: refreshServerState,
        onState: () => {},
        onError: (error) => {
            if (error.sessionExpired) { stopMonitoring(error.message); return; }
            if (!monitoringEligible) stopMonitoring('This attendance session is no longer open for monitoring.');
            else setStatus(error.message || 'Could not refresh server state; last confirmed values remain visible.', true);
        },
        intervalMs: Number(root.dataset.pollInterval) || 5000,
    });

    const startCamera = async (assignment = null) => {
        stopCamera();
        const resolved = assignment ?? await populateVideoInputs();
        if (!resolved.distinct) window.dispatchEvent(new CustomEvent('verifacex:camera-stream-requested', { detail: { camera: 'B', deviceId: resolved.cameraB } }));
        videoInput.value = resolved.cameraB;
        window.localStorage.setItem(CAMERA_B_KEY, resolved.cameraB);
        stream = await openCameraStream({ deviceId: resolved.cameraB || null, width: 640, height: 480 });
        video.srcObject = stream;
        await video.play();
        synchronizeAndVerifyOverlay();
        renderPreview();
        const track = stream.getVideoTracks()[0];
        const range = cameraZoomRange(track);
        if (zoomInput && range) {
            const savedZoom = settings.read().zoom;
            if (savedZoom !== undefined && Number(savedZoom) >= range.min && Number(savedZoom) <= range.max) {
                try { await applyCameraZoom(track, savedZoom); } catch { /* Keep the actual camera default if unsupported. */ }
            }
            Object.assign(zoomInput, range, { value: track.getSettings?.().zoom ?? range.min, disabled: false });
            zoomHelp.textContent = 'Move left for the widest view supported by this camera.';
        } else if (zoomHelp) {
            zoomHelp.textContent = 'This camera/browser does not expose zoom. The full captured frame is shown.';
        }
    };

    const prependConfirmedEvent = (payload) => {
        if (!recentEvents) return;
        const empty = recentEvents.querySelector('[data-empty-event]');
        empty?.remove();
        const row = document.createElement('tr');
        const time = new Date(payload.observed_at).toLocaleString();
        for (const value of [time, payload.direction, payload.current_occupancy, cameraContext.selectedOptions[0]?.textContent ?? 'Camera B']) {
            const cell = document.createElement('td');
            cell.textContent = value;
            row.append(cell);
        }
        recentEvents.prepend(row);
    };

    const sendCrossing = (event, sharedEntryFrame = null) => {
        const cameraId = Number(cameraContext.value);
        let evidencePromise = null;
        if (event.direction === 'IN') {
            const frozen = sharedEntryFrame
                ? { frame: sharedEntryFrame.frame, personBox: event.personBox }
                : freezeEntryFrame(event);
            if (frozen && pendingEntryEvidence >= 2) {
                // Keep a body snapshot for overflow instead of accumulating expensive face jobs.
                evidencePromise = Promise.resolve({ capture_status: 'body_only', face_count: 0, snapshot: cropEntrantSnapshot(frozen.frame, frozen.personBox) });
            } else {
                pendingEntryEvidence += 1;
                evidencePromise = entryEvidenceQueue.catch(() => {})
                    .then(() => buildEntryEvidence(frozen))
                    .finally(() => { pendingEntryEvidence -= 1; });
                entryEvidenceQueue = evidencePromise;
            }
        }
        eventQueue = eventQueue.then(async () => {
            const response = await fetch(root.dataset.eventUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.csrfToken },
                body: JSON.stringify({
                    ...(initial.session_id ? { attendance_session_id: initial.session_id } : {}),
                    camera_id: cameraId,
                    direction: event.direction,
                }),
            });
            const payload = await readMonitoringResponse(response);
            if (!response.ok) {
                if (response.status === 422 || response.status === 403) {
                    monitoringEligible = false;
                    const message = payload.errors?.camera_id
                        ? 'No active Camera B is configured for this room. Monitoring stopped.'
                        : 'Attendance session is no longer open. Server occupancy is preserved.';
                    stopMonitoring(message);
                    emitMonitoringAudio('error');
                    return;
                }
                throw new Error(payload.message || 'Occupancy event could not be confirmed.');
            }
            authoritativeState = applyConfirmedEvent(authoritativeState, payload);
            renderCounters();
            if (payload.comparison) renderComparison(payload.comparison);
            if (payload.entry_indicator) renderEntryIndicator(payload.entry_indicator);
            prependConfirmedEvent(payload);
            setStatus(`${payload.direction} crossing confirmed. Server occupancy: ${payload.current_occupancy}.`);
            const entered = payload.direction === 'IN';
            announceOccupancy(
                entered ? 'success' : 'info',
                entered ? 'Entry confirmed' : 'Exit confirmed',
                entered ? 'A person entered the room' : 'A person exited the room',
                `People in room: ${payload.current_occupancy} · Entered: ${authoritativeState.totalEntries} · Exited: ${authoritativeState.totalExits}`,
            );
            emitMonitoringAudio(entered ? 'entry' : 'exit');
            submitEntryEvidence(payload.occupancy_log_id, evidencePromise).catch((error) => {
                console.warn('Entry evidence failed after the occupancy crossing was recorded.', error);
            });
        }).catch((error) => {
            if (error.sessionExpired) stopMonitoring(error.message);
            emitMonitoringAudio('error');
            setStatus(
                error instanceof TypeError
                    ? 'Network connection problem. The event was not retried; last confirmed server state is preserved.'
                    : (error.message || 'Occupancy event could not be confirmed.'),
                true,
            );
        });
    };

    const draw = (tracks) => {
        context.clearRect(0, 0, canvas.width, canvas.height);
        const vertical = lineOrientation?.value === 'vertical';
        const position = (vertical ? canvas.width : canvas.height) * Number(linePosition.value);
        context.strokeStyle = '#facc15';
        context.lineWidth = 3;
        context.beginPath();
        context.moveTo(vertical ? position : 0, vertical ? 0 : position);
        context.lineTo(vertical ? position : canvas.width, vertical ? canvas.height : position);
        context.stroke();
        context.fillStyle = '#facc15';
        const reverse = lineDirection?.value === 'reverse';
        const entryLabel = vertical ? (reverse ? 'Right to Left' : 'Left to Right') : (reverse ? 'Bottom to Top' : 'Top to Bottom');
        context.fillText(`${entryLabel} = IN`, 12, vertical ? 20 : Math.max(18, position - 8));
        drawTrackedPeople(context, tracks, trackColors, personBoxMode?.value);
    };

    const detectLoop = async () => {
        if (!monitoring) return;
        const startedAt = performance.now();
        const detectingStream = stream;
        if (!stream?.active || !video?.videoWidth || video.readyState < 2) {
            setStatus('Waiting for Camera Frames');
            inferenceTimer = window.setTimeout(detectLoop, 750);
            return;
        }
        try {
            tracker.config.linePositionRatio = Number(linePosition.value);
            const revision = calibrationRevision;
            renderCameraFrame(video, analysisFrame, viewRotation?.value ?? 0, viewRatio?.value ?? 'original', OCCUPANCY_CONFIG.maximumAnalysisDimension);
            const detections = await detector.detect(analysisFrame, 40, OCCUPANCY_CONFIG.personConfidenceThreshold);
            if (!monitoring || stream !== detectingStream) return;
            const result = zoomChanging || revision !== calibrationRevision
                ? { tracks: [], events: [] }
                : tracker.update(detections, { width: analysisFrame.width, height: analysisFrame.height });
            draw(result.tracks);
            const firstEntry = result.events.find(event => event.direction === 'IN');
            const sharedEntryFrame = firstEntry ? freezeEntryFrame(firstEntry) : null;
            result.events.forEach(event => sendCrossing(event, sharedEntryFrame));
            if (consecutiveDetectionFailures > 0) setStatus('Monitoring');
            consecutiveDetectionFailures = 0;
        } catch (error) {
            consecutiveDetectionFailures += 1;
            console.warn(`Camera B detection retry ${consecutiveDetectionFailures}`, error);
            setStatus('Recovering Person Detector', true);
            if (consecutiveDetectionFailures % 4 === 0) {
                try {
                    detector?.dispose?.();
                    detector = await boundedStartup(signal => loadPersonDetector(tf, root.dataset.modelUrl, signal));
                } catch (reloadError) {
                    console.warn('Camera B detector reload failed; retrying.', reloadError);
                }
            }
            inferenceTimer = window.setTimeout(detectLoop, Math.min(3000, 500 * consecutiveDetectionFailures));
            return;
        }
        inferenceTimer = window.setTimeout(detectLoop, Math.max(16, OCCUPANCY_CONFIG.inferenceIntervalMs - (performance.now() - startedAt)));
    };

    const startMonitoring = async (allowSharedSwitch = false, restarting = false) => {
        if (monitoring || starting || !monitoringEligible) return;
        starting = true;
        const wasDisabled = videoInput.disabled;
        videoInput.disabled = true;
        const version = ++startupVersion;
        const assertCurrent = () => { if (version !== startupVersion) throw new Error('Camera B startup cancelled.'); };
        if (startButton) {
            startButton.disabled = true;
            if (restartInHeader) startButton.textContent = restarting ? 'Restarting…' : 'Starting…';
        }
        if (stopButton) stopButton.disabled = false;
        setStatus('Loading Detector');
        try {
            if (!navigator.mediaDevices?.getUserMedia) throw new Error('Camera access is not supported by this browser.');
            if (root.dataset.stateUrl) await refreshServerState();
            const assignment = await populateVideoInputs();
            if (!assignment.cameraB) throw new Error('No camera is available for Camera B.');
            if (!assignment.distinct && !allowSharedSwitch) {
                setStatus('Shared camera ready · Use Start Camera B to switch from Camera A');
                return;
            }
            await boundedStartup(() => initializeDetectorBackend(tf));
            assertCurrent();
            if (!detector) {
                try {
                    detector = await boundedStartup(signal => loadPersonDetector(tf, root.dataset.modelUrl, signal));
                    assertCurrent();
                } catch (error) {
                    throw new Error(error.message || 'People-detection model failed to load. Check your connection and press Start Camera B to retry.');
                }
            }
            let activeAssignment = assignment;
            assertCurrent();
            try {
                await startCamera(activeAssignment);
            } catch (cameraError) {
                const cameraADevice = window.localStorage.getItem(CAMERA_A_KEY);
                let lastCameraError = cameraError;
                const alternateCameraBDevices = activeAssignment.inputs.filter((device) => (
                    device.deviceId !== cameraADevice && device.deviceId !== activeAssignment.cameraB
                ));

                for (const device of alternateCameraBDevices) {
                    if (!isRecoverableCameraStartError(lastCameraError)) break;
                    try {
                        activeAssignment = { ...activeAssignment, cameraB: device.deviceId, distinct: true };
                        await startCamera(activeAssignment);
                        announceOccupancy('info', 'Camera B device selected', 'Camera B switched to an available separate camera', device.label || 'Camera B');
                        lastCameraError = null;
                        break;
                    } catch (alternateError) {
                        lastCameraError = alternateError;
                    }
                }

                if (lastCameraError) {
                    throw new Error('Camera B could not open a separate camera. Camera A remains available. Select a working Camera B device and retry.');
                }
            }
            if (!activeAssignment.distinct) rememberActiveCamera('B');
            assertCurrent();
            tracker.reset();
            trackColors.clear();
            consecutiveDetectionFailures = 0;
            monitoring = true;
            if (root.dataset.stateUrl) poller.start();
            if (stopButton) stopButton.disabled = false;
            setStatus('Monitoring');
            detectLoop();
        } catch (error) {
            stopMonitoring();
            const permissionRequired = error?.name === 'NotAllowedError';
            setStatus(permissionRequired ? 'Permission Required' : cameraStartMessage(error, 'Camera B'), true);
            if (permissionRequired) window.dispatchEvent(new CustomEvent('verifacex:camera-permission-required'));
        } finally {
            starting = false;
            videoInput.disabled = wasDisabled;
            if (startButton) {
                startButton.disabled = !monitoringEligible || (monitoring && !restartInHeader);
                if (restartInHeader) startButton.textContent = monitoring ? 'Restart Camera B' : 'Start Camera B';
            }
        }
    };

    startButton?.addEventListener('click', () => {
        if (starting || !monitoringEligible) return;
        const restarting = monitoring && restartInHeader;
        if (restarting) stopMonitoring('Restarting Camera B...');
        rememberActiveCamera('B');
        startMonitoring(true, restarting);
    });

    const resetCrossingCalibration = () => {
        calibrationRevision += 1;
        tracker.config.linePositionRatio = Number(linePosition.value);
        tracker.config.lineOrientation = lineOrientation?.value ?? 'vertical';
        tracker.config.reverseDirection = lineDirection?.value === 'reverse';
        tracker.reset();
        trackColors.clear();
        if (video?.videoWidth) draw([]);
    };
    resetCrossingCalibration();
    [linePosition, lineOrientation, lineDirection].forEach((control) => control?.addEventListener('input', resetCrossingCalibration));
    [viewRatio, viewRotation].forEach((control) => control?.addEventListener('change', () => {
        synchronizeAndVerifyOverlay();
        resetCrossingCalibration();
    }));
    zoomInput?.addEventListener('change', async () => {
        const track = stream?.getVideoTracks()[0];
        if (!track || zoomInput.disabled) return;
        zoomChanging = true;
        zoomInput.disabled = true;
        try {
            const actual = await applyCameraZoom(track, zoomInput.value);
            if (stream?.getVideoTracks()[0] !== track) return;
            zoomInput.value = actual;
            settings.save({ zoom: actual });
            resetCrossingCalibration();
            zoomHelp.textContent = `Camera zoom ${actual}. Move left for a wider view.`;
        } catch {
            zoomInput.value = track.getSettings?.().zoom ?? zoomInput.min;
            zoomHelp.textContent = 'Zoom could not be changed by this camera. Try another setting.';
        } finally {
            zoomChanging = false;
            if (stream?.getVideoTracks()[0] === track) zoomInput.disabled = false;
        }
    });

    let automaticAttempted = false;
    let manuallyStopped = false;
    const autoStartAvailableCamera = async () => {
        if (monitoring || starting || manuallyStopped || automaticAttempted) return;
        const cameraA = document.getElementById('multiFactorAttendanceApp');
        if (cameraA && cameraA.dataset.cameraReady !== 'true') return;
        try {
            const assignment = await populateVideoInputs();
            if (!canAutoStartOccupancy(assignment, {
                eligible: monitoringEligible, cameraAReady: cameraA?.dataset.cameraReady === 'true',
                hasCameraA: Boolean(cameraA), stopped: manuallyStopped, attempted: automaticAttempted,
            })) return;
            automaticAttempted = true;
            await startMonitoring(false);
        } catch (error) {
            setStatus(cameraStartMessage(error, 'Camera B'), true);
        }
    };
    stopButton?.addEventListener('click', () => {
        manuallyStopped = true;
        const shared = stream?.getVideoTracks()[0]?.getSettings?.().deviceId === window.localStorage.getItem(CAMERA_A_KEY);
        rememberActiveCamera('A');
        stopMonitoring();
        if (shared) window.dispatchEvent(new CustomEvent('verifacex:enable-cameras'));
    });
    videoInput?.addEventListener('change', async () => {
        if (await swapOccupiedCamera('B', videoInput.value)) return;
        const cameraA = window.localStorage.getItem(CAMERA_A_KEY);
        if (videoInput.options.length > 1 && videoInput.value === cameraA) {
            const replacement = [...videoInput.options].find((option) => option.value !== cameraA)?.value;
            if (replacement) videoInput.value = replacement;
            setStatus('Camera A and Camera B must use different devices.', true);
            return;
        }
        window.localStorage.setItem(CAMERA_B_KEY, videoInput.value);
        if (!monitoring) return;
        videoInput.disabled = true;
        try {
            monitoring = false;
            window.clearTimeout(inferenceTimer);
            inferenceTimer = null;
            await startCamera();
            tracker.reset();
            trackColors.clear();
            monitoring = true;
            setStatus('Video input changed; anonymous tracker reset. Server occupancy is unchanged.');
            detectLoop();
        } catch (error) {
            stopMonitoring();
            setStatus(cameraStartMessage(error, 'Camera B'), true);
        } finally {
            videoInput.disabled = false;
        }
    });
    window.addEventListener('verifacex:camera-devices-swapped', (event) => {
        const wasMonitoring = monitoring;
        stopMonitoring('Camera devices swapped. Server occupancy is preserved.');
        if (wasMonitoring) event.detail.restart.push(() => startMonitoring(false));
    });
    window.addEventListener('verifacex:camera-a-ready', autoStartAvailableCamera);
    window.addEventListener('verifacex:restart-cameras', () => {
        rememberActiveCamera('A');
        stopMonitoring('Restarting Camera B...');
        automaticAttempted = false;
        manuallyStopped = false;
    });
    window.addEventListener('verifacex:camera-stream-requested', (event) => {
        if (event.detail?.camera !== 'A' || event.detail?.deviceId !== videoInput.value || !stream?.active) return;
        rememberActiveCamera('A');
        stopMonitoring('Paused · Camera A is using the shared camera');
    });
    window.addEventListener('verifacex:attendance-recorded', () => refreshServerState().catch(() => {}));
    window.addEventListener('verifacex:refresh-cameras', () => populateVideoInputs().then(synchronizeAndVerifyOverlay).catch(() => {}));
    window.addEventListener('verifacex:logout', releaseMonitoringResources);
    navigator.mediaDevices?.addEventListener?.('devicechange', autoStartAvailableCamera);
    window.addEventListener('beforeunload', releaseMonitoringResources);
    window.addEventListener('pagehide', releaseMonitoringResources);
    video?.addEventListener('loadedmetadata', synchronizeAndVerifyOverlay);
    video?.addEventListener('resize', synchronizeAndVerifyOverlay);
    window.addEventListener('resize', verifyOverlayGeometry);

    renderCounters();
    renderComparison(initial.comparison);
    renderEntryIndicator(initial.entry_indicator);
    setStatus('Camera B starts automatically when a separate camera is available. Barcode and face verification work independently.');
    announceOccupancy('neutral', 'Camera B optional', 'Occupancy monitoring is off', 'Camera A can verify barcode and face without Camera B.');
    autoStartAvailableCamera();
}
