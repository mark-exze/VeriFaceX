# Verification Activity stage classification

The lookup table stores Barcode and Face factors, not a combined verification type.
BarcodeAttendanceService records `face_not_enrolled` as a rejected Barcode event:
the student was identified but processing stopped before facial matching. Accepted
barcode identification that requests a pending face token is not itself persisted
as completed attendance. MultiFactorAttendanceService writes separate Barcode and
Face records when finalizing; failures after barcode identification can also produce
both records. Rejected retries may reference existing attendance without completing
another verification. Off-schedule face acceptance does not create attendance.

The Administrator page previously rendered only the raw lookup label and reason.
It now shows stage, result and failure reason separately. Enrollment blockers say
“Face enrollment required” and “Facial matching not performed.” Stage details retain
the raw recorded factor, event ID and a plain explanation without exposing metadata.

Multi-Verification is shown on an accepted Face event only when its attendance ID
resolves to actual multi-verification attendance for the same student/session and an
accepted Barcode event corroborates the identical attendance ID/student/session.
Barcode rows remain Barcode. Face-only acceptance remains Facial Recognition.
Missing, inconsistent or rejected evidence never establishes completion. The
cross-factor lookup is independent of filtering/pagination, uses a bounded page of
attendance IDs, and does not guess correlations from nearby timestamps.

Every original event remains a separate row. Seconds and a verification-ID tie-breaker
preserve readable deterministic chronology. Existing stored records, logging behavior,
attendance algorithms, evidence authorization, permissions, schema and privacy rules
remain unchanged. No database migration, production/local data edit or real scan used.

Validation: focused activity/barcode/presentation suite 80 tests / 2,253 assertions;
final activity fixture 5 / 79; JavaScript 102; deployment 10; production Vite build
(existing ML bundle warning). Edge synthetic eight-event fixture passed three widths
in both themes with no script errors or page overflow. No real scans or biometrics.
Final activity/facial-service rerun: 15 tests / 214 assertions passed. Pint and diff
whitespace checks passed. Full-suite result is recorded below after completion.
Full isolated Laravel suite: 500 tests / 8,479 assertions passed. Physical cameras
and production data were not used; live Render/Aiven acceptance remains unverified.
