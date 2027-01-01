# Monitoring & Records presentation audit

Navigation revised after this initial design: seven horizontal tabs; System Audit
Trail remains in Reports. See ADMIN_LIVE_MONITORING.md for the current implementation.

Baseline: 7d4f922. Scope: overview, facial enrollment, approvals, live monitoring,
attendance, verification, occupancy, audit report and operational attention.

Confirmed issues: category navigation occurs after filters on several pages, and
inside the optional off-schedule block on Occupancy Logs. System Activity mixes
report navigation with monitoring navigation. Metrics use incompatible dimensions,
hardcoded white surfaces and unrelated colors. Overview cards are oversized.
Operational filter selects lack visible labels. Capture already has a working
three-pose indicator and protected local camera workflow; retain its identifiers
and handlers, improve presentation and initialization/error messaging only.

Implementation preserves controllers, routes, schema, queries, permissions,
consent text and all camera/attendance/hybrid algorithms. Shared components provide
navigation and metric presentation; scoped tokens keep other portals unaffected.

## Delivered
- One eight-destination navigation component immediately follows each monitoring
  header, including room details and empty occupancy states. Audit reporting retains
  printing/filter/pagination controls without a second navigation bar.
- The administrator shell applies a route-scoped monitoring workspace and contextual
  breadcrumb. Sidebar, account controls, notifications and unrelated portals remain.
- Compact three/two/one-column overview; shared real-data metric component; responsive
  navigation grid, standardized filters/tables/empty states and token-based colors.
- Guided capture retains its existing three poses, consent safeguards, control IDs,
  capture validation, camera cleanup and local model paths. Improves modal sizing,
  dark contrast, live status announcements and actionable initialization errors.
  Camera availability badges describe registered hardware, not a verified live feed.
- Removes the obsolete monitoring branch from generic academic/user category tabs;
  no controller, endpoint, migration, query, environment or record changed.

## Validation
- Full isolated SQLite Laravel suite: 495 tests / 8,441 assertions passed.
- Final focused presentation rerun after refinements: 66 tests / 2,116 assertions passed.
- JavaScript suite: 100 tests passed. Deployment startup suite: 10 tests passed.
- Production build passed (existing large camera/ML chunk warning remains).
- Edge: all nine module pages at 1440/1024/390px, light/dark (54 states), navigation,
  keyboard filters, viewport containment, capture layout and print navigation.
- Real enrollment UI handlers exercised with fake models and three simulated camera
  failures (permission denied, missing device, busy device). No camera opened or real
  student submitted. External network requests and mutations blocked in fixtures.
- Pint, JavaScript syntax and diff whitespace checks passed; changed-file secret scan.
- Physical-camera acceptance, live Render/Aiven operation and real-device privacy
  permissions remain unverified. Existing backend/hardware algorithms unchanged.
