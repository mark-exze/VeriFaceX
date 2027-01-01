# Student notifications

## Implemented behavior

- Student header bell before date/time; unread count and accessible right-hand drawer.
- Signed-in pages refresh every 15 seconds, on returning to the tab, and on reconnect. This is polling, not a WebSocket stream.
- Notifications and read state persist in the database and are scoped to the authenticated student. Feed pages contain 20 records; older records can be loaded.
- Upcoming active classes: 15-minute window, matching active enrollment and assigned schedule, including midnight transitions.
- Present, Late, Absent and other saved attendance statuses: alerts reflect recorded decisions, never infer absence from lack of a scan. New notifications are created for status/record revisions. Initial reconciliation includes the last seven days of changed records; historical changes older than five minutes do not trigger phone pushes.
- Unique event keys prevent repeated generation. An already-read notification is not sent to a phone.
- Generic lock-screen messages avoid exposing identity or attendance details. Opening them requires the normal authenticated student portal.
- Phone alerts are opt-in. They remain associated with that device after sign-out until disabled. A subscribed browser is reassigned to its currently signed-in student on reconciliation, preventing duplicate device ownership.
- Private subscription endpoints/keys are encrypted with APP_KEY. Push URLs are limited to known browser providers, and redirects are disabled. Never rotate APP_KEY without preserving encrypted subscriptions.
- Transient push failures retry on later scheduler passes, up to five attempts; expired subscriptions are removed. Push provider TTL is one hour. The in-app record remains available after push expiry. Retries may redeliver a phone message; the stable notification tag replaces duplicates.

## Setup

1. Install locked dependencies with `composer install`.
2. Run `php artisan migrate --path=database/migrations/2026_10_20_160000_create_student_notifications.php` (additive tables only).
3. Run `php artisan students:push-keys`, then `php artisan config:clear`. Keys are generated once in ignored `storage/app/private/webpush.json` without printing them. Keep this file private and persistent across deployments. Alternatively provide WEBPUSH_PUBLIC_KEY, WEBPUSH_PRIVATE_KEY and WEBPUSH_SUBJECT privately in environment configuration. On XAMPP Windows, set OPENSSL_CONF to the existing Apache openssl.cnf path if key generation cannot locate OpenSSL configuration.
4. Run Laravel's scheduler continuously: `php artisan schedule:work` in development; a supervised scheduler or minute cron invoking `php artisan schedule:run` in deployment. `students:notify` is scheduled every minute with overlap protection. No queue worker is required by this implementation.
5. Serve the portal over a public HTTPS URL, configure APP_URL accordingly, and ensure the site root serves student-notifications-sw.js and student.webmanifest. There is no offline cache of authenticated pages.
6. Students choose **Enable phone alerts** and grant browser permission. iPhone users must add the website to the Home Screen and launch that web app. Browser/OS notification settings and network availability affect delivery.

## Current verification limits

Local database migration and private key generation completed. Backend tests use isolated SQLite; browser UI checks mock notification API responses. Push delivery success/error paths are tested with a mocked transport, not a real phone/provider. No public HTTPS address is available yet, so actual phone delivery, installation and background delivery remain pending. Local HTTP continues to support the in-app drawer; it cannot establish public phone delivery. A development scheduler process is not a persistent production deployment and stops when the computer/process stops.

Dependency audit found existing advisories for symfony/http-foundation (CVE-2026-108082) and symfony/yaml (CVE-2026-109413). No advisory was reported for the added Web Push library; the existing Symfony updates are separate maintenance work.


## Administrator and instructor portals
The existing notification storage, encrypted device subscriptions, drawer and polling client also serve staff through role-protected `/admin/notifications/*` and `/instructor/notifications/*` routes. Historical table/class names are retained to avoid a data migration. Read actions remain scoped to the signed-in user.

Administrators receive pending password-change and face re-enrollment requests, plus grouped rejected/error verification alerts. Instructors receive reminders for their own active schedules, seven-day session updates, and verification issues within their own offerings. Verification attempts are grouped by session/day; counts update without repeatedly marking a read alert unread. Older items are catch-up records; only recent events are push eligible.

`php artisan students:notify` now processes all three roles. Keep Laravel's scheduler running for background reminders and push; visible pages independently refresh every 15 seconds and on reconnect. Phone delivery still requires public HTTPS and browser permission. Lock-screen text is generic; links open the appropriate authenticated role dashboard. No new database migration is required.
