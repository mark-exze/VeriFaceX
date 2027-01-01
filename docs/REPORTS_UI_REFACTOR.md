# Unified administrator reports

Root cause of stacked audit metrics: the audit report used `monitoring-metrics`
outside the route-scoped Monitoring workspace, so the grid declaration never applied.
Attendance/session reports used a different metric/layout path. The report navigation
also used a floating pill bar rather than connected academic-style tabs.

All three report types now share one green `page-hero`, a single title (VeriFaceX
Reports), active report subtitle, three connected tabs, content panel and one metrics
loop. A report-only Vite stylesheet owns the grid, spacing, tables and print rules;
it is loaded only on Reports and cannot restyle another portal's print output.
Attendance keeps its four existing metrics. Audit uses three columns at ordinary
desktop widths and six when space permits; tablet/mobile use two, with one only
at very narrow widths. Filters retain the report type and query-string pagination.

Audit category filtering remains. A validated, case-insensitive action substring
filter is applied to the same mapped event collection as search, pagination and
summary. Repeated records remain distinct. Fast recent/summary paths fall back to
the filtered event collection when an action filter is present so counts agree.
No attendance, occupancy, category or anomaly calculation changed.

Print uses landscape A4 with repeated table headings and unclipped records. It hides
sidebar/top bar, breadcrumbs, navigation, filters, buttons and pagination. The title,
active report, selected filters, generation time, metrics and current-page records
remain. It explicitly states that printing includes the current page only, while
summary totals cover the matching dataset unless labeled on this page.

No schema, environment, real student data or historical audit records changed.
Validation uses isolated SQLite records and intercepted browser fixtures; no real
camera/provider or production database interaction is needed.

Validation: 84 relevant Laravel tests / 2280 assertions; 102 JavaScript tests;
10 deployment checks; production Vite build; Pint and diff whitespace checks passed.
Populated and empty reports passed 60 browser states across 1920, 1440, 1366,
1024 and 390px in light/dark themes, including filters, disclosure and print rules.
The build retains its existing large camera/ML bundle warning. Production deployment
and live production data were not exercised.
