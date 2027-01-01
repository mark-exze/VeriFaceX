# Three-stage learning activity

This module uses existing Student and Administrator authentication. No lesson content or student identities are seeded. It does not change attendance, cameras, enrollment, or hybrid synchronization.

## Installation and configuration

Build assets with `npm ci` and `npm run build`. Review and explicitly approve the additive migration before running it against any persistent database:

```sh
php artisan migrate --path=database/migrations/2026_11_07_180000_create_activity_module.php --force
```

The migration creates `learning_activities`, `activity_attempts`, `activity_stages`, and `activity_events`. It does not rewrite existing records. Keep the existing `APP_KEY` stable: activity content and attempt snapshots are encrypted with it. No new environment variables, queue worker, or scheduler is required. Existing user foreign keys restrict accidental removal of linked activity history.

Administrators open `/admin/activities`, create an activity, and configure all three stages. Select only identities approved for the challenge; confirm approval explicitly. Enter instructions, optional accepted name variants, and real questions using the question builder or its advanced JSON editor. Enumeration answer groups define the required slots; each group contains equivalent variants. Puzzle requires a clue and partially hidden pattern. Shuffle content must permit a scrambled value different from every accepted answer. Each question awards two points, with all-or-nothing scoring for enumeration.

Save the complete configuration, then open participation. Content cannot be edited while open or after an attempt exists. Closing prevents new attempts/stage starts while allowing already active stages to finish. Answer review is optional and available only after closure and completion. Opening participation again suppresses participant answer review.

Students visit `/activity`; unauthenticated students return there after sign-in and any required privacy consent. Each stage requires its identity challenge, then an explicit Start action. Identity challenges do not start the five-minute timer or award points.

## Routes

- Student: `GET /activity`, `POST /activity/{activity}/begin`, `GET /activity/attempts/{attempt}`, and CSRF-protected `POST /activity/attempts/{attempt}/{action}` for state, unlock, start, save, submit, heartbeat, and event.
- Administrator: `/admin/activities` for listing/creation, `/{activity}/edit`, `/{activity}/participation`, `/{activity}/results`, and `/{activity}/attempts/{attempt}` for detail/reset. All paths retain the `/admin/activities` prefix.

Reset requires a closed activity, the acting administrator's current password, and typing `RESET`. It deletes only the selected attempt and its stage/event children, records an audit entry, and permits a fresh attempt. It does not delete the account or any academic records.

## Integrity and recovery

Snapshots freeze grading and identity rules per attempt. Server-side transactions, row locks, a unique activity/user constraint, authoritative deadlines, and idempotent submission protect transitions. Expired stages finalize lazily on the next request using previously saved answers; late changes are rejected. Browser clock changes cannot extend deadlines.

Autosave uses a short debounce. Connection loss cannot guarantee unsaved answers reach the server: leave the page open, reconnect, and confirm Saved. A tab owns a 45-second server lease, renewed while active. Another tab can recover after expiry without resetting the stage timer. Refresh recovery may therefore require waiting up to 45 seconds.

Unlock failures apply a persisted cooldown after five failures, in addition to endpoint throttling. Answer keys and accepted identity names are not included in participant responses before authorized review. Content and payload sizes are bounded; event recording is capped at 500 events per stage.

## Monitoring limitations

Only detectable focus/visibility/fullscreen/page-exit metadata is recorded. Overlapping signals are consolidated. Durations use server receipt times and can be affected by connection delays. Events may be missing or bypassed and are not proof of misconduct; they never automatically change scores. Websites cannot reliably block operating-system shortcuts, detect other displays, overlays or screen recording. No screen, microphone, webcam, or biometric capture is added.

## Verification

`tests/Feature/ActivityModuleTest.php` covers authorization, identity checks/cooldowns, stage order, scoring, deadlines, autosave/locking, leases/recovery, privacy, reset/audit rollback, and configuration. Tests use isolated SQLite with synthetic records. `tests/browser/activity.mjs` exercises actual rendered fixtures and mocked responses in Edge at desktop/tablet/mobile widths in both themes; it never submits real student data. Production MySQL concurrency and actual cross-device/network interruption behavior require deployment acceptance testing after approval.
