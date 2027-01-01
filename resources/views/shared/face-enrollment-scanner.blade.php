<dialog id="enrollModal" class="enrollment-scanner" aria-labelledby="enrollTitle" aria-describedby="enrollDescription">
    <div class="enrollment-modal">
        <header class="enrollment-modal-header">
            <div>
                <span class="enrollment-kicker">Guided face enrollment</span>
                <h2 id="enrollTitle">Scan your face</h2>
                <p id="enrollDescription">Enrolling <strong id="enrollStudentName"></strong>. Face forward in good lighting, hold still for automatic capture.</p>
            </div>
            <button id="closeEnrollment" type="button" class="btn btn-secondary" autofocus>Cancel scanning</button>
        </header>
        <div class="capture-layout">
            <section class="capture-preview" aria-label="Live face scanner">
                <div class="camera-toolbar">
                    <span><i aria-hidden="true"></i> Live camera</span>
                    <select id="cameraSelect" class="form-input" aria-label="Choose enrollment camera" hidden></select>
                </div>
                <div class="scanner-camera-frame">
                    <div class="enrollment-camera-stage">
                        <video id="enrollmentVideo" width="640" height="480" autoplay muted playsinline></video>
                        <canvas id="enrollmentOverlay" width="640" height="480" aria-hidden="true"></canvas>
                        <div class="face-position-guide" aria-hidden="true"></div>
                    </div>
                </div>
                <p class="scanner-preview-tip">Move closer until your face fills the guide. Keep your whole face visible — capture is automatic.</p>
            </section>
            <aside class="capture-panel" aria-label="Scanning guidance">
                <div class="capture-status">
                    <p id="captureProgress" class="capture-progress">Front-facing enrollment</p>
                    <h3 id="poseInstruction" class="pose-instruction">Face the camera</h3>
                    <p id="enrollmentMessage" class="enrollment-message" role="status" aria-live="polite" aria-atomic="true">Preparing camera…</p>
                </div>
                <ol class="pose-stepper" aria-label="Capture progress">
                    <li class="pose-step is-current" data-pose-step="0" aria-current="step"><span>1</span><div><strong>Align</strong><small>Face forward while 68 points are mapped.</small></div></li>
                    <li class="pose-step" data-pose-step="1"><span>2</span><div><strong>Capture</strong><small>Hold still for the quality checks.</small></div></li>
                    <li class="pose-step" data-pose-step="2"><span>3</span><div><strong>Save</strong><small>Save one front-facing template.</small></div></li>
                </ol>
                <p class="scanner-lighting-tip"><i class="ri-sun-line" aria-hidden="true"></i> Face a light source. Remove masks and hats, and keep other people out of view.</p>
            </aside>
        </div>
        <footer class="modal-actions">
            <span class="scanner-auto-note">One front-facing template. Hold still, then save.</span>
            <button id="cancelEnrollment" type="button" class="btn btn-secondary">Cancel</button>
            <button id="captureSample" type="button" class="btn btn-primary" disabled hidden>Capture Sample</button>
            <button id="completeEnrollment" type="button" class="btn btn-primary" disabled>Save Enrollment</button>
        </footer>
    </div>
</dialog>
