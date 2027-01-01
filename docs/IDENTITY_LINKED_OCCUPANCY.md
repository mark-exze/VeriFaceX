# Entry-first identity-linked occupancy (opt-in review workflow)

This feature supports Camera B at the classroom doorway and Camera A at the instructor desk.

## Behavior
1. Camera B records an IN or OUT crossing immediately. Physical occupancy remains independent of attendance.
2. Camera A independently verifies barcode and face and records the existing attendance record.
3. The presence API lists pending crossing events, verified students, and nearby-in-time suggestions. When existing Camera B face evidence recognized an enrolled user, the candidate shows a face-consistency or face-conflict hint. These hints do not authenticate a person or silently create an identity link.
4. An authorized instructor compares observations and explicitly confirms an association. No automatic student identity is inferred from order, local tracking IDs, or timestamps.
5. The student list reports **confirmed inside**, **confirmed outside**, or **unresolved**. Confirmed means instructor-attested association, not model-proven identity.
6. An OUT association requires a previously confirmed IN for that student; a second IN requires a confirmed OUT. Attendance is never deleted or altered on exit.

## Limitations and acceptance
- The current Camera B person counter does **not** perform reliable cross-camera person re-identification. The instructor must observe or obtain sufficient independent identity evidence before confirming a match.
- Simultaneous people can enter in a different order than they scan. The interface never silently links them by FIFO.
- Candidates marked "nearby scan" only indicate temporal compatibility. The configured windows do not change attendance validity or enforce identity.
- Pending events with no session association are counted but cannot be linked to an attendance session.
- A face match at Camera A remains subject to the separate liveness/security limits of the existing system.
- Confirmation requires a valid present/late attendance record and accepted Face verification in the same session. Only the session's instructor or an administrator can confirm; session must be open.
- Per-student state is a subset of fully instructor-confirmed events. Unresolved doorway crossings cannot reliably tell which previously confirmed student left; the roster must not be interpreted as an exhaustive or certain physical headcount.
- Camera B counts and pre-existing reports are unchanged.
- Only IDs, cross-references, reviewer and timestamps are added; no extra raw images, person embeddings, or cross-camera tracking profiles are retained in this feature.
- New schema requires a backup and an approved migration in each environment. No production migrations are executed by the GitHub branch.

## Validation required
- PHPUnit with SQLite (session ownership, capture-before-scan, scan-before-entry, duplicate crossing, repeated entry, exit/re-entry, ambiguous simultaneous crossings).
- Verify schema and permissions on MySQL with a development database.
- Real physical camera test in doorway/desk layout under both scan orders and group crossings.
- Review the existing Camera A anti-spoofing security model independently; client-provided liveness cannot alone authenticate a live human.
