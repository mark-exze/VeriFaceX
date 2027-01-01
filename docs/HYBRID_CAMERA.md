# Hybrid camera integration audit and design

## Multi-instructor upgrade (2026-10-27)
This section supersedes the original single-operator/session-map pilot instructions below.
New laboratory events automatically include a signed academic identity instead of a
cloud session ID. No `HYBRID_OPERATOR_EMAIL` or `HYBRID_SESSION_MAP` is needed for new events.
The receiver requires exactly one matching session using instructor email **and**
university ID, course code, academic year, semester, section program/year/name,
room name, occurrence date, and schedule day/type/start/end. Row IDs may differ.
Matching is exact and never approximate. Sessions may have different actual opening
times. An unscheduled session matches only another unscheduled session with the same
academic identity and date; multiple such sessions are ambiguous and rejected.
Missing/ambiguous sessions are not auto-created.
Academic records and sessions must exist on both installations; this is not roster replication.

Every event independently checks an active Instructor who owns the offering, active
offering/schedule, consistent room assignment, student enrollment and consent. The
station remains trusted only for its configured rooms. Browser login never grants
access to the signing secret. Multi-instructor access does not authorize cloud camera inference.

Set `HYBRID_LOCAL_ROOM_IDS` to comma-separated approved local room IDs and
`HYBRID_ROOM_IDS` to approved cloud room IDs. Existing singular `HYBRID_LOCAL_ROOM_ID`
and `HYBRID_ROOM_ID` settings remain valid fallbacks when plural settings are omitted.
Room names and academic identifiers must agree across installations; no room-ID map is needed.
Do not set a plural variable to an empty string: omit it to use the singular fallback.
Keep existing station ID/secret, HTTPS endpoint and lab APP_KEY. Do not change station
identity while old events are pending. New code does not read `HYBRID_SESSION_MAP`.
Retain the old cloud `HYBRID_OPERATOR_EMAIL` only until legacy queued events drain;
then remove it. Deploy cloud support before upgrading the lab sender.

The existing Windows task invoking `php artisan schedule:run` every minute also runs
`hybrid:sync` when lab hybrid mode is enabled. Use the existing XAMPP PHP executable,
repository working directory, and trusted task account with access to private configuration.
Do not install a second overlapping task. `withoutOverlapping` and the queue file lock
protect concurrent invocations. This change does not edit Windows Task Scheduler.

Queue status reports accepted/pending counts and safe issue codes. `pairing_missing`
means check/open the corresponding cloud session and compare identifiers;
`pairing_ambiguous` means review duplicate sessions/timetables. Rejected session groups
remain encrypted and preserve event order while other instructors continue. Retries
retain the original signed event identity and never duplicate attendance or occupancy.
Network errors retain the queue for the next minute. No provider error body or personal
identity is printed. New cloud receipts acknowledge already committed retries even after
closure or timetable changes; altered payloads for the same ID are rejected.

The existing 15-minute expiry and scan-gap safeguards still apply: prolonged outages
require manual attendance review, not backdating or silently discarding events.
Stop capture for an affected session, resolve configuration before expiry, and rerun
`php artisan hybrid:sync`. Preserve the encrypted queue for review if expired; never
edit IDs or payloads to force acceptance. Ineligible local sessions are reported by count
and their source database records are preserved. Discovery is capped at 200 sessions
and 2,000 events; sends remain bounded to 100 attempts per run.

No new migration is needed for this upgrade. Existing unique receipt constraints,
session row locks, transactions, HMAC replay checks and encrypted queue format remain.
SQLite tests cannot verify live MySQL lock behavior or real camera/Render performance.

Upgrade validation: full isolated Laravel 480 tests / 7,469 assertions; focused enrollment,
hybrid and deployment suite 40 / 474; JavaScript 97; deployment harness 10; production
build, Pint and whitespace checks passed. Existing camera bundle-size warning remains.
Test configuration explicitly disables hybrid by default instead of inheriting local
settings; hybrid tests opt in. No real database, local environment or scheduled task was changed.

## Audited baseline
Baseline: d5f92cb. No production or XAMPP data may be changed during implementation.
`RestrictCloudCapture` blocks attendance lifecycle, monitoring, biometric enrollment,
raw attendance/facial APIs and occupancy APIs before authentication. These are not
all equivalent: lifecycle and monitoring already enforce actor ownership, while
capture currently assumes a trusted laboratory deployment.
Camera A uses browser inference followed by server template matching in
`MultiFactorAttendanceService`. Camera B uses the existing JavaScript line-crossing
tracker, followed by `OccupancyEventService` session/camera checks. Enrollment uses
three 128-dimensional templates. Existing templates are JSON in the lab DB, not
encrypted at rest; pending replacements use encrypted casts. No cloud migration of
these templates is proposed. Matching thresholds, models and tracker stay unchanged.

## Proposed trust boundary (recorded before implementation)
Use an opt-in lab-server bridge, never a browser-held signing key. The bridge reads
committed verification and occupancy records, maps explicitly paired local sessions
to cloud sessions, and sends only minimal signed event metadata over verified HTTPS.
The cloud independently checks a configured workstation, room, active operator,
open session, active enrollment and current student consent. It writes receipts and
attendance/occupancy atomically with a unique event ID. It never accepts raw images,
descriptors or a browser `verified=true` assertion through the bridge.

Browser session management and read-only monitoring become available in cloud mode;
raw capture endpoints remain lab-only. Cloud monitoring must not auto-start cameras.
Enrollment/re-enrollment remains on the trusted laboratory installation with existing
consent and approval flows; the cloud presents instructions rather than uploading
biometric material to ephemeral storage. Local databases are not assumed identical:
session pairing is explicit and student identity is resolved by university ID.

The lab queue is encrypted with the lab application key, bounded and locked. A failed
send keeps its event; expired/invalid events require review and are never silently
counted as verified. Receipt time is cloud-controlled. Closed sessions reject delayed
events rather than backdating attendance. No shell, queue worker or inference is
required on Render; a lab-side scheduled command performs bounded synchronization.

## Deployment gate
No migration, secret update, camera activation or database write is part of source
validation. Administrators must approve the new receipt-table migration and provision
separate private workstation credentials before enabling. Physical camera operation,
live Aiven transactions, offline recovery and Render memory acceptance require a lab
pilot. Existing plaintext lab templates require disk/database encryption and retention
operations at deployment; do not silently rewrite existing biometric records.

## Route authorization matrix
| Surface | Cloud behavior | Security boundary |
| --- | --- | --- |
| Instructor/admin teaching session lifecycle | Existing start, close and detail actions enabled | Existing login, role, ownership, room/schedule validation and CSRF |
| Live/occupancy/room monitoring | Read-only cloud results; no camera initialization | Existing login, role and offering ownership |
| `POST /api/hybrid/events` | Disabled unless explicitly enabled | HTTPS, server-held workstation HMAC, timestamp, room, operator, enrollment and receipt transaction |
| `api/attendance/*`, `api/facial-*` | Capture rejected | Lab-only; hybrid lab additionally requires a loopback socket peer |
| Occupancy event/evidence writes and facial verification pages | Capture rejected | Same lab restriction plus existing authenticated workflow |
| Enrollment/re-enrollment GET pages | Laboratory instructions | Existing role authorization |
| Enrollment/re-enrollment writes and admin evidence access | Rejected | Existing lab consent, approval and evidence access controls retained |

The machine endpoint does not use session cookies as authentication. Browser actions
retain CSRF protection. Tests use an in-memory SQLite database and synthetic fixtures;
HTTP delivery is faked and does not send student events to Render.

## Implemented pilot scope and limits
The pilot supports one room-scoped station credential. Browser capture endpoints
remain lab-only; enabling hybrid mode additionally restricts their socket peer to
loopback. Run the lab web server bound to loopback, with no reverse proxy, tunnel,
port forwarding or shared workstation account. Protect its configuration and database
with Windows ACLs and full-disk encryption. The signing secret is server-side only.
A compromised lab OS or lab operator session is outside this trust boundary: this is
not hardware attestation and it does not prove liveness against a malicious lab host.

New face templates written while hybrid mode is enabled use an encrypted JSON envelope
compatible with the existing JSON column. Legacy templates remain readable and are
not rewritten. Re-enrollment retains existing encrypted pending requests and approval
workflow. Capture images are not added to the bridge payload. Existing lab evidence
expiry jobs remain required. Follow the institution's consent and retention policy;
no automatic destruction of existing biometric templates was introduced.

The cloud receiver accepts only signed JSON over HTTPS. Signatures bind method, path,
body and a 60-second request timestamp. A receipt unique on station/event prevents
retries from incrementing occupancy or recording attendance twice. Receipts are retained
as minimal audit metadata. Session/room/operator/enrollment checks occur in a transaction.
It uses receipt time for attendance status and rejects new events older than 15 minutes,
closed sessions and events before session opening. Rejected/expired events stay pending
for manual review; they never become verified automatically. Duplicate receipt retries
can be acknowledged after closure. Offline delivery is bounded to 2,000 retained IDs
and 100 sends per run. A scan gap over 15 minutes stops for review instead of silently
skipping laboratory records. Initialize/run synchronization before starting capture.
No automatic roster/session replication exists: staff must provision matching approved
students (university IDs), enrollment, rooms and sessions separately, then pair sessions.
Do not copy biometric templates to Aiven. Account passwords need not match.

## Explicit deployment procedure (not executed by this change)
1. Deploy validated code with `HYBRID_ENABLED=false`. Keep existing Render HTTPS,
   verified Aiven CA and session settings. No startup migrations were added.
2. Obtain explicit approval to run only the new migration against the confirmed Aiven
   application schema (currently identified as `verifacex_pilot`, not the service's
   default connection database `defaultdb`). Use an authorized maintenance connection:
   `php artisan migrate --path=database/migrations/2026_10_27_000001_create_hybrid_event_receipts_table.php --force`.
   Never run this against local XAMPP as part of these instructions.
3. Provision matching lab and cloud academic records through their existing authorized
   workflows. Confirm course, instructor, date, room and schedule for each paired session.
4. Set these Render environment values privately:
   - `HYBRID_ENABLED=true`
   - `HYBRID_STATION_ID`: unique stable identifier, at most 64 characters
   - `HYBRID_STATION_SECRET`: independently generated random secret, at least 32 bytes;
     use 64 random hexadecimal characters, not an account password
   - `HYBRID_ROOM_ID`: approved **cloud** room ID
   - `HYBRID_OPERATOR_EMAIL`: active authorized cloud instructor/admin account
5. On the trusted lab process, set the same station ID/secret plus `DEPLOYMENT_MODE=lab`,
   `HYBRID_ENABLED=true`, `HYBRID_OPERATOR_EMAIL` for its authorized local operator,
   `HYBRID_LOCAL_ROOM_ID` for its local room, `HYBRID_CLOUD_URL=https://your-service.onrender.com`,
   and `HYBRID_SESSION_MAP={"local-session-id":cloud-session-id}` using actual numeric IDs.
   Keep the existing lab APP_KEY stable; queue/template encryption depends on it.
   Use private process configuration; this implementation did not edit local `.env`.
6. Run `php artisan hybrid:sync` on the lab server to validate commissioning. Run its
   Laravel scheduler every minute via the existing trusted Windows scheduled process.
   No Render queue worker is required. Logs contain counts/status only, not payloads.
7. Check the cloud monitoring page, preserved student/administrator access, an actual
   Camera A match and Camera B IN/OUT, temporary disconnection and reconnection. Measure
   Render memory and TLS/MySQL concurrency under the 15-student pilot. Automated SQLite
   tests do not establish those live guarantees. Render cold starts can delay delivery.
8. On expiry/rejection, stop capture and inspect lab records and cloud session state.
   Use existing authorized manual correction procedures. Do not alter event IDs to
   force acceptance or edit the encrypted queue. Preserve it privately for review.
9. To revoke the workstation, disable `HYBRID_ENABLED` on Render or rotate the station
   secret on both ends. Do not reuse a station ID after restoring/resetting a lab database
   whose source event IDs could repeat. Clear pairing only after its queue is resolved.

No private key, student record, biometric image or database dump belongs in Git.
The bridge does not claim live deployment, physical camera acceptance or measured
512 MB performance; Render performs no inference and requests are small/bounded.

## Source validation (2026-10-27)
- Full isolated Laravel suite: 473 tests, 7,387 assertions passed.
- JavaScript: 97 tests passed, including cloud polling/reconnect/error handling.
- Deployment startup/packaging checks: 10 passed.
- Production Vite build, dirty-file Pint and Git whitespace checks passed. The existing
  large camera-model bundle warning remains; those models are not loaded by the cloud monitor.
- Reviewed staged paths and credential patterns: no private environment, queue, SQL dump,
  real student data or credentials included. Test accounts and secrets are synthetic.
- Docker is unavailable locally. Image startup, Aiven concurrency/TLS, physical cameras,
  end-to-end live synchronization, responsive browser acceptance and 512 MB load remain unverified.
- No local/production database records, environment settings or Render secrets changed.
# Optional phone enrollment upgrade

The default laboratory-only biometric policy described below remains unchanged unless explicitly enabled. See [PHONE_FACE_ENROLLMENT.md](PHONE_FACE_ENROLLMENT.md) for the separately authenticated, encrypted two-way approved-template exchange and phone enrollment feature. Raw images are never synchronized. Existing attendance events and algorithms retain their separate behavior.
