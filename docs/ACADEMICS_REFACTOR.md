# Administrator academic workflow audit — 2026-10-29

Baseline: 0a15d42. Inspected academic routes, WorkspaceController, AdminController,
shared InstructorController actions, admin layout/breadcrumb/tabs, catalog/rooms/
schedules/offerings and teaching create/edit/roster/enrollment views.

Confirmed problems before implementation:
- Academic navigation excludes admin teaching create/edit/roster screens.
- Shared teaching toolbar mixes attendance/monitoring/report links into academic forms.
- Offering editor's Back to My Courses points to a separate management landing.
- Store/update return back rather than the selected offering's details.
- Editor inputs discard old values after validation; labels lack explicit associations.
- Admin roster is a disconnected duplicate of the offering's existing roster detail.

Plan: use one shared academic category component; extend contextual academic breadcrumbs
to teaching forms; route successful administrator offering saves to canonical details;
retain old roster URL as a contextual redirect; retain instructor behavior separately.
Reuse page hero, section tabs, filter panel, status badges, modal/form tokens and existing
offering request validation/save service. No new CRUD endpoint or database schema.
Preserve all existing records, schedule IDs, ownership and attendance/camera/hybrid code.

Catalog and Rooms short forms already use existing shared dialog styles. Schedule overview
already has searchable Lecture/Laboratory filtering. Keep these implementations rather
than duplicate them. All academic views continue to extend the administrator shell.

## Implemented consolidation
- One academic breadcrumb component for all academic screens; one existing category
  navigation extended to administrator create/edit/enrollment. Current location marked
  accessibly. Landing categories use the same order.
- Canonical section/course/details remains the offering browser. The old teaching
  course URL is now the creation form, without a duplicate full offering directory or
  its unused listing query. Administrator roster URLs redirect to canonical details.
- Administrator creates/updates return to saved offering details; instructor returns
  and authorization remain separate. No route removed.
- Shared meeting-row script and theme-token form styles replace duplicated create/edit
  handlers/styles. Sparse submitted meeting indexes are supported; added rows receive
  unique indexes/labels. Existing schedule IDs remain intact.
- Reusable field feedback and short-form recovery retain catalog/room inputs and reopen
  the correct dialog on failure. Complex offering fields and meeting rows retain old
  input. Instructor selector data moves from Blade into the controller.

## Verification
- Full isolated SQLite Laravel suite: 493 tests, 8,278 assertions passed.
- Focused presentation/ownership fixtures: 71 tests, 2,200 assertions passed.
- JavaScript: 100 tests passed. Deployment startup harness: 10 tests passed.
- Production Vite build passed; existing large camera/ML bundle warning remains.
- Pint and git diff whitespace checks passed; route-name/controller regression included.
- Edge offline synthetic fixtures: 15 admin academic page states at 1440/1024/390px,
  light and dark themes. No live server mutation, external assets/providers blocked.
- Browser checks and synthetic HTTP requests are not production acceptance or physical
  camera validation. No migration, production/local database, environment, credential,
  attendance algorithm or hybrid configuration changed.
