# Table presentation checks

Run from the repository root. Export fixtures from an isolated in-memory database;
never point fixture tests at the local or deployed application database.

```powershell
$env:APP_ENV='testing'
$env:APP_CONFIG_CACHE=Join-Path $env:TEMP ('verifacex-table-test-'+[guid]::NewGuid().ToString('N')+'.php')
$env:DB_CONNECTION='sqlite'
$env:DB_DATABASE=':memory:'
$env:DB_URL=''
$env:PORTAL_TABLE_SNAPSHOTS=Join-Path $PWD 'storage/framework/testing/table-ui'
php vendor/phpunit/phpunit/phpunit tests/Feature/PortalTablePresentationTest.php
npm run build
node tests/browser/table-presentation.mjs
```

The browser check needs Playwright and Microsoft Edge. If Playwright is supplied
by an external runtime, set `PLAYWRIGHT_MODULE` to its absolute `index.mjs` path.
No new package dependency is required when using the bundled workspace runtime.

Coverage includes populated/empty role pages at 1440, 1024, and 390 pixels,
contained table overflow, collapsed filter panels and keyboard toggles,
always-visible search fields and their existing GET-form associations,
student row disclosure/print state, Student Edit/More and bulk selection,
and Instructor enrollment selection/meeting controls/shared search. HTML fixtures,
screenshots, and the JSON report stay under ignored `storage/framework/testing`.
Set `TABLE_PAGE_FILTER` to an optional filename regex for a focused rerun;
its report is saved separately as `report-focused.json`.

Every browser request is intercepted. Non-GET requests and remote resources are
blocked; local styles and images are allowed. Camera modules, icon-font CDNs,
and optional chart scripts are intentionally not loaded. This checks table
presentation and unsaved UI interactions, not live camera operation, external
services, or production deployment. Any script errors are retained in the report
for review rather than silently treated as a live-system pass.

Focused sidebar checks (using the same exported fixtures and PLAYWRIGHT_MODULE):

```powershell
node tests/browser/sidebar.mjs
```

Checks desktop collapse persistence, mobile toggling, hidden-navigation inertness, bottom logout geometry, destructive colors, and the logout confirmation across three role dashboards.


The compact admin breadcrumb/profile check is `node tests/browser/admin-navigation.mjs`.

Run `node tests/browser/themes.mjs` with the same exported fixtures to check
system dark preference, theme switching, saved preference, keyboard activation,
desktop/mobile overflow and light print styling across all three portals.

`node tests/browser/live-role-ui.mjs` is an authenticated integration check against
`http://127.0.0.1:8011` only. It requires an isolated, seeded SQLite application
instance with the repository's development-only sample accounts, never the local
MySQL or deployed database. Set APP_ENV=testing, DB_CONNECTION=sqlite,
DB_DATABASE to a disposable file under storage/framework/testing, DB_URL empty,
APP_CONFIG_CACHE to a nonexistent testing path, MAIL_MAILER=array and
SESSION_COOKIE=verifacex_ui_acceptance before migrating/seeding and serving on
8011. It submits login and sample student privacy consent, navigates 29 pages
at 1440px and 390px, blocks external resources, and checks script errors and
horizontal overflow. It does not test physical camera performance. Results stay
under ignored storage/framework/testing/live-ui. Stop the temporary server after
verification.

## Public source edition

This repository starts with a fresh history. Private operational notes, personal portraits, databases, uploads, credentials, backups, and local environment files are excluded. Researcher images use the application logo. Tests and development seeders contain synthetic fixtures and development-only passwords; never use those passwords in production. Configure your own email sender and secrets privately. See [publication review](docs/PUBLICATION_REVIEW.md).
