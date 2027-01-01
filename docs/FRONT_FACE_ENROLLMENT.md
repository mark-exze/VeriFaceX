# Front-facing enrollment

New enrollment captures one 128-value front-facing descriptor. The scanner progressively draws the 68 actual detected landmarks and facial contours. Reduced-motion users see the complete overlay immediately. No blink is required.

Enrollment and verification now use the same 512-pixel Tiny Face Detector configuration and the existing tiny landmark/recognition models. Enrollment requests a higher-resolution camera image where available and enables continuous focus/exposure on cameras that support those controls. It checks five frontal, quality-approved frames, rejects descriptor changes beyond the existing 0.35 temporal limit, and saves their arithmetic mean as the single template. The mean retains the model's original Euclidean scale. Only the mean and the existing review image are submitted.

Camera A checks three stable frames. For a consistently single visible face, its submitted live descriptor is averaged across those frames to reduce frame noise. When more than one face is visible, each candidate retains its separate final descriptor after temporal consistency checks; descriptors from different people are never averaged. Diagnostic verification uses the same detector and three-frame averaging. Existing one- and three-template enrollments remain usable by the server's current target-student comparison at 0.48. Open-set identification retains its existing stricter threshold and margin.

This corrects capture inconsistencies; it does not establish a measured change in false-match or false-nonmatch rates. Real-device acceptance needs consented same-person and different-person trials across the intended phones, webcams, lighting, distances, and poses. Very low light, blur, occlusion, and substantial pose changes can still prevent a match. A poor existing reference may require re-enrollment and administrator approval. Stored templates are not automatically retrained or rewritten, and pending replacement templates become active only after approval.

A single centered, front-facing face must pass the existing stable-image, descriptor-consistency and mask/headwear checks before Save becomes available. The scanner submits one descriptor and the existing reference image. Camera frames and landmark observations are not retained as a video or uploaded as a landmark sequence. This is not certified liveness or presentation-attack detection.

Existing three-template enrollments and review requests remain compatible. Student re-enrollment still requires administrator review. Verification thresholds, encrypted cloud storage, and approval cleanup remain unchanged. No migration or existing-template conversion is required.

Camera B counting-line position, orientation, direction, view ratio, rotation, person-box preference and supported zoom are saved in this browser per room. They survive logout and browser restarts unless browser storage is cleared. A new room starts with a vertical line. Hardware zoom is restored only within the camera's supported range.

Monitoring speech remains opt-in. Its voice preference defaults to female, using known voice names where available. The selector also exposes actual installed voices. Browser speech APIs do not provide a reliable gender field; a requested voice cannot be guaranteed on every device. Settings are stored on the current browser, not synchronized between devices.
