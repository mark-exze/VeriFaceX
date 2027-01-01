# Temporary production administrator bootstrap

CLI only. No public registration route, migration, seeder change, or password reset is added. Existing XAMPP .env and database must remain untouched. Implementation does not authorize execution or deployment.

## Safeguards

`php artisan deployment:bootstrap-admin --confirm` requires all of:

- APP_ENV=production and DEPLOYMENT_MODE=cloud.
- Process environment BOOTSTRAP_ADMIN_ENABLED=true.
- Explicit expected database host/name matching Laravel's effective connection.
- MySQL/MariaDB on a provider hostname ending in .aivencloud.com, a readable TLS CA, and server-certificate verification enabled.

The command takes a database-scoped MySQL advisory lock. Concurrent invocations fail rather than compete. It then performs account/role creation in one transaction. Any administrator, including inactive accounts, prevents creation. Existing email/ID conflicts fail; no account is promoted, renamed or reset. The existing User model and Hash service are used. Failures print generic messages only, never exception/query details or credentials. No mail is sent. This is initial provisioning, not administrator recovery.

If the operation commits but the process loses connectivity before reporting success, rerun only after approval: the existing-administrator check prevents overwriting. The successful account itself is the persistent completion condition; this adds no table. Removing credentials/enablement is mandatory after verification. This is not a permanent tombstone if all administrators are later intentionally deleted.

## Temporary Render environment values

Set these privately in Render's Environment settings; never in source, chat, command arguments, screenshots, or local XAMPP .env:

- BOOTSTRAP_ADMIN_ENABLED=true
- BOOTSTRAP_EXPECTED_DB_HOST: exact Aiven hostname already configured in DB_HOST
- BOOTSTRAP_EXPECTED_DB_DATABASE: exact dedicated cloud database name
- BOOTSTRAP_ADMIN_EMAIL: intended administrator sign-in email
- BOOTSTRAP_ADMIN_UNIVERSITY_ID: unique administrative identifier
- BOOTSTRAP_ADMIN_FIRST_NAME and BOOTSTRAP_ADMIN_LAST_NAME
- BOOTSTRAP_ADMIN_PASSWORD: randomly generated private password, 16 or more characters, upper/lowercase, number and symbol, at most 72 UTF-8 bytes

The command reads temporary credentials directly from process environment rather than Laravel config; config:cache does not include them. Startup invokes the command only when BOOTSTRAP_ADMIN_ENABLED is exactly true. Missing, false or other values skip it. The command runs after production preflight and before configuration caching and Apache. It checks the live TLS cipher and actual database identity before acquiring the lock. Failure stops startup. Success removes the flag/password from the current process before Apache, but does not remove Render dashboard secrets. The production database schema must already exist through a separately approved migration procedure. No local database dump is needed.

## Execution on Render Free after explicit approval

1. Review/publish this implementation only after approval. Keep Auto-Deploy off and the Docker Command blank. No Shell, paid job or new software is needed.
2. Confirm the dedicated Aiven database already has the application schema. Bootstrap does not run migrations. Set the temporary values above privately in Render along with the existing production environment and CA secret file.
3. Explicitly authorize and trigger the selected deployment with BOOTSTRAP_ADMIN_ENABLED=true. Saving environment changes may itself initiate a deployment: choose the dashboard action deliberately.
4. The entrypoint validates production settings, invokes the existing `deployment:bootstrap-admin --confirm` command once for that startup, then starts Apache only on success. A refusal/failure exits nonzero before Apache; logs contain generic messages, never credentials.
5. Expect `Initial administrator created` or `Administrator already exists`. Existing accounts/passwords are never changed. The latter means the supplied password was not applied.
6. Verify sign-in and immediately perform the cleanup below. Do not use the removed --bootstrap-admin-once Docker Command override.

### Meaning of one-time execution

One account creation is protected by the existing database lock, transaction and administrator-existence check. With a persistent Render environment flag, a new container or automatic restart can invoke the command again; it will safely skip creation when an administrator exists. Literal exactly-once invocation across crashes/restarts cannot be guaranteed with only an environment flag and no persistent deployment marker. No ephemeral marker is used. Remove the flag/password to prevent invocation on future starts. If all administrators are intentionally deleted later while the trigger and credentials remain enabled, creation would become eligible again; cleanup is mandatory.

## Verify and remove secrets

- Open the production HTTPS login URL privately and sign in using the intended email/password. Confirm the administrator dashboard and correct role. Do not paste the password into chat or logs.
- If an administrator already existed, authenticate using that existing account; newly supplied bootstrap credentials were intentionally not applied.
- Immediately remove ALL BOOTSTRAP_ADMIN_* variables and both BOOTSTRAP_EXPECTED_DB_* variables from Render. Removing BOOTSTRAP_ADMIN_ENABLED disables execution; setting it to false is also safe but removal is preferred.
- Remove the enable trigger; the normal Docker Command remains blank. Replace running containers through an approved restart/redeploy so their old process environments no longer retain the credentials. Keep the permanent APP_KEY and database credentials.
- Verify sign-in once more after cleanup. The account's password hash remains in Aiven; no plaintext password is stored by this procedure.

## Validation boundaries

Tests use isolated SQLite and synthetic credentials: creation/hashing, role reuse, idempotence, inactive-administrator preservation, conflict/weak-password rejection, rollback and refusal outside production. Docker execution, real Aiven advisory-lock concurrency/TLS and actual cloud login still require approved acceptance testing. No production account was created during implementation.

Local verification: 17 tests / 193 assertions passed across bootstrap, Render deployment and administrator authorization; Pint and diff checks passed.

Render Free revision: five startup harness tests passed using existing Git Bash with fake PHP/Apache (no database access). Includes enabled/disabled/repeated/failed/preflight paths. These are not Docker or real Aiven acceptance tests.

Latest focused Laravel verification: 20 tests / 233 assertions passed, including mocked live-connection TLS rejection, existing-account success and lock release with redacted failure.
