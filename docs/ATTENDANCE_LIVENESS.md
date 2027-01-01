# Camera A attendance liveness

After the barcode is accepted, Camera A automatically classifies each quality-approved face using the bundled MobileNetV3 anti-spoofing model before submitting the existing identity comparison. No movement prompts are required. Only candidates passing the provisional live-score threshold are submitted. The pending token specifies the required model version; missing or invalid screening evidence cannot authorize attendance. Model results are transient.

The existing face-recognition model is unchanged. `ATTENDANCE_LIVENESS_ENABLED` defaults to true. The ONNX model is warmed when Camera A starts; a frozen final quality frame is used for screening and the attendance evidence image. No schema migration is required. Browser-side classification assumes a trusted monitoring client and is not certified presentation-attack detection. The provisional threshold and one-second end-to-end target require physical classroom calibration; software tests do not demonstrate field accuracy or guarantee photo rejection.

Before production acceptance, test consenting enrolled students with ordinary live capture, printed photos and static phone photos, different lighting and supported devices. Record genuine pass/reject outcomes, photo rejection outcomes, capture interruptions and elapsed time. Use supervised alternative attendance when automated verification cannot complete.

Model source: [Intel Open Model Zoo anti-spoof-mn3](https://github.com/openvinotoolkit/open_model_zoo/tree/master/models/public/anti-spoof-mn3). The downloaded ONNX artifact matches the upstream SHA-384 checksum recorded in model.yml. See the bundled upstream license notices.
