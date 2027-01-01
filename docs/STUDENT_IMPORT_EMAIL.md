> Gmail API is now selected in the Render example. See [GMAIL_API_MAIL.md](GMAIL_API_MAIL.md) for current setup and retry policy. This Resend implementation remains available for an explicitly approved rollback; no production selection was changed automatically.

# Student import and HTTPS account email

Root cause: Render MAIL_MAILER=array is rejected by TemporaryPasswordDelivery before Mail::send. No job is queued: the importer calls send synchronously after account commits. Queue workers cannot fix an array transport. Generic transport failures log only user ID, mailer and exception class; provider bodies/passwords are not logged. No live Render logs or credentials were accessed during this change.

## Render configuration after approval

MAIL_MAILER=resend_https
RESEND_API_KEY=<private restricted sending key>
MAIL_FROM_ADDRESS=<address on your Resend-verified sending domain>
MAIL_FROM_NAME=VeriFaceX
APP_URL=https://<actual production hostname>
QUEUE_CONNECTION=sync

Use the Resend dashboard to verify a domain you control and complete its DNS requirements. Do not assume verifacex@example.com can be used: Gmail is not a domain you control. Restricted test senders may send only to the provider-approved test recipient. Without a verified sender/key, production email remains blocked. Keep secrets in Render environment settings, never Git. The template is not an actual environment change. After approval, deploy/restart to refresh cached mail config. Local .env and SMTP configuration remain untouched.

## Flow and results

CSV headers stay university_id, first_name, last_name, email, program, year_level, section; middle_name is optional. Existing extra timestamp columns remain tolerated. Shared normalization/rules enforce Axx-xx-xxxxx, valid mail syntax and DNS mail-domain checks. This does not prove mailbox ownership. Duplicate headers are rejected.

Each valid new student is committed independently using existing account creation/hashing and academic-section resolution. Invalid rows are reported failed; an existing ID OR email is skipped without changing the account, password or resending. Unique database indexes remain the concurrency safeguard. Creation failures roll back that row and never send its email. Successful rows remain imported when other rows fail. Review the per-row result table and imported/skipped/failed counts.

The HTTPS transport uses https://api.resend.com/emails, certificate verification enabled by default, bounded connection/request timeouts, and up to three attempts for connection errors, rate limiting and selected server errors. Retries use an identical rendered payload and random idempotency key within the same send call. Permanent rejections are not retried. Provider response bodies and chained HTTP exceptions are not exposed. Existing HTML/text template and inline official logo are preserved.

accepted_unconfirmed means transport/provider acceptance only, not delivery. not_accepted_or_unknown includes rejected, unconfigured and timed-out requests; a timeout may have been accepted remotely. Check the provider dashboard before further action. No delivery webhooks are implemented, so the application never claims confirmed delivery.

Repeated CSV import NEVER retries old invitations, even after a failure. This avoids duplicate invitations and preserves passwords. Automatic retries are limited to the original send call. No plaintext password is stored in an invitation table; the existing one-time authorized administrator password fallback remains. If those credentials are no longer available, use an approved existing password-recovery workflow; do not re-import to reset passwords. Durable background retry/outbox and verified webhook delivery tracking are not included.

## Operational limits

Synchronous import can be slow during provider outages; use small pilot batches and review the result before another import. A process termination between commit and sending can leave a created account without an email; duplicates still skip rather than guessing or resending. A later durable invitation/outbox design would require separate schema approval. Never import real students during testing. Tests use in-memory SQLite, fake Mail and Http::fake with stray requests blocked; no real messages are sent. No production migration is needed for these code changes.

Provider references: https://resend.com/docs/api-reference/emails/send-email and https://resend.com/docs/dashboard/emails/idempotency-keys

Validation: 77 tests / 913 assertions passed across API/import/email/identity/student/authorization checks; Pint and git diff --check passed. Provider calls were faked; no live API acceptance or recipient delivery was verified.
