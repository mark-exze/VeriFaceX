# Deletion safeguards

The implementation reuses existing statuses, role boundaries, SystemLog audits,
Laravel hashing, encrypted confirmation tokens, and portal modal styling.

## Action inventory and policy

| Existing action | Protection and result |
| --- | --- |
| Student or instructor Deactivate, Reactivate, bulk status, and status changes through Edit | Confirmation and current acting administrator password. Bulk selections also require the displayed typed word. Accounts and linked history remain stored. |
| Course or room availability | Confirmation for unused records. Linked history raises the requirement to the current actor password. Existing in-use restrictions still apply. |
| Schedule Deactivate or Reactivate, including administrator teaching aliases | Confirmation. Linked sessions or enrollments require the current actor password. Open sessions must first be closed. |
| Schedule permanent Delete | Administrator password and DELETE. Only an unused schedule can be deleted. Linked history blocks deletion and directs the user to Deactivate. |
| Course offering Delete and status changes through either management route | Delete archives through existing inactive status, displayed as Archived. Linked records require a password. All schedules, enrollment rows, sessions, attendance and occupancy history remain. Existing Edit supports reactivation. |
| Enrollment Remove, selected removal, and alternate enrollment routes | Withdraw through existing dropped status. The single-record route requires confirmation for an unused membership and a password when history exists. The selected-removal endpoint always requires a password and typed WITHDRAW, including a one-record selection. Reenrollment restores the existing membership and its meeting assignment. Completed memberships cannot be withdrawn. |
| Scheduled attendance session Cancel | Confirmation. Existing linked records require a password and remain stored. |
| Administrator face-template replacement or approval, and pending face-request rejection | Confirmation and current administrator password. Existing biometric validation remains. Replacement retires previous templates and reference files. Rejection discards pending material and retains active templates. |

In instructor-owned workflows, authorized instructors confirm sensitive or bulk
withdrawals with their own current password. Administrator passwords are verified
only against the authenticated administrator in administrator workflows. No actor
ID supplied by a client is used as the password identity. This preserves the
existing instructor enrollment and schedule permissions.

## Permanent deletion workspace

Administrators can open **Archive & Deletion** from the sidebar. The record-type
selector covers users, courses, sections, offerings, schedules, rooms, cameras,
devices, memberships, sessions, attendance, verification, occupancy, face records,
barcode credentials, evaluation responses, saved reports and pending requests.
The archived/inactive filter uses existing statuses. Existing deactivate/archive
and reactivation workflows remain available in their management pages.

The separate DELETE /admin/data-management/{type} endpoint always requires the
currently authenticated administrator's password and the exact word DELETE.
Selections contain at most 100 root records. The server derives dependencies
from the actual database foreign keys. Cascade and restricted dependent rows
are included in permanent deletion. Nullable SET NULL relationships retain the
related records while clearing their reference, with separate counts and wording
in the confirmation. Shared lookup/role/status tables and audit records cannot
be selected for deletion. Unknown protected dependencies fail closed. System
logs survive user deletion with their nullable actor reference cleared.

For example, deleting a course includes its offerings, schedules, memberships,
sessions and cascading attendance/occupancy/evidence. Deleting a schedule retains
sessions whose foreign key uses SET NULL and clears that schedule reference.
Deleting an instructor includes offerings and sessions that otherwise restrict
account deletion. Deleting a section retains the records linked through SET NULL.
Every preview lists the actual affected counts for that particular selection.

Self-deletion and removal of the last active administrator are blocked. Another
administrator account can be permanently deleted by an authorized administrator.
Affected open attendance sessions must be closed first. A selection affecting
more than 5,000 records is rejected for a smaller reviewed selection. A password
and typed confirmation are also required for one-record permanent deletions.

The full graph and row state are rechecked under transaction locks, and the
existing confirmation digest binds the actor, type, IDs and impact. Successful
audit records include all confirmed deletion and retained-reference counts.
An audit failure rolls back every database mutation. Files are checked after
commit against remaining references and cleaned only from known evidence/face/
report directories on the existing local storage disk. Shared files remain.
Unrecognized paths and failed cleanup produce credential-free operator warnings.
Cloud and laboratory databases retain their existing independent boundaries.
Hybrid event receipts remain available for duplicate/replay protection.

## Server enforcement and audit

An authenticated POST preview resolves an allowlisted local route without
executing it. It calculates counts through the actual relationships and returns
an encrypted five-minute token bound to the actor, route, selected IDs, intended
state, record state and linked counts. The mutation recalculates this impact
under transaction locks. Changed impact or expired confirmation requires review
again. No password or biometric payload is sent to the preview endpoint.

The destructive request performs fresh authorization and password verification.
Five attempts per minute are counted outside the mutation transaction so database
cache attempts survive rollback. Successful actions clear the attempt counter.
Passwords and confirmation fields are excluded from flashed input. Audit records
contain actor, route/action, entity IDs, timestamp, affected count and linked
count/effect summaries. Audit creation shares the mutation transaction. Audit
failure rolls back the mutation. Existing generic audit middleware skips a second
entry when the guard already recorded the action.

User deactivation preserves the existing middleware that signs out inactive
accounts on their next protected request. Existing role-scoped account endpoints
also reject self-targeting and administrator targets, protecting the last active
administrator. New sessions cannot be created or opened for archived offerings, and both enrollment routes require reactivation before adding students. Active instructor schedules exclude archived offerings.

## Retention and files

The two existing scheduled evidence expiry jobs still use their configured
retention dates. Each expiry now locks and rechecks the row, records a system
retention audit, and removes the file after database commit. Facial replacement
also defers old reference-file removal until commit. Database rollback therefore
keeps files for preserved records. A filesystem failure after commit may leave an
orphaned expired file requiring operator cleanup. This change adds no durable file
cleanup queue. Parent verification and occupancy log records survive evidence
expiry. Active reference images, raw templates and secrets are omitted from the
audit metadata.

## Setup and verification boundaries

No migration or new environment variable is required. Build assets through the
existing npm build command. Tests use in-memory SQLite and synthetic users. UI
checks intercept every request and never operate on a live database. Actual
MySQL concurrent-writer behavior and deployed Render acceptance require a later
controlled deployment check. Production databases, local .env and XAMPP were not
modified. Publication and deployment are performed only through a separately authorized release.

## Recorded verification

The full isolated Laravel suite passed 527 tests with 8904 assertions. After the
last schedule-availability and policy refinements, the relevant final regression
run passed 65 tests with 957 assertions. The JavaScript suite passed 102 tests,
and all 10 deployment-script checks passed. Pint, PHP/JavaScript syntax checks,
route registration and diff whitespace validation passed. The production Vite
build passed with its existing camera/ML chunk-size warning. Responsive dialog
fixtures cover 24 combinations across 1440, 768 and 390px in light/dark themes,
including the real account More menu, bulk selections and enrollment actions.
No application or production database was used for the tests.

The permanent-deletion extension has focused regression coverage for current-password
and typed DELETE enforcement, direct endpoint rejection, authorization, selected
bulk records, changed impact, archive listing, instructor/room/course dependencies,
nullable references, audit rollback, file cleanup after commit and shared files.
No database migration or new environment variable is required for the extension.

Permanent-deletion release checks passed a full isolated suite of 543 tests /
9208 assertions, followed by a final 38-test safeguard regression run / 583
assertions after the overlapping-reference preview correction. JavaScript 102,
deployment checks 10, production Vite build, Pint and diff checks passed. The
permanent-delete dialog passed 6 desktop/tablet/mobile light/dark states with
intercepted requests, including password clearing, cancellation and inline errors.
Actual commit callback tests verified fake-filesystem cleanup and shared files.
Live MySQL concurrent writers remain outside these automated SQLite checks.
## Separate Archive lifecycle (November 2026)

This revision supersedes the earlier inactive-as-archive and permanent typed-word
behavior described above:

- Activate/Deactivate changes availability only. It never archives a record.
- Delete moves selected records and the previewed dependent records into Archive.
  It requires typing `DELETE`, without an administrator password.
- Records & Archive lists current records separately from Archive. Permanent
  deletion is rejected unless the affected records are already archived. It
  requires the acting administrator's current password, without another typed word.
- Restore restores the archive group and its previous availability. It rejects
  archived-parent and active schedule conflicts. Archived records cannot be edited
  or reused until restored. Existing self/last-administrator and active-session
  protections, impact confirmation, transaction and audit requirements remain.

### Controlled schema setup

The additive migration
`2026_11_07_140000_create_record_archives_table.php` stores archive markers, group,
previous availability, actor and timestamp. It does not copy student data or
biometric material, and does not classify existing inactive records as archived.
No existing data is deleted or migrated by it. No new environment variables.

Do not run it automatically at container startup. Obtain explicit database
migration approval and use the existing controlled deployment procedure against
the verified intended database. Until the table exists, Archive actions fail
closed with a setup-pending message; availability operations remain available.
This change has not run migrations against XAMPP or Aiven.

### Approved Aiven setup verification (2026-11-07)

After explicit approval, the single archive migration was applied through the
existing DBeaver Aiven connection to `verifacex_pilot`, using the equivalent
CREATE TABLE definition and registering only this migration in Laravel's
migration ledger. The cloud target and encrypted TLS session were checked first.
The table and ledger entry were absent before setup; afterward the table was
queryable, empty, and the migration had exactly one ledger entry. The user count
was unchanged. No users, academic records or existing application rows were
archived, deleted or updated. Local XAMPP and its environment were not changed.
No general pending-migration command or automatic startup migration was added.

### Archived academic replacement keys

Archive-aware offering and schedule checks exclude explicit archive markers,
including inconsistent legacy active statuses. Migration
2026_11_07_160000_scope_academic_uniqueness_to_current_records adds nullable
archive_unique keys (1=current, NULL=archived) and replaces existing composite
unique indexes while preserving current-record duplicate protection. It backfills
archived rows and restore metadata without deleting records. Restore rejects a
current replacement offering or overlapping schedule. Rollback refuses duplicate
historical keys before changing schema. Run only this migration through the
approved controlled database procedure; it is not automatic at startup.

Validation: full SQLite suite 560 tests / 9474 assertions; focused final migration
and lifecycle checks 31 / 482; JavaScript 102, deployment checks 10, Vite build,
Pint and diff checks passed. Live Aiven execution remains pending: automatic
approval review blocked ambiguous SQL-editor navigation. No XAMPP or Aiven schema
or record changes were made for this revision.
