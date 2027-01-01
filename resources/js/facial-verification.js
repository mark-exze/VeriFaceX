import { createModelPreparation } from './biometrics/model-preparation';
import * as faceapi from '@vladmandic/face-api';
import { captureQualitySequence, qualityMessage, FACE_DESCRIPTOR_DETECTOR, FACE_QUALITY_CONFIG } from './biometrics/face-quality';
import { createObstructionDetector, obstructionMatchesFace, obstructionMessage } from './biometrics/obstruction-detector';

const root = document.getElementById('facialVerificationApp');

if (root && document.getElementById('verificationOffering')) {
    const offeringSelect = document.getElementById('verificationOffering');
    const studentSelect = document.getElementById('verificationStudent');
    const cameraSelect = document.getElementById('verificationCamera');
    const cameraLabel = document.getElementById('verificationCameraLabel');
    const video = document.getElementById('verificationVideo');
    const message = document.getElementById('verificationMessage');
    const result = document.getElementById('verificationResult');
    const startButton = document.getElementById('startVerificationCamera');
    const captureButton = document.getElementById('captureVerification');
    const stopButton = document.getElementById('stopVerificationCamera');
    const offerings = JSON.parse(root.dataset.offerings);
    let stream = null;
    const obstructionDetector = createObstructionDetector(root.dataset.obstructionModelPath);

    const setMessage = (text, isError = false) => {
        message.textContent = text;
        message.className = isError ? 'verification-message error' : 'verification-message';
    };

    const stopCamera = () => {
        if (stream) stream.getTracks().forEach((track) => track.stop());
        stream = null;
        video.srcObject = null;
        captureButton.disabled = true;
        stopButton.disabled = true;
    };

    const preparation = createModelPreparation({
        face: () => faceapi.nets.tinyFaceDetector.loadFromUri(root.dataset.modelPath),
        landmarks: () => faceapi.nets.faceLandmark68TinyNet.loadFromUri(root.dataset.modelPath),
        recognition: () => faceapi.nets.faceRecognitionNet.loadFromUri(root.dataset.modelPath),
        obstruction: () => obstructionDetector.load(),
    });

    const listCameras = async () => {
        const devices = (await navigator.mediaDevices.enumerateDevices()).filter((device) => device.kind === 'videoinput');
        const selected = cameraSelect.value;
        cameraSelect.replaceChildren();
        devices.forEach((device, index) => cameraSelect.add(new Option(device.label || `Camera ${index + 1}`, device.deviceId)));
        cameraLabel.hidden = devices.length < 2;
        if (selected && devices.some((device) => device.deviceId === selected)) cameraSelect.value = selected;
    };

    const startCamera = async (deviceId = null) => {
        stopCamera();
        stream = await navigator.mediaDevices.getUserMedia({
            video: {
                width: { ideal: 640 },
                height: { ideal: 480 },
                ...(deviceId ? { deviceId: { exact: deviceId } } : { facingMode: 'user' }),
            },
            audio: false,
        });
        video.srcObject = stream;
        await video.play();
        await listCameras();
        if (deviceId) cameraSelect.value = deviceId;
        captureButton.disabled = false;
        stopButton.disabled = false;
        setMessage('Camera ready. Ensure exactly one face is visible.');
    };

    const populateStudents = () => {
        stopCamera();
        result.hidden = true;
        studentSelect.replaceChildren(new Option('Select a Student', ''));
        const offering = offerings.find((item) => String(item.id) === offeringSelect.value);
        (offering?.students || []).forEach((student) => studentSelect.add(new Option(`${student.university_id} — ${student.name}`, student.id)));
        studentSelect.disabled = !offering || offering.students.length === 0;
        startButton.disabled = true;
        setMessage(offering && offering.students.length === 0 ? 'This offering has no active Student enrollments.' : 'Select an actively enrolled Student.');
    };

    const captureAndVerify = async () => {
        captureButton.disabled = true;
        result.hidden = true;
        setMessage('Detecting and comparing one face…');
        try {
            const quality = await captureQualitySequence(
                () => faceapi.detectAllFaces(video, new faceapi.TinyFaceDetectorOptions(FACE_DESCRIPTOR_DETECTOR))
                    .withFaceLandmarks(true)
                    .withFaceDescriptors(),
                { width: video.videoWidth, height: video.videoHeight },
                { ...FACE_QUALITY_CONFIG, stabilitySamples: 3, averageDescriptors: true },
            );
            if (!quality.acceptable) throw new Error(qualityMessage(quality.reason));
            const obstructions = await obstructionDetector.detect(video);
            const faceBox = quality.detection.detection.box;
            const faceObstructions = obstructions.filter((item) => obstructionMatchesFace(item, faceBox));
            if (faceObstructions.length) throw new Error(obstructionMessage(faceObstructions));
            const descriptor = Array.from(quality.descriptor);

            const endpoint = root.dataset.endpointTemplate.replace('__STUDENT__', studentSelect.value);
            const response = await fetch(endpoint, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': root.dataset.csrfToken },
                body: JSON.stringify({ course_offering_id: Number(offeringSelect.value), descriptor }),
            });
            const payload = await response.json();
            if (!response.ok) throw new Error(payload.message || Object.values(payload.errors || {}).flat()[0] || 'Verification failed.');

            result.hidden = false;
            result.className = `verification-result ${payload.matched ? 'match' : 'no-match'}`;
            result.textContent = payload.matched ? 'MATCH' : 'NO MATCH';
            setMessage(payload.matched ? 'The live face matches the selected Student.' : `Verification rejected: ${payload.reason}.`);
            stopCamera();
        } catch (error) {
            setMessage(error.message || 'Face verification failed.', true);
            captureButton.disabled = !stream;
        }
    };

    offerings.forEach((offering) => offeringSelect.add(new Option(offering.label, offering.id)));
    offeringSelect.addEventListener('change', populateStudents);
    studentSelect.addEventListener('change', () => {
        stopCamera();
        result.hidden = true;
        startButton.disabled = !studentSelect.value;
        if (studentSelect.value) preparation.load().catch(() => {});
        setMessage(studentSelect.value ? 'Open the camera when the selected Student is ready.' : 'Select an actively enrolled Student.');
    });
    startButton.addEventListener('click', async () => {
        if (!navigator.mediaDevices?.getUserMedia) return setMessage('Camera access is not supported by this browser.', true);
        startButton.disabled = true;
        try {
            setMessage('Preparing face verification…');
            await preparation.load();
            await startCamera();
        } catch (error) {
            stopCamera();
            setMessage(error?.name === 'NotAllowedError' ? 'Camera permission was denied.' : 'Model or camera initialization failed.', true);
        } finally {
            startButton.disabled = !studentSelect.value;
        }
    });
    captureButton.addEventListener('click', captureAndVerify);
    stopButton.addEventListener('click', () => {
        stopCamera();
        setMessage('Camera closed.');
    });
    cameraSelect.addEventListener('change', async () => {
        try {
            await startCamera(cameraSelect.value);
        } catch {
            stopCamera();
            setMessage('The selected camera could not be opened.', true);
        }
    });
    window.addEventListener('beforeunload', stopCamera);
    window.addEventListener('pagehide', stopCamera);
}
