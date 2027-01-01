# Render Free pilot deployment

Prepared for Docker / Singapore / 512 MB / approximately 15 synthetic pilot users.
No deployment, database migration or Git push is authorized by this document.

## Architecture and boundaries

The image defaults to DEPLOYMENT_MODE=cloud. Existing XAMPP installations default to lab; their .env and databases are unchanged. Cloud middleware rejects capture APIs, face enrollment/re-enrollment, evidence image access, live monitoring and attendance-session operations before sessions or controllers execute. Normal portal records use the external database. No camera synchronization is implemented. Do not use real student information until separately approved.

Local storage in the cloud is temporary only. Current evidence-writing HTTP workflows are blocked. Future upload features must use an approved persistent storage service and explicit privacy review; setting FILESYSTEM_DISK alone does not redirect services which explicitly use the local disk. Do not run laboratory evidence services directly through cloud console commands. Cloud push-key generation is disabled: provide stable keys through secrets.

## Render settings

- Repository: mark-exze/VeriFaceX; approved main revision only.
- Runtime Docker; region Singapore; root directory blank.
- Dockerfile ./Dockerfile; build context .; Docker Command blank.
- Free instance; PORT=10000; health check /up; Auto-Deploy Off.
- No persistent disk. External MySQL/MariaDB is mandatory.
- /up establishes Laravel boot health, not database readiness. Check authenticated database-backed pages separately.

Use .env.render.example as the exact variable inventory. Fill blank secrets privately. Do not upload the XAMPP .env. The entrypoint rejects missing or unsafe cloud settings without connecting to the database. APP_KEY must be a new stable base64 32-byte key. Never put secrets in VITE_* variables. Leave DB_URL, DB_SOCKET and SESSION_DOMAIN unset.

Provide the provider CA as Render secret file mysql-ca.pem and set MYSQL_ATTR_SSL_CA=/etc/secrets/mysql-ca.pem. PEM/key files are excluded from Docker COPY. PDO certificate verification is enabled for both MySQL and MariaDB. Verify the actual provider handshake and rejection of incorrect CA/hostname before acceptance. Do not switch certificate checking off. TRUSTED_PROXIES=* is appropriate only with Render-controlled ingress; do not expose this configuration directly on an untrusted network.

## Controlled initialization (requires separate explicit approval)

1. Audit and sanitize deployment source before connecting/building on a third-party service. verifacex_p1.sql is tracked; Docker exclusions prevent copying it into the image but do not remove it from Git/history. Do not publish the dump or rewrite history without approval.
2. Create a NEW dedicated persistent database/user; never reuse local credentials. MySQL requires testing against its selected version; MariaDB compatibility is not a guarantee of identical MySQL behavior.
3. Build and validate the image in isolation. The final image checks locked production Composer platform requirements, discovers packages and includes compiled Vite assets. No migration is run during build or ordinary startup.
4. Prepare a private cloud-only environment file outside the repository. Mount its CA at /etc/secrets/mysql-ca.pem. Verify the target database host/name independently. Do not use the local .env.
5. Only after approval, run an isolated administrative container using --entrypoint php and docker/validate-environment.php. This validates settings without database access.
6. Only after approval and confirmed target, use the SAME isolated image/environment/CA mount with --entrypoint php and artisan migrate --force. Do not use migrate:fresh, db:wipe, or SQL imports. The override is necessary because ordinary startup always starts Apache.
7. Review then run DatabaseSeeder only on that new database in production to create lookups. Provision a separate administrator through a reviewed secure one-time mechanism. Use the explicitly enabled Render Free startup procedure in docs/ADMIN_BOOTSTRAP.md; never reuse demo users or local passwords.
8. Request approval before Create Web Service / Manual Deploy. Creating a service can immediately deploy it.
9. Verify TLS, login/roles/CSRF, session persistence after restart, asset loading, database persistence, blocked capture endpoints and cold starts with synthetic records.

## Resource limits and pending features

Apache prefork is capped at three workers, starts one, and recycles each after 300 connections. PHP memory_limit is 96 MB per request; OPcache budget is 64 MB plus interned strings. These are conservative starting limits, not a measured 512 MB guarantee: native allocations, shared memory and Apache overhead still require load testing. Requests above three concurrent workers queue. Node is build-only; camera inference stays in the lab browser.

Free Render sleeps when idle, has temporary storage and blocks normal SMTP ports. MAIL_MAILER=array is a deliberate non-delivering default; existing credential-delivery checks reject it. Account creation/email delivery needs an approved HTTPS mail provider integration. Do not claim emails were delivered.

QUEUE_CONNECTION=sync avoids unprocessed jobs without a worker. The image does not start Laravel's scheduler. Scheduled reminders/evidence retention and background push are not certified operational. Configure a separate approved scheduler or accept those features as unavailable. Do not expose an unauthenticated scheduling endpoint or bypass sleep with keep-alive traffic.

## Verification limitations

Local PHPUnit uses testing-only SQLite :memory: and refuses a non-testing/non-SQLite configuration. It does not migrate XAMPP. Docker was not found on PATH or in the standard Docker Desktop installation directory during preparation. Final-image execution, Apache binding, Linux extension installation, live database TLS, migration compatibility on managed MySQL and 512 MB load tests remain unverified until Docker/cloud access is available and approved. No runtime success is inferred from local PHP or Vite tests.

## Local verification results (2026-10-26)

- Focused Laravel suite: 29 tests / 442 assertions passed (deployment, administrator authorization, student behavior, occupancy).
- Deployment-specific suite: 5 tests / 100 assertions passed, including registered capture-route coverage, lab passthrough, TLS preflight rejection without secret disclosure, and forwarded HTTPS/client IP handling.
- JavaScript: 95 tests passed.
- Production Vite build passed; existing large camera-model chunk warning remains.
- Pint and git diff --check passed.
- The broader Laravel suite was started, then stopped because of slow progress after the focused suite completed. No full-suite pass is claimed.
- No application database connection/migration, real-data operation, commit, push or deployment was performed. Test migrations were confined to guarded SQLite :memory: databases.

## Missing validator deployment fix

The 6fc597a checkout tracked the entrypoint but omitted the locally existing validator and supporting deployment files. The Docker ignore rules did not exclude the validator. A local Docker build can conceal this mistake because it includes untracked files, whereas Render receives Git files only.

The Dockerfile now explicitly copies the validator and build checker, then verifies all required deployment files, PHP validator syntax and shell entrypoint syntax before runtime. Publish the complete reviewed deployment change set, not only the entrypoint. Verify `git ls-files docker` and the staged diff before the approved commit. Staging files does not publish them: Render will still run the old revision until a separately approved commit/push/deploy.

## Render secret-file worker permissions

The runtime adds www-data to supplementary GID 1000 without replacing its existing groups. Existing GID 1000 is reused, otherwise render-secrets is created. TLS settings and certificate contents are unchanged.

For an approved diagnostic deployment only, set RENDER_CA_DIAGNOSTIC=true. The entrypoint uses runuser (util-linux in the image) to initialize www-data's normal primary/supplementary groups and reads/parses the CA as that user before bootstrap/Apache. Only worker_ca_readable and worker_ca_parseable booleans are printed. Failure stops startup; no DB connection or record writes occur in this diagnostic. Keep BOOTSTRAP_ADMIN_ENABLED absent/false during diagnosis. Remove RENDER_CA_DIAGNOSTIC after verification. No Render environment values were changed during implementation.

This matches the current stock Apache www-data worker configuration. If Apache user/group configuration is customized later, update the diagnostic identity too. GID 1000 membership can grant access to other Render secret files in that group; keep this service's secret inventory minimal. Passing readability/parsing is not a verified Aiven TLS handshake. Docker remains unavailable locally; test real worker permissions and HTTPS requests after an approved deployment.
