# VeriFaceX mask and headwear detector

- Architecture: YOLOv8n object detector, exported to ONNX opset 12
- Classes: `Headwear` (0), `Mask` (1)
- Training source: Roboflow Universe `YOLOV8 hat detection`, forked as `verifacex-mask-headwear-v1`
- Dataset license: CC BY 4.0
- Dataset: https://universe.roboflow.com/yolov8-hat-detection/yolov8-hat-detection
- Model SHA-256: `3f440f5daab3ca512a18f3a8053d57822d4a9eefa56551191582389f6f1b8a0c`

The model runs in the browser through ONNX Runtime Web. Camera frames are not sent to Roboflow or another inference API. It is a secondary obstruction warning and not liveness detection.

## Supplemental eyewear classifier

Camera A also uses Qualcomm FaceAttribNet (BSD-3-Clause), exported to ONNX opset 17 by the [Face Attribute Detection project](https://github.com/yakhyo/face-attribute). The model is loaded independently of the primary attendance scanner and classifies detected face crops locally. Only the eyeglasses and sunglasses output heads are used; regular corrective eyeglasses are informational and do not independently reject attendance. The hat/headwear and mask classifications continue to use the original detector. Unclassified capture problems remain generic warnings.

- Asset: `face-attrib-net.onnx`, downloaded from the project's `weights` release
- Input: 128×128 RGB face crop, aspect-preserving zero padding, NCHW, pixels divided by 255
- SHA-256: `1bf7c6453bec2fb28e0830f3a76dceb9ffd020124f87b28da5355940a7bc6e48`
- License: `LICENSE-FaceAttribNet.txt`

The type labels are model estimates. Field accuracy, performance and thresholds need classroom camera validation.

## Public source edition

This repository starts with a fresh history. Private operational notes, personal portraits, databases, uploads, credentials, backups, and local environment files are excluded. Researcher images use the application logo. Tests and development seeders contain synthetic fixtures and development-only passwords; never use those passwords in production. Configure your own email sender and secrets privately. See [publication review](docs/PUBLICATION_REVIEW.md).
