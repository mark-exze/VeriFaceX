import { guardedFetch } from './destructive-actions';
import '../css/face-enrollment-scanner.css';
let faceapi;
import { captureQualitySequence, qualityMessage, FACE_DESCRIPTOR_DETECTOR, ENROLLMENT_FACE_QUALITY_CONFIG } from './biometrics/face-quality';
import { createObstructionDetector, obstructionMatchesFace, obstructionMessage } from './biometrics/obstruction-detector';
import { readJsonResponse } from './http/json-response';
import { createModelPreparation } from './biometrics/model-preparation.js';
import { drawLandmarkOverlay } from './biometrics/landmark-overlay.js';

const TEMPLATE_COUNT = 1;

const root = document.getElementById('facialEnrollmentApp');

if (root) {
    const modal = document.getElementById('enrollModal');
    const video = document.getElementById('enrollmentVideo');
    const overlay = document.getElementById('enrollmentOverlay');
    const overlayContext = overlay.getContext('2d');
    const cameraSelect = document.getElementById('cameraSelect');
    const captureButton = document.getElementById('captureSample');
    const completeButton = document.getElementById('completeEnrollment');
    const closeButton = document.getElementById('closeEnrollment');
    const cancelButton = document.getElementById('cancelEnrollment');
    const progress = document.getElementById('captureProgress');
    const poseInstruction = document.getElementById('poseInstruction');
    const message = document.getElementById('enrollmentMessage');
    const studentName = document.getElementById('enrollStudentName');
    const modelPath = root.dataset.modelPath;
    const modelVersion = root.dataset.modelVersion;
    const csrfToken = root.dataset.csrfToken;
    let stream = null;
    let samples = [];
    let referenceImage = null;
    let enrollmentUrl = null;
    let modelsLoaded = false;
    let captureInProgress = false;
    let captureLoopToken = 0;
    let enrollmentAttempt = 0;
    let previousPageOverflow = null;
    let scanStage = 0;
    const obstructionDetector = createObstructionDetector(root.dataset.obstructionModelPath);

    const setMessage = (text, isError = false) => {
        message.textContent = text;
        message.className = isError ? 'enrollment-message error' : 'enrollment-message';
        modal.dataset.scanError = String(isError);
        if (isError) poseInstruction.textContent = 'Please try again';
    };
    let faceApiPromise;
    const loadFaceApi = () => faceApiPromise ??= import('@vladmandic/face-api').then(api => {
        faceapi = api;
        return api;
    }).catch(error => { faceApiPromise = null; throw error; });
    const preparation = createModelPreparation({
        face: async () => (await loadFaceApi()).nets.tinyFaceDetector.loadFromUri(modelPath),
        landmarks: async () => (await loadFaceApi()).nets.faceLandmark68TinyNet.loadFromUri(modelPath),
        recognition: async () => (await loadFaceApi()).nets.faceRecognitionNet.loadFromUri(modelPath),
        obstruction: () => obstructionDetector.load(),
    }, (completed, total) => {
        if (modal.open && !modelsLoaded) setMessage(`Preparing scanner: ${completed} of ${total} model checks ready. Keep this page open.`);
    });

    const updateProgress = () => {
        progress.textContent = samples.length ? 'Front template ready' : 'Front-facing enrollment';
        if (samples.length) poseInstruction.textContent = 'Scan complete';
        else if (scanStage === 0 && modal.dataset.scanError !== 'true') poseInstruction.textContent = 'Face the camera';
        document.querySelectorAll('[data-pose-step]').forEach((step, index) => {
            step.classList.toggle('is-complete', index < scanStage);
            step.classList.toggle('is-current', index === scanStage);
            if (index === scanStage) step.setAttribute('aria-current', 'step');
            else step.removeAttribute('aria-current');
        });
        completeButton.disabled = samples.length !== TEMPLATE_COUNT;
        captureButton.disabled = samples.length === TEMPLATE_COUNT || !stream;
    };

    const clearFaceBox = () => overlayContext.clearRect(0, 0, overlay.width, overlay.height);

    const drawFaceBox = (detections) => {
        overlay.width = video.videoWidth || 640;
        overlay.height = video.videoHeight || 480;
        clearFaceBox();
        const points = detections.length === 1 ? detections[0]?.landmarks?.positions : null;
        if (!points) return 0;
        return drawLandmarkOverlay(overlayContext, points, overlay.width, overlay.height);
    };

    const stopCamera = () => {
        captureLoopToken += 1;
        captureInProgress = false;
        scanStage = 0;
        if (stream) stream.getTracks().forEach((track) => track.stop());
        stream = null;
        video.srcObject = null;
        clearFaceBox();
        captureButton.disabled = true;
    };

    const scheduleAutomaticCapture = (delay = 500) => {
        const token = captureLoopToken;
        window.setTimeout(() => {
            if (token === captureLoopToken && stream && samples.length < TEMPLATE_COUNT) return captureSample();
        }, delay);
    };

    const closeModal = () => {
        enrollmentAttempt += 1;
        stopCamera();
        samples = [];
        referenceImage = null;
        enrollmentUrl = null;
        modal.style.display = 'none';
        if (modal.open) modal.close();
        if (previousPageOverflow !== null) {
            document.body.style.overflow = previousPageOverflow;
            previousPageOverflow = null;
        }
        updateProgress();
    };

    const loadModels = async () => {
        if (modelsLoaded) return;
        await preparation.load();
        modelsLoaded = true;
    };
    const prepareAhead = () => {
        if (document.hidden || navigator.connection?.saveData) return;
        loadModels().catch(() => { /* Opening the scanner retries only failed models. */ });
    };
    if (window.requestIdleCallback) window.requestIdleCallback(prepareAhead, { timeout: 1200 });
    else window.setTimeout(prepareAhead, 500);

    const listCameras = async () => {
        const devices = (await navigator.mediaDevices.enumerateDevices()).filter((device) => device.kind === 'videoinput');
        cameraSelect.replaceChildren();
        devices.forEach((device, index) => {
            const option = document.createElement('option');
            option.value = device.deviceId;
            option.textContent = device.label || `Camera ${index + 1}`;
            cameraSelect.appendChild(option);
        });
        cameraSelect.hidden = devices.length < 2;
    };

    const startCamera = async (deviceId = null) => {
        const attempt = enrollmentAttempt;
        stopCamera();
        const portraitCamera = window.matchMedia?.('(max-width: 600px) and (orientation: portrait)')?.matches === true;
        const videoConstraints = {
            width: { ideal: portraitCamera ? 720 : 960 },
            height: { ideal: portraitCamera ? 960 : 720 },
            aspectRatio: { ideal: portraitCamera ? 3 / 4 : 4 / 3 },
            ...(deviceId ? { deviceId: { exact: deviceId } } : { facingMode: 'user' }),
        };
        const openedStream = await navigator.mediaDevices.getUserMedia({ video: videoConstraints, audio: false });
        if (attempt !== enrollmentAttempt) {
            openedStream.getTracks().forEach(track => track.stop());
            return;
        }
        stream = openedStream;
        const track = stream.getVideoTracks()[0];
        try {
            const capabilities = track?.getCapabilities?.() || {};
            const advanced = {};
            if (capabilities.focusMode?.includes('continuous')) advanced.focusMode = 'continuous';
            if (capabilities.exposureMode?.includes('continuous')) advanced.exposureMode = 'continuous';
            if (Object.keys(advanced).length) await track.applyConstraints({ advanced: [advanced] });
        } catch { /* Optional camera controls must not block enrollment. */ }
        if (attempt !== enrollmentAttempt) { openedStream.getTracks().forEach(track => track.stop()); return; }
        video.srcObject = stream;
        await video.play();
        if (video.videoWidth && video.videoHeight) {
            const stage = video.closest('.enrollment-camera-stage');
            stage.style.setProperty('--enrollment-ratio', `${video.videoWidth} / ${video.videoHeight}`);
            stage.style.setProperty('--enrollment-aspect', video.videoWidth / video.videoHeight);
            stage.style.setProperty('--enrollment-guide-width', video.videoWidth < video.videoHeight ? '65%' : '43%');
        }
        await listCameras();
        if (deviceId) cameraSelect.value = deviceId;
        captureButton.disabled = false;
    };

    const openEnrollment = async (button) => {
        const selfConsent = document.getElementById('selfEnrollmentConsent');
        if (selfConsent && !selfConsent.checked) {
            selfConsent.focus();
            return;
        }
        const attempt = ++enrollmentAttempt;
        modal.dataset.scanError = 'false';
        samples = [];
        referenceImage = null;
        enrollmentUrl = button.dataset.enrollmentUrl;
        studentName.textContent = button.dataset.studentName;
        if (previousPageOverflow === null) previousPageOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        modal.style.display = 'flex';
        if (!modal.open) modal.showModal();
        updateProgress();
        if (!navigator.mediaDevices?.getUserMedia) {
            setMessage('Camera access is unavailable. Open VeriFaceX using HTTPS in your phone browser, or localhost on the laboratory computer.', true);
            return;
        }
        let startupStage = 'camera';
        try {
            setMessage('Initializing camera… Allow camera access when your browser asks.');
            const modelLoading = loadModels().then(() => null, error => error);
            await startCamera();
            if (attempt !== enrollmentAttempt) return;
            startupStage = 'models';
            captureButton.disabled = true;
            setMessage(`Camera connected. Preparing scanner: ${preparation.completed} of ${preparation.total} model checks ready.`);
            const modelError = await modelLoading;
            if (modelError) throw modelError;
            if (attempt !== enrollmentAttempt) return;
            setMessage('Automatic capture is active. Face the camera while the landmark points appear.');
            scheduleAutomaticCapture(100);
        } catch (error) {
            if (attempt !== enrollmentAttempt) return;
            stopCamera();
            setMessage(startupStage === 'models' ? 'Camera access worked, but the verification models could not load. Check your connection, reload this page, and try again. Enrollment has not been saved.' : error?.name === 'NotAllowedError' ? 'Camera permission was denied. Allow camera access in your browser settings, then reopen enrollment.' : error?.name === 'NotFoundError' ? 'No camera was found. Check your phone or connected camera, then reopen enrollment.' : error?.name === 'NotReadableError' ? 'The camera is busy or unavailable. Close other camera applications and try again.' : 'The camera could not initialize. Check camera permission and open this page directly in Chrome, Edge or Safari, then try again.', true);
        }
    };

    const captureReferenceImage = (box) => {
        const canvas = document.createElement('canvas');
        canvas.width = 320;
        canvas.height = 320;
        const sourceWidth = video.videoWidth;
        const sourceHeight = video.videoHeight;
        const side = Math.min(Math.max(box.width, box.height) * 1.55, sourceWidth, sourceHeight);
        const centerX = box.x + (box.width / 2);
        const centerY = box.y + (box.height / 2);
        const sourceX = Math.max(0, Math.min(sourceWidth - side, centerX - (side / 2)));
        const sourceY = Math.max(0, Math.min(sourceHeight - side, centerY - (side / 2)));
        canvas.getContext('2d').drawImage(video, sourceX, sourceY, side, side, 0, 0, 320, 320);

        return canvas.toDataURL('image/jpeg', 0.86);
    };

    const captureSample = async () => {
        if (captureInProgress || !stream || !modelsLoaded || samples.length >= TEMPLATE_COUNT) return;
        const attempt = enrollmentAttempt;
        const captureToken = captureLoopToken;
        const current = () => attempt === enrollmentAttempt && captureToken === captureLoopToken;
        captureInProgress = true;
        captureButton.disabled = true;
        try {
            const fullOptions = new faceapi.TinyFaceDetectorOptions(FACE_DESCRIPTOR_DETECTOR);
            const quickOptions = new faceapi.TinyFaceDetectorOptions({ ...FACE_DESCRIPTOR_DETECTOR, inputSize: 320 });
            const scan = options => faceapi.detectAllFaces(video, options).withFaceLandmarks(true).withFaceDescriptors();
            let checkedFrames = 0;
            const detect = async () => {
                if (!current()) return [];
                if (checkedFrames === ENROLLMENT_FACE_QUALITY_CONFIG.stabilitySamples - 1) return scan(fullOptions);
                const faces = await scan(quickOptions);
                if (!current() || faces.length) return faces;
                return scan(fullOptions);
            };
            poseInstruction.textContent = 'Face the camera and hold still';
            const finalQuality = await captureQualitySequence(detect,
                { width: video.videoWidth, height: video.videoHeight }, ENROLLMENT_FACE_QUALITY_CONFIG,
                faces => {
                    if (!current()) return;
                    drawFaceBox(faces);
                    scanStage = 0;
                    updateProgress();
                    checkedFrames++;
                    setMessage(faces.length === 1 ? 'Face detected. Hold still.' : 'Position your face inside the scanning frame.');
                });
            if (!current()) return;
            if (!finalQuality.acceptable) throw new Error(qualityMessage(finalQuality.reason));
            scanStage = 1;
            updateProgress();
            poseInstruction.textContent = 'Capturing facial template…';
            setMessage('Capturing facial template...');
            const finalFace = finalQuality.detection;
            const obstructions = await obstructionDetector.detect(video);
            if (!current()) return;
            const faceObstructions = obstructions.filter(item => obstructionMatchesFace(item, finalFace.detection.box));
            if (faceObstructions.length) throw new Error(obstructionMessage(faceObstructions));
            referenceImage = captureReferenceImage(finalFace.detection.box);
            samples = [Array.from(finalQuality.descriptor)];
            scanStage = 2;
            setMessage('Face template captured successfully. Select Save Enrollment to finish.');
        } catch (error) {
            if (!current()) return;
            scanStage = 0;
            setMessage(error.message || 'Face capture failed.', true);
        } finally {
            if (!current()) return;
            captureInProgress = false;
            updateProgress();
            if (stream && samples.length < TEMPLATE_COUNT) scheduleAutomaticCapture(60);
        }
    };

    const submitEnrollment = async () => {
        if (samples.length !== TEMPLATE_COUNT || !referenceImage || !enrollmentUrl) return;
        completeButton.disabled = true;
        captureButton.disabled = true;
        setMessage('Saving facial enrollment securely…');
        try {
            const response = await guardedFetch(enrollmentUrl, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ descriptors: samples, reference_image: referenceImage, model_version: modelVersion,
                    ...(root.dataset.cloudEnrollment === 'true' ? { biometric_sync_consent: document.getElementById('selfEnrollmentConsent')?.checked === true } : {}) }),
            });
            const payload = await readJsonResponse(response);
            if (!response.ok) {
                const validationMessage = payload.errors ? Object.values(payload.errors).flat()[0] : payload.message;
                throw new Error(validationMessage || 'Server validation failed.');
            }
            setMessage(payload.pending_approval
                ? 'Re-enrollment submitted for Administrator approval. Your current templates remain active.'
                : `Enrollment complete for ${payload.student_name}.`);
            stopCamera();
            const successDialog = document.getElementById('studentEnrollmentSuccess');
            if (successDialog) {
                closeModal();
                successDialog.querySelector('h2').textContent = payload.pending_approval
                    ? 'Re-enrollment request submitted'
                    : 'Face enrollment complete';
                successDialog.querySelector('[data-enrollment-success-message]').textContent = payload.pending_approval
                    ? 'An administrator will review your request. Your current face template remains active.'
                    : 'Your face enrollment was saved successfully.';
                successDialog.addEventListener('close', () => {
                    window.location.assign(successDialog.querySelector('a').href);
                }, { once: true });
                successDialog.showModal();
            } else {
                window.setTimeout(() => window.location.reload(), 900);
            }
        } catch (error) {
            setMessage(error.message || 'Enrollment could not be saved.', true);
            completeButton.disabled = false;
            captureButton.disabled = samples.length === TEMPLATE_COUNT;
        }
    };

    document.querySelectorAll('[data-enroll-student]').forEach((button) => {
        button.addEventListener('click', () => {
            const guide = document.getElementById('faceEnrollmentGuide');
            if (!guide || typeof guide.querySelector !== 'function') return openEnrollment(button);
            const consent = document.getElementById('selfEnrollmentConsent');
            const error = document.getElementById('enrollmentConsentError');
            if (error) error.hidden = consent.checked;
            if (!consent.checked) { consent.focus(); return; }
            guide.showModal();
            const proceed = guide.querySelector('[data-guide-continue]');
            proceed.onclick = () => { guide.close(); if (consent.checked) openEnrollment(button); };
            guide.querySelector('[data-guide-cancel]').onclick = () => guide.close();
        });
        button.addEventListener('pointerenter', prepareAhead);
        button.addEventListener('focus', prepareAhead);
    });
    captureButton.addEventListener('click', captureSample);
    completeButton.addEventListener('click', submitEnrollment);
    closeButton.addEventListener('click', closeModal);
    cancelButton.addEventListener('click', closeModal);
    modal.addEventListener('cancel', (event) => {
        event.preventDefault();
        closeModal();
    });
    modal.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab') return;
        const controls = [...modal.querySelectorAll('button:not([disabled]):not([hidden]), select:not([disabled]):not([hidden])')]
            .filter(control => control.getClientRects().length);
        const first = controls[0];
        const last = controls.at(-1);
        if (!first) return;
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });
    cameraSelect.addEventListener('change', async () => {
        try {
            samples = [];
            referenceImage = null;
            await startCamera(cameraSelect.value);
            updateProgress();
            setMessage('Camera changed. Automatic capture is active.');
            scheduleAutomaticCapture(700);
        } catch {
            stopCamera();
            setMessage('The selected camera could not be opened.', true);
        }
    });
    window.addEventListener('beforeunload', stopCamera);
    window.addEventListener('pagehide', stopCamera);
    updateProgress();
}
