# Authorized camera viewing

An open attendance session can share Camera A and Camera B from the monitoring station. The operator starts both cameras, then chooses **Start sharing cameras**. Sharing begins only after this explicit action. Open the view-only link on another device, sign into the same VeriFaceX installation, and choose **Connect to live cameras**. Administrators can also open **View shared cameras** from the room's Live Monitoring page.

The session's owning instructor and active administrators have access. Students and other instructors are denied. Each connection is tied to its authenticated login and random browser client ID. The server rechecks account status, offering ownership, room/schedule availability, and the open session on each signaling request. Up to three viewers are supported. Five-second polling renews a 45-second lease. Browser peers close when authorization fails, the session ends, the operator stops sharing, a camera changes, or logout/navigation occurs. A 35-second client watchdog closes video if authorization checks stall. Browser suspension and abrupt network failure can delay callbacks until the browser resumes.

Video uses encrypted WebRTC transport between devices. Laravel retains encrypted connection descriptions in its existing shared cache for the short lease, and records sharing start/stop/viewer-join audit events. It does not store video. Audio and data channels are excluded. Viewers cannot operate cameras or record attendance through this page. Device screenshots or external recording tools cannot be prevented by a website. Share only when the institution authorizes remote classroom viewing.

## Render configuration

No migration is required. Use HTTPS, the existing verified database configuration, secure sessions, and `CACHE_STORE=database` (or shared Redis). Production fails closed for process-local cache drivers. Use the same website origin for the station and viewer. Separate local and cloud installations do not exchange signaling.

| Variable | Value |
| --- | --- |
| `CAMERA_STREAMING_ENABLED` | `true` to allow the explicit sharing controls, `false` to disable all routes |
| `CAMERA_STREAMING_STUN_URL` | Optional operator-approved `stun:hostname:3478` |
| `CAMERA_STREAMING_TURN_URL` | Optional `turns:hostname:5349` or `turn:hostname:3478` |
| `CAMERA_STREAMING_TURN_SECRET` | Private shared secret for a TURN service supporting the TURN REST shared-secret scheme |

ICE configuration defaults to no external services. Direct connections can work on reachable networks. Cross-network reliability requires an appropriately configured TURN relay, supplied separately from Render's web container. The shared secret stays server-side. Authenticated clients receive randomly named HMAC credentials valid for ten minutes. Relay credentials and network addresses in SDP must be treated as private. No provider credentials are included in source.

Both physical cameras and the station browser must remain active. Sharing clones camera tracks with bounded encoding targets (450 kbit/s and 15 fps per camera per viewer where supported). Browser hardware encoding and network capacity determine observed performance. Verification and occupancy processing continue using their original camera tracks. Overlays are local and are not included in the remote video.

## Verification

Run `php artisan test --filter=CameraStreamingTest`, monitoring access tests, `npm test`, and `npm run build`. Test real Camera A/B from two devices on the same site, then from separate networks with TURN. Verify instructor ownership, administrator access, student denial, logout, session closure, Stop sharing, network loss, and source switching. Observe both video and ongoing attendance/counting performance. Synthetic browser transmission does not establish physical camera or cross-network acceptance.

## Independent camera startup

Camera A starts barcode and face verification independently. Camera B starts automatically after Camera A is ready when a separate camera is available. A single shared camera switches to occupancy only through **Start Camera B (optional)**. Stopping Camera B keeps it stopped until manually started or the cameras are restarted. Failed automatic starts can be retried with its Start button. Refresh, a remembered shared-camera selection, and a Camera B model failure do not automatically take over Camera A. On a single-camera device, explicitly starting Camera B switches that camera to occupancy; stopping it resumes Camera A. A failed dedicated Camera B is not automatically replaced by Camera A. Backend/model startup has a 45-second limit per stage, downloads are aborted on model timeout, and late models are disposed. Slow networks or unsupported GPU/device capabilities can still require a retry. No occupancy observations are generated while Camera B is off.
