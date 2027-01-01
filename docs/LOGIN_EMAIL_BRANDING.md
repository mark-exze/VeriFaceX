# Login, responsive navigation and email branding

The shared password-field asset enhances login and all three portal layouts,
including dynamically inserted password inputs. A native type=button control
preserves the input value, exposes Show/Hide password and aria-pressed, and uses
inline eye icons independent of an icon font. Specific input padding overrides
the shared form/density shorthand rules that otherwise let text overlap the icon.
Inputs remain masked and usable if JavaScript is unavailable.

Only dashboard-return navigation is tagged with `dashboard-return`. Above the
existing 768px mobile breakpoint it is hidden; at 768px and below the existing
button and destination remain. Back to Section, My Courses and other contextual
links are unchanged. The shared navigation row already wraps on narrow screens.

Emails now use the existing official asset at:
https://verifacex.codeuplabs.com/images/verifacex-official.png
It has meaningful alternative text and bounded 72px dimensions; no localhost,
relative image path or CID is used. The HTTPS endpoint returned 200 with an
image/png content type during validation. Email clients can still block remote
images; the text branding and instructions remain available.

## Render environment changes (operator applies separately)

```dotenv
APP_URL=https://verifacex.codeuplabs.com
MAIL_FROM_ADDRESS=verifacex@example.com
MAIL_FROM_NAME="VeriFaceX System"
```

For the existing Gmail API transport also set:
```dotenv
GMAIL_SENDER_EMAIL=verifacex@example.com
```

Keep the existing mailer/provider and authentication settings unless deliberately
reauthorizing the new mailbox. Gmail API uses GMAIL_SENDER_EMAIL as From and
requires its envelope to match; MAIL_FROM_ADDRESS alone does not override that
approved-sender guard. The OAuth grant must authorize this mailbox/send-as
identity. Provider authorization is not confirmed by a configuration change or
fake HTTP test. An operator must verify it privately and send one approved test
message before using real invitations. No real emails were sent in these tests.
Resend cannot assume permission to send as a gmail.com mailbox; do not switch to
it without an independently authorized sending identity. SMTP authentication
settings and local .env were not changed.

Production URL generation now uses configured APP_URL as its origin and HTTPS,
including when mail is generated during an HTTP request on an alternate host.
Signed-link generation/validation and tokens retain Laravel's existing logic.
Render's existing entrypoint rebuilds the config cache on startup; apply these
environment settings through the normal approved deployment process. Verify the
custom domain and TLS in Render first. No environment settings were changed here.

The current repository has administrator-managed temporary password reset emails
and profile password changes. It does not expose self-service password-reset or
email-verification routes, and User does not implement MustVerifyEmail. No new
authentication flow was added. Existing reset/import/authentication tests and a
signed-URL regression test protect the supported behavior.

## Validation notes

Browser fixtures use only synthetic records with every network request intercepted.
The 40 login/portal states cover 1920, 1440, 1366, 768 and 390px, light/dark themes,
keyboard toggling, icon alignment, retained values, repeated initialization,
mobile header clearance and dashboard-return visibility/destinations. No forms
were submitted to a real application. A separate 12-state Reports regression
checked populated/empty pages after converting leftover literal colors to the
existing shared theme tokens; this was required by the full-suite design guard.
Gmail and Resend API tests now assert HTTPS branding rather than a CID attachment.
The production build retains the existing camera/ML chunk-size warning.

Final checks: full isolated SQLite Laravel suite 505 tests / 8576 assertions;
JavaScript suite 102 tests; deployment checks 10; production Vite build; Pint;
route registration and diff whitespace checks passed. No secrets/private files
were included. Render environment changes and live provider authorization/delivery
remain operator actions and were not performed.
