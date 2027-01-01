# Administrator operational monitoring

Six Academics-style horizontally scrolling Monitoring & Records tabs replace the grid. Operational Attention is integrated into the room dashboard with the existing protected
review URL retained. System
Activity is removed from this workspace and its overview; Reports still contains
System Audit Trail, including its filters and printing.

## Read-only room dashboard

`GET /admin/live-monitoring/{room}/state` is Administrator-only, authenticated,
rate limited and private/no-store. It never starts cameras or generates sessions.
The room must be active with registered monitoring hardware. Polls every five
seconds while visible, reconnects on returning online, and retains old values with
an explicit disconnected message after failure. Receipt success is not camera health.

Metrics use existing records. Total Scans counts recorded Barcode verifications;
Verified Students counts committed multi-verification attendance, not merely an
accepted barcode or face result. Missing occupancy is null, never fabricated zero.
Comparison and review status use the existing occupancy/anomaly rules. Camera B
events remain anonymous. Camera availability stays unknown: there is no existing
station camera heartbeat protocol. Device registration is shown separately.

Feed pages contain 20 records, limited to the latest 100 events (five pages). Each
source query is bounded to at most 101 rows; aggregate queries calculate totals.
Stable source/record IDs prevent duplicate DOM rows. Only allowlisted scalar fields
are serialized; no arbitrary metadata, barcode credentials, face templates, evidence
images, tokens or video URLs are returned. Actual timestamps and receipt delays are
displayed. Local/cloud provenance does not assert an event is happening now.

## Hybrid extension

The existing bridge previously exported completed multi-factor attendance and
occupancy only. It now also exports session-scoped Barcode/Face attempts, including
rejections and errors, through the same HMAC, encrypted outbox, ownership pairing,
room/enrollment/consent checks, session lock, transaction and unique receipt handling.
Unresolved/unconsented identity is omitted. No raw payload or biometric is exported.

Completed factors travel with attendance using minimal hashed verification references
and original timestamps. A provisional attempt and later completion reuse the same
verification record. New attendance receipt IDs are versioned, leaving old signed
queue payloads/receipts immutable. Existing accounts/attendance are never overwritten.
Occupancy counting is unchanged; imported observation timestamps retain original time.

No environment variables, migrations or scheduler changes are needed. Deploy both
cloud and laboratory application code before expecting the new attempt events.
The existing one-minute Windows task limits cloud freshness; five-second dashboard
polling does not make laboratory synchronization instantaneous. Existing max-age,
open-session/window and queue safety checks still reject ineligible offline events.
Off-schedule events have no validated paired session and remain laboratory-only;
the dashboard explicitly discloses that limit. Historical records are not invented.

## Validation boundaries

Use isolated SQLite records, fake HTTPS transports and intercepted browser requests.
Do not activate real cameras or write production data during UI testing. Live station
connectivity, real Aiven concurrency and Render load require a separate pilot check.

## Executed checks

- Full isolated SQLite Laravel suite: 499 tests / 8,441 assertions passed.
- Focused presentation/hybrid/room suite: 99 / 2,550; final security/monitoring rerun:
  35 / 447 passed after identity redaction refinements.
- JavaScript: 102 tests passed; deployment startup harness: 10 tests passed.
- Production Vite build, Pint, JavaScript syntax and diff whitespace checks passed.
- Edge synthetic fixtures: 54 desktop/tablet/mobile light/dark states, all seven
  scrolling tabs, feed paging, disconnected retention/reconnect without duplication,
  camera error presentation and print navigation. No real data or devices used.
- Changed-file secret review found no private keys, credentials, SQL dumps or local
  environment files. No database/configuration/migration files changed.

## Final six-tab presentation revision

The six categories now reuse Academics tab geometry: raised active tab, shared
content border, single row and horizontal scrolling. Compact headings replace the
large decorative banners. Operational Attention is no longer a tab/overview card;
its derived status, reason codes and evidence-review link appear in room Live
Monitoring. The original protected review route remains for direct links and
historical session investigation. The polling response now includes the latest
record receipt time separately from the original activity timestamp. No review
rules, synchronization, camera algorithms, database or environment changed.

Final revision verification: full Laravel 499 tests / 8,451 assertions passed;
focused presentation 72 / 2,281 and final structural checks 3 / 127 passed.
JavaScript 102 tests, deployment 10 tests, Vite build, Pint, syntax, whitespace
and changed-file secret scan passed. Existing large ML bundle warning remains.
Browser final revision: 48 responsive/theme states across six categories, room
details and overview; polling/paging/reconnect, filters, print and three simulated
camera errors passed. No physical camera or production database used.

## Hero restoration and simplified room view

Root cause: monitoring-specific selectors replaced the shared hero background with
transparent, removed its border, and hid the icon/kicker. These overrides are removed;
all monitoring pages use the original shared green hero component again.
Room view now contains five classroom facts, four main statistics, one four-column
activity feed and a compact monitoring status panel. Detailed camera statistics,
schedule, polling diagnostics and synchronization explanations remain in a collapsed
Technical Details disclosure. Recorded Attendance counts actual attendance rows;
occupancy remains null when evidence is missing. Existing authenticated polling,
privacy, authorization, operational rules and hybrid processing are unchanged.

The recent activity region has a bounded scroll height with sticky column headings.
Delayed-event labels remain visible, with receipt details available on hover.

Restoration checks: 72 focused Laravel tests / 2,292 assertions; 102 JavaScript
tests; 10 deployment tests; 48 final browser screen/theme states; production build,
Pint, syntax, whitespace and changed-file secret scan passed. Browser checks cover
shared green hero background/icon, four cards, four feed columns, collapsed technical
panels, paging, reconnect and simulated camera errors. No real data/device use.
Full restoration regression suite: 499 Laravel tests / 8,450 assertions passed.
