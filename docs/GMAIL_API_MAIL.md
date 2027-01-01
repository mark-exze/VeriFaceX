# Gmail API invitation delivery (Render Free)

Gmail is the selected transport in `.env.render.example`, not in the local `.env`.
Resend HTTPS remains available, unchanged, for review/approved rollback. No live
mail, OAuth grant, production secret update, deployment or database operation was
performed while implementing this integration.

## Existing workflow preserved

StudentSpreadsheetImporter retains CSV validation/normalization, independent row
transactions, duplicate skipping, account creation and per-row reporting.
TemporaryPasswordDelivery uses the registered Laravel transport. Existing
TemporaryPasswordMail Markdown creates HTML and plain text with the official HTTPS logo;
Symfony renders the complete MIME message, base64url-encoded into Gmail's `raw`.
`email_sent=true` / `accepted_unconfirmed` means API acceptance only, never inbox
delivery. Rejected/ambiguous failures remain `not_accepted_or_unknown`. Duplicate
imports do not resend or reset existing accounts. Do not reimport to retry a send;
use the existing explicit credential-recovery process after reviewing the outcome.

## One-time OAuth authorization on a trusted administrator workstation

1. Create/select your Google Cloud project and enable Gmail API. Configure OAuth
   consent branding/audience. For External Testing, add only the approved sender
   as a test user. The 15 students are recipients, not OAuth users.
2. Configure only `https://www.googleapis.com/auth/gmail.send`. Do not request
   mail.readonly, mail.modify, full mailbox access, profile or additional scopes.
3. Create an OAuth **Desktop app** client for this local loopback helper. Keep its
   client secret private. The helper binds only 127.0.0.1 on a random port and uses
   state + PKCE; no production callback or public authorization endpoint is added.
4. Run `python scripts/authorize-gmail.py` locally. Enter the client ID, hidden
   client secret, approved account email, and a NEW absolute private output path
   outside this checkout and outside synchronized/shared folders. Browser OAuth
   displays consent; neither client secret nor refresh token enters the browser.
   Sign in as exactly the approved sender (login_hint is a hint, not enforcement).
   The send endpoint is addressed to the configured sender rather than `me`, so
   a token for an unrelated account cannot silently send under another identity.
5. Helper requests offline access, validates state and returned scope, exchanges
   the code over verified HTTPS, and saves only the four required environment
   values. It never sends a message or prints tokens. Windows ACL restricts the
   new file to the current user; Unix mode is 0600. Securely copy values to Render
   secrets and remove the local file. Never paste tokens into chat, tickets,
   screenshots or source control. Do not run under terminal/HTTP recording.
6. If cancelled, timeout, wrong account, missing refresh token or broader scopes:
   revoke that grant in Google Account permissions and repeat deliberately.

Google External **Testing** refresh tokens expire after **7 days** for gmail.send.
This is unsuitable for unattended long-term operation. Move to an appropriate
production consent configuration before ongoing use, following Google's applicable
verification requirements; publishing does not guarantee approval or prevent
revocation. Refresh tokens can also expire/revoke due to user revocation, account
security changes, inactivity and token limits. Reauthorize privately when needed.

## Render environment (requires owner approval to apply)

```dotenv
MAIL_MAILER=gmail_api
GMAIL_CLIENT_ID=<set privately in Render>
GMAIL_CLIENT_SECRET=<set privately in Render>
GMAIL_REFRESH_TOKEN=<set privately in Render>
GMAIL_SENDER_EMAIL=verifacex@example.com
MAIL_FROM_NAME="VeriFaceX System"
```

For this mailer the From address is GMAIL_SENDER_EMAIL, independent of stale
MAIL_FROM_ADDRESS. Other mailers and local XAMPP configuration are unchanged.
Do not select failover/roundrobin around Gmail: a fallback after an ambiguous
submission could duplicate invitations. APP_DEBUG=false; keep Laravel request
recorders, Telescope/Nightwatch/debug proxies and HTTP body logging disabled for
mail/OAuth requests. Laravel's application config cache contains these secrets;
restrict filesystem access and rebuild config cache through the existing release
procedure after secret changes. Never bake private `.env` or cached production
config into the image. Runtime requires outbound HTTPS to oauth2.googleapis.com
and gmail.googleapis.com; no SMTP ports or PHPMailer are used.

## Failure and retry policy

Access tokens are reused in transport memory until expiry minus 60 seconds;
Render restarts/independent PHP workers may refresh separately. Refresh-token
exchange failures, invalid_grant/revocation, wrong scopes and missing settings
fail closed before sending. Only an explicit Gmail 401 permits one fresh-token
resubmission. 400/403/429 are reported without automatic send retry; check scopes,
sender, quotas and throttling before manual recovery. Network errors, 5xx and
success without a message ID are ambiguous and are NOT automatically retried.
No HTTP failover or durable automatic outbox is introduced. Gmail has no send
idempotency key here; a successful submission followed by process/connection loss
cannot be proven from the application. A Gmail message ID is not a delivery receipt.

For the 15-student pilot, import a small approved batch and review per-row results.
Do not infer recipient delivery or spam placement from API acceptance. Confirm
receipt separately with the recipients. gmail.send cannot read Sent mail, mailbox
status or bounces; this implementation intentionally requests no read access.

## Validation (isolated, fake HTTP only)

```powershell
php artisan test --compact --filter="GmailApiImportTest|ResendImportTest|StudentImportAndCredentialTest|StudentIdentityValidationTest"
php vendor/bin/pint --test app/Mail/Transport/GmailApiTransport.php app/Providers/AppServiceProvider.php app/Services/Accounts/TemporaryPasswordDelivery.php config/mail.php config/services.php tests/Feature/GmailApiImportTest.php
```

PHPUnit uses isolated SQLite memory database, fake DNS and fake HTTP/OAuth; no real
emails or MariaDB/student data changes. Native Google authorization, actual Render
connectivity, quota acceptance and recipient delivery remain unverified.

Primary documentation:
- https://developers.google.com/workspace/gmail/api/guides/sending
- https://developers.google.com/workspace/gmail/api/reference/rest/v1/users.messages/send
- https://developers.google.com/identity/protocols/oauth2
- https://developers.google.com/identity/protocols/oauth2/native-app

## Implementation files and recorded results

New: app/Mail/Transport/GmailApiTransport.php, scripts/authorize-gmail.py,
tests/Feature/GmailApiImportTest.php and this document.
Updated: config/mail.php, config/services.php, app/Providers/AppServiceProvider.php,
app/Services/Accounts/TemporaryPasswordDelivery.php, .env.render.example,
docs/STUDENT_IMPORT_EMAIL.md and AGENTS.md. Pre-existing uncommitted importer,
controller, UI and Resend work was retained, not replaced.

Focused suite: 68 tests / 765 assertions passed. Pint formatting and final style
check passed; OAuth helper Python syntax checked without running authorization.
No full repository test-suite pass is claimed. No secrets were added to source.
For synchronous CSV imports, use very small batches: Render/request timeouts can
interrupt a batch after some messages are accepted. Review row/account outcomes
before manual recovery. A pilot of 15 recipients does not guarantee quota access,
Google verification, delivery or freedom from provider anti-abuse throttling.

Current branding/domain setup and provider authorization requirements: see [LOGIN_EMAIL_BRANDING.md](LOGIN_EMAIL_BRANDING.md).
