import * as faceapi from '@vladmandic/face-api';
import { captureQualityCandidatesSequence, qualityMessage, FACE_DESCRIPTOR_DETECTOR, VERIFICATION_FACE_QUALITY_CONFIG } from './biometrics/face-quality';
import { createObstructionDetector, isBlockingObstruction, obstructionMatchesFace, obstructionMessage } from './biometrics/obstruction-detector';
import { createEyewearDetector } from './biometrics/eyewear-detector';
import { CameraAState, canAcceptBarcode } from './attendance/camera-a-state';
import { createCameraABarcodeDecoder } from './attendance/barcode-decoder';
import { duplicateAttendanceNotice } from './attendance/duplicate-notice';
import { createBarcodeWorkerFallback } from './attendance/barcode-worker-client';
import { cameraAvailabilityMessage, CAMERA_A_KEY, CAMERA_B_KEY, enumerateVideoInputsAfterPermission, resolveCameraAssignments, swapOccupiedCamera } from './cameras/camera-device-assignment';
import { cameraStartMessage, openCameraStream } from './cameras/camera-stream';
import { hasOverlayGeometryMismatch, overlayGeometry, synchronizeOverlaySurface } from './occupancy/overlay-surface';
import { barcodeFormatLabel, drawCameraAOverlay, matchNamedFaceLabels, usableBarcodeValues } from './monitoring/detection-overlay';
import { emitMonitoringAudio } from './monitoring/audio-notifications';
import { readMonitoringResponse } from './monitoring/api-response.js';
import { createPassiveLivenessDetector, LIVENESS_MODEL, LIVENESS_MINIMUM } from './biometrics/attendance-liveness.js';

const root = document.getElementById('multiFactorAttendanceApp');

const CAMERA_A_VISUALIZATION_DETECTOR = Object.freeze({ inputSize: 320, scoreThreshold: 0.45 });
const CAMERA_A_IDENTIFICATION_DETECTOR = Object.freeze({ inputSize: 320, scoreThreshold: 0.5 });
const CAMERA_A_VERIFICATION_DETECTOR = FACE_DESCRIPTOR_DETECTOR;

if (root) {
    const ACTIVE_CAMERA_KEY = 'verifacex.monitoring.active-camera';
    const continuous = root.dataset.continuousCamera === 'true';
    const video = document.getElementById('attendanceFaceVideo');
    const videoStage = document.getElementById('attendanceVideoStage');
    const overlay = document.getElementById('attendanceOverlay');
    const overlayContext = overlay?.getContext('2d');
    const cameraSelect = document.getElementById('attendanceCamera');
    const cameraLabel = document.getElementById('attendanceCameraLabel');
    const cameraStatus = document.getElementById('cameraAStatus');
    const cameraAction = document.getElementById('restartCameraA');
    const barcodeResult = document.getElementById('barcodeResult');
    const barcodeScannerStatus = document.getElementById('barcodeScannerStatus');
    const identifiedStudent = document.getElementById('identifiedStudent');
    const faceResult = document.getElementById('faceResult');
    const attendanceResult = document.getElementById('attendanceResult');
    const facePanel = document.getElementById('faceConfirmationPanel');
    const barcodeForm = document.getElementById('barcodeForm');
    const barcodeInput = document.getElementById('barcodeInput');
    const barcodeSubmit = document.getElementById('barcodeSubmit');
    const fallback = document.getElementById('manualBarcodeFallback');
    const cameraAAlert = document.getElementById('cameraAAlert');
    const cameraAAlertLabel = document.getElementById('cameraAAlertLabel');
    const cameraAAlertMessage = document.getElementById('cameraAAlertMessage');
    const cameraAAlertDetail = document.getElementById('cameraAAlertDetail');
    let stream = null;
    let detector = null;
    let detectionTimer = null;
    let faceVisualizationTimer = null;
    let faceVisualizationRunning = false;
    let passiveIdentificationTimer = null;
    let passiveIdentificationRunning = false;
    let passiveFaceInferenceRunning = false;
    let passiveNamedFaces = [];
    let obstructionVisualizationTimer = null;
    let obstructionVisualizationRunning = false;
    let pendingTimer = null;
    let pendingToken = null;
    let pendingLivenessChallenge = null;
    let modelsLoaded = false;
    let state = CameraAState.WAITING;
    let latestFaceDetections = [];
    let latestBarcodeDetections = [];
    let latestObstructionDetections = [];
    let genericObstructionDetections = [];
    let latestObstructionDetectedAt = 0;
    let lastVisibleFaces = [];
    let faceLostAt = 0;
    let pendingStudentFirstName = null;
    let verifiedFaceIndex = null;
    const obstructionDetector = createObstructionDetector(root.dataset.obstructionModelPath);
    const eyewearDetector = createEyewearDetector('/models/obstruction-detection/face-attrib-net.onnx');
    let eyewearReady = false;
    let eyewearVisualizationRunning = false;
    let lastEyewearAt = 0;
    const livenessDetector = createPassiveLivenessDetector('/models/liveness/anti-spoof-mn3.onnx');

    const savedDevice = (key) => { try { return localStorage.getItem(key); } catch { return null; } };
    const saveDevice = (key, value) => { try { localStorage.setItem(key, value); } catch { /* Optional preference. */ } };
    const rememberActiveCamera = (camera) => { try { sessionStorage.setItem(ACTIVE_CAMERA_KEY, camera); } catch { /* Optional refresh recovery. */ } };
    const setText = (element, value) => { if (element) element.textContent = value; };
    const captureFaceSnapshot = (detection, source = video) => {
        const box = detection?.detection?.box;
        const sourceWidthLimit = source.videoWidth || source.width;
        const sourceHeightLimit = source.videoHeight || source.height;
        if (!box || !sourceWidthLimit || !sourceHeightLimit) return null;

        const paddingX = box.width * 0.28;
        const paddingY = box.height * 0.34;
        const sourceX = Math.max(0, box.x - paddingX);
        const sourceY = Math.max(0, box.y - paddingY);
        const sourceWidth = Math.min(sourceWidthLimit - sourceX, box.width + (paddingX * 2));
        const sourceHeight = Math.min(sourceHeightLimit - sourceY, box.height + (paddingY * 2));
        if (sourceWidth < 1 || sourceHeight < 1) return null;

        const scale = Math.min(1, 360 / Math.max(sourceWidth, sourceHeight));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(sourceWidth * scale));
        canvas.height = Math.max(1, Math.round(sourceHeight * scale));
        canvas.getContext('2d')?.drawImage(source, sourceX, sourceY, sourceWidth, sourceHeight, 0, 0, canvas.width, canvas.height);

        return canvas.toDataURL('image/jpeg', 0.82);
    };
    const announceCameraA = (tone, label, message, detail) => {
        if (!cameraAAlert) return;
        cameraAAlert.className = `monitor-alert monitor-alert-${tone}`;
        setText(cameraAAlertLabel, label);
        setText(cameraAAlertMessage, message);
        setText(cameraAAlertDetail, detail);
        const icon = cameraAAlert.querySelector('.monitor-alert-icon i');
        if (icon) icon.className = ({ success: 'ri-checkbox-circle-line', danger: 'ri-error-warning-line', warning: 'ri-alert-line', info: 'ri-focus-3-line' }[tone] || 'ri-scan-2-line');
    };
    const setState = (next, label) => { state = next; setText(cameraStatus, label); };
    const stopDetection = () => { clearTimeout(detectionTimer); detectionTimer = null; };
    const stopFaceVisualization = () => { clearTimeout(faceVisualizationTimer); faceVisualizationTimer = null; };
    const stopPassiveIdentification = () => { clearTimeout(passiveIdentificationTimer); passiveIdentificationTimer = null; };
    const clearOverlay = () => overlayContext?.clearRect(0, 0, overlay.width, overlay.height);
    const renderOverlay = () => {
        synchronizeOverlaySurface(video, overlay, videoStage);
        clearOverlay();
        let labels = latestFaceDetections.map((_, index) => index === verifiedFaceIndex ? pendingStudentFirstName : null);
        if (state === CameraAState.WAITING) {
            const matchedNames = matchNamedFaceLabels(latestFaceDetections, passiveNamedFaces);
            labels = matchedNames.labels;
            passiveNamedFaces = matchedNames.namedFaces;
        }
        if (overlayContext) drawCameraAOverlay(overlayContext, latestFaceDetections, latestBarcodeDetections, labels, [...latestObstructionDetections, ...genericObstructionDetections]);
    };
    const clearOverlayState = () => { latestFaceDetections = []; latestBarcodeDetections = []; latestObstructionDetections = []; genericObstructionDetections = []; latestObstructionDetectedAt = 0; lastEyewearAt = 0; lastVisibleFaces = []; faceLostAt = 0; passiveNamedFaces = []; clearOverlay(); };
    const verifyOverlayGeometry = () => {
        if (hasOverlayGeometryMismatch(overlayGeometry(videoStage, video, overlay))) console.warn('Camera A overlay geometry mismatch');
    };
    const synchronizeOverlay = () => { synchronizeOverlaySurface(video, overlay, videoStage); requestAnimationFrame(verifyOverlayGeometry); };
    const stopObstructionVisualization = () => { clearTimeout(obstructionVisualizationTimer); obstructionVisualizationTimer = null; };
    const stopStream = () => { root.dataset.cameraReady = 'false'; if (cameraAction?.hasAttribute('data-camera-start-restart')) cameraAction.textContent = 'Start Camera A'; stopFaceVisualization(); stopPassiveIdentification(); stopObstructionVisualization(); detector?.dispose?.(); detector = null; stream?.getTracks().forEach((track) => track.stop()); stream = null; video.srcObject = null; clearOverlayState(); };

    const loadModels = async () => {
        if (modelsLoaded) return;
        await Promise.all([
            faceapi.nets.tinyFaceDetector.loadFromUri(root.dataset.modelPath),
            faceapi.nets.faceLandmark68TinyNet.loadFromUri(root.dataset.modelPath),
            faceapi.nets.faceRecognitionNet.loadFromUri(root.dataset.modelPath),
            obstructionDetector.load(),
            livenessDetector.load(),
        ]);
        modelsLoaded = true;
        // Additional guidance must not delay the primary attendance scanner.
        void eyewearDetector.load().then(() => { eyewearReady = true; }).catch(() => { eyewearReady = false; });
    };

    const listCameras = async () => {
        const assignment = resolveCameraAssignments(
            await enumerateVideoInputsAfterPermission(),
            cameraSelect.value || savedDevice(CAMERA_A_KEY),
            savedDevice(CAMERA_B_KEY),
        );
        cameraSelect.replaceChildren(...assignment.inputs.map((device, index) => new Option(device.label || `Camera ${index + 1}`, device.deviceId)));
        cameraLabel.hidden = assignment.inputs.length === 0;
        if (assignment.cameraA) { cameraSelect.value = assignment.cameraA; saveDevice(CAMERA_A_KEY, assignment.cameraA); }
        if (assignment.cameraB) saveDevice(CAMERA_B_KEY, assignment.cameraB);
        if (assignment.inputs.length < 2) dispatchEvent(new CustomEvent('verifacex:camera-device-warning', { detail: { message: cameraAvailabilityMessage(assignment.inputs.length) } }));
        dispatchEvent(new CustomEvent('verifacex:camera-assignments', { detail: assignment }));
        return assignment;
    };

    const startStream = async () => {
        if (stream?.active) return;
        const assignment = await listCameras();
        const selected = assignment.cameraA;
        if (!assignment.distinct) dispatchEvent(new CustomEvent('verifacex:camera-stream-requested', { detail: { camera: 'A', deviceId: selected } }));
        stream = await openCameraStream({ deviceId: selected, width: 1280, height: 720, facingMode: 'environment' });
        const cameraTrack = stream.getVideoTracks()[0];
        try {
            const capabilities = cameraTrack?.getCapabilities?.();
            if (capabilities?.focusMode?.includes('continuous')) await cameraTrack.applyConstraints({ advanced: [{ focusMode: 'continuous' }] });
        } catch { /* Autofocus is optional; preserve the working stream. */ }
        video.srcObject = stream;
        await video.play();
        synchronizeOverlay();
        await listCameras();
        return true;
    };

    const scheduleDetection = (delay = 350) => { stopDetection(); detectionTimer = setTimeout(detectBarcode, delay); };
    const scheduleFaceVisualization = (delay = 120) => {
        stopFaceVisualization();
        if (state === CameraAState.WAITING && stream?.active && modelsLoaded) faceVisualizationTimer = setTimeout(detectFacesForVisualization, delay);
    };
    const schedulePassiveIdentification = (delay = 3500) => {
        stopPassiveIdentification();
        if (state === CameraAState.WAITING && stream?.active && modelsLoaded && root.dataset.identificationUrl) {
            passiveIdentificationTimer = setTimeout(identifyVisibleFaces, delay);
        }
    };
    const scheduleObstructionVisualization = (delay = 700) => {
        stopObstructionVisualization();
        if (state === CameraAState.WAITING && stream?.active && modelsLoaded) obstructionVisualizationTimer = setTimeout(detectObstructionsForVisualization, delay);
    };

    const detectObstructionsForVisualization = async () => {
        if (state !== CameraAState.WAITING || !stream?.active || !modelsLoaded) return;
        if (obstructionVisualizationRunning) { scheduleObstructionVisualization(100); return; }
        obstructionVisualizationRunning = true;
        try {
            const typed = await obstructionDetector.detectStable(video);
            // Mask/headwear can be detected even when face detection is lost.
            // Eyewear needs a face crop and is optional, not a new identity gate.
            const boxes = latestFaceDetections.map(item => item.detection?.box ?? item.box).filter(Boolean)
                .sort((a, b) => b.width * b.height - a.width * a.height);
            if (state !== CameraAState.WAITING) return;
            if (boxes.length && Date.now() - lastEyewearAt < 1800) {
                typed.push(...latestObstructionDetections.filter(item => ['Eyeglasses', 'Sunglasses'].includes(item.label)));
            }
            latestObstructionDetections = typed;
            latestObstructionDetectedAt = Date.now();
            renderOverlay();
            if (eyewearReady && boxes.length && !eyewearVisualizationRunning && Date.now() - lastEyewearAt >= 1800) {
                eyewearVisualizationRunning = true;
                const activeStream = stream;
                void eyewearDetector.classify(video, boxes[0]).then(eyewear => {
                    if (state !== CameraAState.WAITING || stream !== activeStream) return;
                    latestObstructionDetections = latestObstructionDetections.filter(item => !['Eyeglasses', 'Sunglasses'].includes(item.label));
                    if (eyewear) latestObstructionDetections.push(eyewear);
                    lastEyewearAt = Date.now();
                    renderOverlay();
                }).catch(() => {}).finally(() => { eyewearVisualizationRunning = false; });
            }
        } catch {
            latestObstructionDetections = [];
            renderOverlay();
        } finally {
            obstructionVisualizationRunning = false;
            scheduleObstructionVisualization();
        }
    };

    const detectFacesForVisualization = async () => {
        if (state !== CameraAState.WAITING || !stream?.active || !modelsLoaded) return;
        if (faceVisualizationRunning || passiveFaceInferenceRunning) { scheduleFaceVisualization(100); return; }
        faceVisualizationRunning = true;
        try {
            const detections = await faceapi.detectAllFaces(video, new faceapi.TinyFaceDetectorOptions(CAMERA_A_VISUALIZATION_DETECTOR));
            if (state === CameraAState.WAITING) {
                latestFaceDetections = detections;
                if (detections.length > 0) {
                    lastVisibleFaces = detections;
                    faceLostAt = 0;
                    genericObstructionDetections = [];
                } else if (lastVisibleFaces.length > 0) {
                    if (!faceLostAt) faceLostAt = Date.now();
                    const missingFor = Date.now() - faceLostAt;
                    genericObstructionDetections = missingFor >= 450 && missingFor <= 2500
                        ? lastVisibleFaces.map(({ box, detection }) => {
                            const face = detection?.box ?? box;
                            return {
                                classId: -1,
                                label: 'Possible obstruction',
                                confidence: null,
                                x: face.x + face.width * 0.08,
                                y: face.y + face.height * 0.42,
                                width: face.width * 0.84,
                                height: face.height * 0.58,
                            };
                        })
                        : [];
                    if (missingFor > 2500) lastVisibleFaces = [];
                }
                setText(faceResult, detections.length === 0
                    ? (obstructionMessage(latestObstructionDetections.filter(isBlockingObstruction)) || 'Waiting for faces')
                    : `${detections.length} face${detections.length === 1 ? '' : 's'} detected`);
                renderOverlay();
            }
        } catch {
            if (state === CameraAState.WAITING && latestFaceDetections.length === 0) renderOverlay();
        } finally {
            faceVisualizationRunning = false;
            scheduleFaceVisualization();
        }
    };

    const identifyVisibleFaces = async () => {
        if (state !== CameraAState.WAITING || !stream?.active || !modelsLoaded || !root.dataset.identificationUrl) return;
        if (passiveIdentificationRunning || faceVisualizationRunning) { schedulePassiveIdentification(250); return; }
        passiveIdentificationRunning = true;
        passiveFaceInferenceRunning = true;
        try {
            const detections = await faceapi
                .detectAllFaces(video, new faceapi.TinyFaceDetectorOptions(CAMERA_A_IDENTIFICATION_DETECTOR))
                .withFaceLandmarks(true)
                .withFaceDescriptors();
            passiveFaceInferenceRunning = false;
            const faces = detections.slice(0, 5)
                .map((detection, faceIndex) => ({ detection, faceIndex }))
                .filter(({ detection }) => !latestObstructionDetections.some((item) => isBlockingObstruction(item) && obstructionMatchesFace(item, detection.detection.box)))
                .map(({ detection, faceIndex }) => ({ face_index: faceIndex, descriptor: Array.from(detection.descriptor) }));
            const identificationDetections = detections.slice(0, 5);
            latestFaceDetections = identificationDetections;
            passiveNamedFaces = [];
            if (faces.length > 0) {
                const response = await fetch(root.dataset.identificationUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.csrfToken },
                    body: JSON.stringify({ faces }),
                });
                const payload = await readMonitoringResponse(response);
                if (response.ok && state === CameraAState.WAITING) {
                    for (const match of payload.matches ?? []) {
                        const box = identificationDetections[match.face_index]?.detection?.box;
                        if (match.matched && match.first_name && box) passiveNamedFaces.push({ label: match.first_name, box: { ...box } });
                    }
                }
            }
            renderOverlay();
        } catch {
            if (state === CameraAState.WAITING) { passiveNamedFaces = []; renderOverlay(); }
        } finally {
            passiveIdentificationRunning = false;
            passiveFaceInferenceRunning = false;
            schedulePassiveIdentification();
        }
    };

    const resetTransaction = (message = 'Waiting for ID', rescanReason = null) => {
        clearTimeout(pendingTimer);
        pendingTimer = null;
        pendingToken = null;
        pendingStudentFirstName = null;
        verifiedFaceIndex = null;
        clearOverlayState();
        facePanel.hidden = true;
        barcodeInput.disabled = false;
        barcodeSubmit.disabled = false;
        barcodeInput.value = '';
        setText(barcodeResult, 'Waiting'); setText(identifiedStudent, '-'); setText(faceResult, 'Waiting for faces'); setText(attendanceResult, '-');
        announceCameraA('neutral', 'Camera A ready', 'Present one student barcode', 'Detected faces remain visible while the station waits for an ID.');
        if (rescanReason) {
            setText(faceResult, 'Rescan barcode');
            announceCameraA('warning', 'Verification incomplete', 'Rescan the student barcode', rescanReason);
        }
        setState(CameraAState.WAITING, message);
        if (continuous && stream?.active && detector) scheduleDetection();
        scheduleFaceVisualization(0);
        schedulePassiveIdentification(0);
        scheduleObstructionVisualization(0);
    };

    const finishTransaction = (message, delay = 1800, rescanReason = null) => {
        setState(CameraAState.RESULT, message);
        clearTimeout(pendingTimer);
        pendingTimer = null;
        pendingToken = null;
        setTimeout(() => resetTransaction(undefined, rescanReason), delay);
    };

    const showDuplicateAttendance = (payload) => {
        const notice = duplicateAttendanceNotice(payload);
        if (!notice) return false;
        setText(barcodeResult, notice.label);
        setText(attendanceResult, notice.title);
        setText(faceResult, 'No additional verification required');
        announceCameraA('info', notice.label, notice.title, notice.message);
        finishTransaction(notice.title, 3500);
        return true;
    };

    const submitBarcode = async (barcode) => {
        if (!barcode || !canAcceptBarcode(state, pendingToken)) return;
        stopDetection();
        stopFaceVisualization();
        stopPassiveIdentification();
        stopObstructionVisualization();
        passiveNamedFaces = [];
        verifiedFaceIndex = null;
        renderOverlay();
        setState(CameraAState.VALIDATING_ID, 'ID Detected');
        setText(barcodeResult, 'Validating');
        announceCameraA('info', 'Barcode detected', 'Validating student ID…', 'Keep the barcode steady while the system checks the account.');
        emitMonitoringAudio('scan');
        barcodeInput.disabled = true; barcodeSubmit.disabled = true;
        try {
            const response = await fetch(root.dataset.barcodeUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.csrfToken }, body: JSON.stringify({ ...(root.dataset.sessionId ? { session_id: Number(root.dataset.sessionId) } : {}), ...(root.dataset.deviceId ? { device_id: Number(root.dataset.deviceId) } : (!root.dataset.sessionId && root.dataset.roomId ? { room_id: Number(root.dataset.roomId) } : {})), barcode }) });
            const payload = await readMonitoringResponse(response);
            if (showDuplicateAttendance(payload)) return;
            if (!response.ok || payload.result !== 'face_required') {
                const rejection = new Error(payload.message || 'ID was not accepted.');
                rejection.reason = payload.reason;
                throw rejection;
            }
            pendingToken = payload.pending_token;
            pendingLivenessChallenge = payload.liveness_challenge;
            pendingStudentFirstName = payload.student.first_name || payload.student.name?.trim().split(/\s+/)[0] || null;
            setText(barcodeResult, 'ID Detected');
            setText(identifiedStudent, `${payload.student.university_id} - ${payload.student.name}`);
            announceCameraA('info', 'ID accepted', payload.student.name, 'Looking for this student among the visible faces.');
            emitMonitoringAudio('id_accepted');
            facePanel.hidden = false;
            setState(CameraAState.VERIFYING_FACE, 'Verifying Face');
            pendingTimer = setTimeout(() => {
                emitMonitoringAudio('error');
                resetTransaction('Rescan barcode', 'Face verification timed out. Face Camera A directly and scan the barcode again.');
            }, Math.min(payload.expires_in * 1000, 8000));
            verifyFace();
        } catch (error) {
            const faceEnrollmentMissing = error.reason === 'face_not_enrolled';
            const classEnrollmentMissing = error.reason === 'not_enrolled';
            setText(barcodeResult, faceEnrollmentMissing ? 'Face enrollment required' : (classEnrollmentMissing ? 'Not enrolled in current class' : (error.message || 'Invalid barcode')));
            announceCameraA(
                'danger',
                faceEnrollmentMissing ? 'Face enrollment required' : (classEnrollmentMissing ? 'Class enrollment required' : 'Barcode rejected'),
                faceEnrollmentMissing ? 'No enrolled face was found for this student ID' : (classEnrollmentMissing ? 'Student is not enrolled in the current scheduled class' : 'Student ID was not accepted'),
                faceEnrollmentMissing ? 'Complete the student’s facial enrollment before using Camera A attendance.' : (error.message || 'Check the barcode and try again.'),
            );
            emitMonitoringAudio('error');
            finishTransaction('Attendance Rejected', 3000);
        }
    };

    const detectBarcode = async () => {
        if (!canAcceptBarcode(state, pendingToken) || !stream?.active || !detector) return;
        try {
            setText(barcodeScannerStatus, 'Scanning');
            const codes = await detector.decode(video);
            if (import.meta.env.DEV) console.debug('Camera A Barcode Decoder', detector.diagnostics(video, stream?.getVideoTracks?.()[0]?.getSettings?.() ?? {}));
            latestBarcodeDetections = codes;
            renderOverlay();
            const usableValues = usableBarcodeValues(codes);
            if (usableValues.length > 1) {
                setText(barcodeScannerStatus, 'Multiple codes detected');
                setText(barcodeResult, 'Multiple codes detected. Present one ID at a time.');
                announceCameraA('warning', 'Multiple barcodes', 'Present one ID at a time', 'Move extra barcodes out of the Camera A frame.');
                scheduleDetection();
                return;
            }
            if (usableValues.length === 1) { setText(barcodeScannerStatus, `${barcodeFormatLabel(codes[0]?.format)} detected`); await submitBarcode(usableValues[0]); return; }
            setText(barcodeScannerStatus, 'Ready');
            setText(barcodeResult, codes.length > 0 ? 'Code detected' : 'Waiting');
        } catch {
            setText(barcodeScannerStatus, 'Decoder error');
        }
        scheduleDetection();
    };

    const verifyFace = async () => {
        if (!pendingToken || state !== CameraAState.VERIFYING_FACE) return;
        if (faceVisualizationRunning || passiveFaceInferenceRunning || obstructionVisualizationRunning) { setTimeout(verifyFace, 100); return; }
        const verifyingToken = pendingToken;
        try {
            setText(faceResult, 'Detecting and comparing face…');
            announceCameraA('info', 'Face verification', `Matching ${pendingStudentFirstName || 'the identified student'}…`, 'Keep the matching face clear and visible to Camera A.');
            const frame = document.createElement('canvas');
            frame.width = video.videoWidth;
            frame.height = video.videoHeight;
            let rawFaceDetections = [];
            const quality = await captureQualityCandidatesSequence(
                async () => {
                    frame.getContext('2d').drawImage(video, 0, 0, frame.width, frame.height);
                    const detect = (options) => faceapi.detectAllFaces(frame, new faceapi.TinyFaceDetectorOptions(options))
                        .withFaceLandmarks(true).withFaceDescriptors();
                    rawFaceDetections = await detect(CAMERA_A_VERIFICATION_DETECTOR);
                    if (rawFaceDetections.length || pendingToken !== verifyingToken) return rawFaceDetections;
                    rawFaceDetections = await detect({ ...CAMERA_A_VERIFICATION_DETECTOR, inputSize: 608 });
                    return rawFaceDetections;
                },
                { width: video.videoWidth, height: video.videoHeight },
                VERIFICATION_FACE_QUALITY_CONFIG,
                (detections) => { if (pendingToken === verifyingToken) { latestFaceDetections = detections; renderOverlay(); } },
            );
            if (pendingToken !== verifyingToken || state !== CameraAState.VERIFYING_FACE) return;
            if (!quality.acceptable) {
                const typed = await obstructionDetector.detectStable(frame).catch(() => []);
                if (pendingToken !== verifyingToken || state !== CameraAState.VERIFYING_FACE) return;
                if (eyewearReady && !eyewearVisualizationRunning && rawFaceDetections.length === 1) {
                    const eyewear = await eyewearDetector.classify(frame, rawFaceDetections[0].detection.box).catch(() => null);
                    if (eyewear) typed.push(eyewear);
                } else if (Date.now() - latestObstructionDetectedAt < 1200) {
                    typed.push(...latestObstructionDetections.filter(item => ['Eyeglasses', 'Sunglasses'].includes(item.label)));
                }
                if (pendingToken !== verifyingToken || state !== CameraAState.VERIFYING_FACE) return;
                latestObstructionDetections = typed;
                renderOverlay();
                const warning = obstructionMessage(typed) || qualityMessage(quality.reason);
                setText(faceResult, warning);
                announceCameraA('warning', 'Face needs adjustment', warning, 'Hold still while Camera A retries. If verification times out, rescan the barcode.');
                if (pendingToken) setTimeout(verifyFace, 450);
                return;
            }
            const obstructions = Date.now() - latestObstructionDetectedAt < 1200
                ? latestObstructionDetections
                : await obstructionDetector.detectStable(frame);
            const blockingObstructions = obstructions.filter(item => isBlockingObstruction(item)
                && quality.detections.some(detection => obstructionMatchesFace(item, detection.detection.box)));
            let unobstructedCandidates = quality.detections
                .map((detection, faceIndex) => ({ detection, faceIndex }))
                .filter(({ detection }) => !blockingObstructions.some((item) => obstructionMatchesFace(item, detection.detection.box)));
            if (unobstructedCandidates.length === 0) {
                const warning = obstructionMessage(blockingObstructions) || 'Remove any obstruction and try again.';
                setText(faceResult, warning);
                announceCameraA('warning', 'Face obstructed', warning, 'Hold still while Camera A retries. If verification times out, rescan the barcode.');
                if (pendingToken) setTimeout(verifyFace, 450);
                return;
            }
            const token = pendingToken;
            if (token !== verifyingToken) return;
            let liveness = null;
            if (pendingLivenessChallenge) {
                const live = [];
                if (pendingLivenessChallenge.length !== 1 || pendingLivenessChallenge[0] !== LIVENESS_MODEL) throw new Error('Live face model version mismatch. Refresh the page.');
                for (const candidate of unobstructedCandidates) {
                    const score = await livenessDetector.classify(frame, candidate.detection.detection.box);
                    if (pendingToken !== verifyingToken || state !== CameraAState.VERIFYING_FACE) return;
                    if (score >= LIVENESS_MINIMUM) live.push({ ...candidate, score });
                }
                if (!live.length) {
                    announceCameraA('danger', 'Live face not confirmed', 'Attendance was not recorded.', 'Present your face directly to Camera A and rescan.');
                    emitMonitoringAudio('error');
                    finishTransaction('Attendance Rejected', 3500);
                    return;
                }
                unobstructedCandidates = live;
                liveness = { model: LIVENESS_MODEL, scores: live.map(candidate => candidate.score) };
            }
            clearTimeout(pendingTimer);
            pendingTimer = null;
            const response = await fetch(root.dataset.faceUrl, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.csrfToken }, body: JSON.stringify({
                pending_token: token,
                descriptors: unobstructedCandidates.map(({ faceIndex }) => Array.from(quality.descriptors[faceIndex])),
                face_snapshots: unobstructedCandidates.map(({ detection }) => captureFaceSnapshot(detection, frame)),
                ...(liveness ? { liveness } : {}),
            }) });
            const payload = await readMonitoringResponse(response);
            if (pendingToken !== verifyingToken || state !== CameraAState.VERIFYING_FACE) return;
            if (showDuplicateAttendance(payload)) return;
            if (!response.ok || (!payload.attendance && payload.result !== 'access_verified')) {
                setText(faceResult, payload.message || 'Face verification rejected');
                if (payload.reason === 'face_mismatch') {
                    announceCameraA('danger', 'Face mismatch', 'Attendance was not recorded', payload.message || 'The visible faces did not match the scanned student.');
                    emitMonitoringAudio('face_mismatched');
                } else {
                    announceCameraA('warning', 'Verification could not complete', 'Attendance was not recorded', payload.message || 'Restart the scan and try again.');
                }
                finishTransaction('Attendance Rejected', 3500, 'Have the student who scanned the barcode face Camera A directly.');
                return;
            }
            setText(faceResult, 'Face Matched');
            verifiedFaceIndex = Number.isInteger(payload.matched_face_index)
                ? (unobstructedCandidates[payload.matched_face_index]?.faceIndex ?? null)
                : null;
            renderOverlay();
            if (payload.result === 'access_verified') {
                setText(attendanceResult, 'Verified scan recorded');
                announceCameraA('success', 'Identity verified', pendingStudentFirstName || 'Registered student', payload.message);
                emitMonitoringAudio('success');
                finishTransaction('Identity Verified', 3500);
            } else {
                setText(attendanceResult, payload.attendance.status);
                announceCameraA('success', 'Attendance recorded', pendingStudentFirstName || 'Registered student', `Status: ${payload.attendance.status}. The student may enter.`);
                emitMonitoringAudio('face_matched');
                dispatchEvent(new CustomEvent('verifacex:attendance-recorded'));
                finishTransaction('Attendance Recorded', 3500);
            }
        } catch (error) {
            if (pendingToken !== verifyingToken) return;
            if (error.sessionExpired) { stopStream(); finishTransaction('Sign-in required'); setText(faceResult, error.message); return; }
            if (!pendingTimer) {
                resetTransaction('Rescan barcode', error.message || 'Face verification could not complete.');
                return;
            }
            setText(faceResult, error.message || 'Face capture unavailable');
            announceCameraA('warning', 'Face verification retrying', error.message || 'Face capture is temporarily unavailable.', 'Keep the matching face visible.');
            if (pendingToken) setTimeout(verifyFace, 450);
        }
    };

    let initializing = false;
    const initialize = async (restarting = false) => {
        if (initializing) return;
        initializing = true;
        if (cameraAction) {
            cameraAction.disabled = true;
            if (cameraAction.hasAttribute('data-camera-start-restart')) cameraAction.textContent = restarting ? 'Restarting…' : 'Starting…';
        }
        const wasDisabled = cameraSelect.disabled;
        cameraSelect.disabled = true;
        try {
            if (!navigator.mediaDevices?.getUserMedia) throw new Error('Camera access is unavailable.');
            const results = await Promise.allSettled([loadModels(), startStream()]);
            const failure = results.find(result => result.status === 'rejected');
            if (failure) throw failure.reason;
            const streamStarted = results[1].value;
            if (streamStarted === false) return;
            if (continuous) {
                const barcodeDecoder = await createCameraABarcodeDecoder({ BarcodeDetectorClass: window.BarcodeDetector, workerFallback: createBarcodeWorkerFallback() });
                detector = barcodeDecoder.decoder;
                setText(barcodeScannerStatus, 'Ready');
                if (import.meta.env.DEV) console.info('Camera A barcode decoder ready', { ...barcodeDecoder.diagnostics, resolution: `${video.videoWidth}x${video.videoHeight}` });
                if (fallback) fallback.hidden = true;
            } else {
                if (fallback) fallback.hidden = false;
            }
            resetTransaction();
            root.dataset.cameraReady = 'true';
            dispatchEvent(new CustomEvent('verifacex:camera-a-ready'));
        } catch (error) {
            stopStream();
            setText(barcodeScannerStatus, 'Decoder unavailable');
            setState(CameraAState.RESULT, error?.name === 'NotAllowedError' ? 'Permission Required' : 'Camera Unavailable');
            announceCameraA('danger', error?.name === 'NotAllowedError' ? 'Camera permission required' : 'Camera unavailable', 'Camera A could not start', cameraStartMessage(error, 'Camera A'));
            if (error?.name === 'NotAllowedError') dispatchEvent(new CustomEvent('verifacex:camera-permission-required'));
        } finally {
            cameraSelect.disabled = wasDisabled;
            initializing = false;
            if (cameraAction) {
                cameraAction.disabled = false;
                if (cameraAction.hasAttribute('data-camera-start-restart')) {
                    cameraAction.textContent = root.dataset.cameraReady === 'true' ? 'Restart Camera A' : 'Start Camera A';
                }
            }
        }
    };

    barcodeForm.addEventListener('submit', (event) => { event.preventDefault(); submitBarcode(barcodeInput.value.trim()); });
    cameraAction?.addEventListener('click', () => {
        if (initializing) return;
        const restarting = root.dataset.cameraReady === 'true';
        rememberActiveCamera('A');
        stopStream();
        resetTransaction(restarting ? 'Restarting Camera A' : 'Starting Camera A');
        initialize(restarting);
    });
    cameraSelect.addEventListener('change', async () => {
        if (await swapOccupiedCamera('A', cameraSelect.value)) return;
        const cameraB = savedDevice(CAMERA_B_KEY);
        if (cameraSelect.options.length > 1 && cameraSelect.value === cameraB) {
            const replacement = [...cameraSelect.options].find((option) => option.value !== cameraB)?.value;
            if (replacement) cameraSelect.value = replacement;
            dispatchEvent(new CustomEvent('verifacex:camera-device-warning', { detail: { message: 'Camera A and Camera B must use different devices.' } }));
        }
        rememberActiveCamera('A'); saveDevice(CAMERA_A_KEY, cameraSelect.value); stopStream(); resetTransaction('Changing Camera A'); initialize();
    });
    addEventListener('verifacex:camera-devices-swapped', (event) => {
        stopStream();
        resetTransaction('Switching camera devices');
        event.detail.restart.push(initialize);
    });
    addEventListener('verifacex:enable-cameras', () => { rememberActiveCamera('A'); initialize(); });
    addEventListener('verifacex:restart-cameras', () => { rememberActiveCamera('A'); stopStream(); resetTransaction('Restarting Camera A'); initialize(); });
    addEventListener('verifacex:refresh-cameras', () => listCameras().catch(() => {}));
    addEventListener('verifacex:camera-stream-requested', (event) => {
        if (event.detail?.camera !== 'B' || event.detail?.deviceId !== cameraSelect.value || !stream?.active) return;
        rememberActiveCamera('B');
        stopStream();
        resetTransaction('Paused · Camera B is using the shared camera');
    });
    navigator.mediaDevices?.addEventListener?.('devicechange', () => listCameras().catch(() => {}));
    video?.addEventListener('loadedmetadata', synchronizeOverlay);
    video?.addEventListener('resize', synchronizeOverlay);
    addEventListener('resize', synchronizeOverlay);
    addEventListener('verifacex:logout', stopStream);
    addEventListener('beforeunload', stopStream); addEventListener('pagehide', stopStream);
    initialize();
}
