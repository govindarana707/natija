# B01.4.4 - Marks and Grading Foundation

Authority: [schema](19-DATABASE-SCHEMA-AND-RELATIONSHIP-DESIGN.md),
[integrity contracts](20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md), and
[B01.4.3 implementation](23-EXAMINATION-FOUNDATION.md).

## Group 1 - Grading bands

000800 adds grading_bands, its model and the existing GradingPolicy.bands relation.
The existing 000450 grading_policies table/model is reused, never recreated.
Approved DECIMAL types, boundaries, Boolean flags, top-inclusive rule, points,
unique lower bounds/codes per policy and restrictive policy FK are implemented.
A dictionary-consistency CHECK pairs the NG grade code and is_ng flag, preventing
an NG code from carrying a numeric grade point via an inconsistent flag.

Referenced policy band sets cannot be inserted into, updated or deleted. Policy
activation, interval overlap/gap/coverage validation and permitted code vocabulary
remain serialized service checks. Fixtures use synthetic boundaries and a TEST
code only to exercise constraints; no official grading bands or policy are seeded.

All groups preserve InnoDB, utf8mb4, UTC DATETIME(6), isolated test database ownership,
empty-only rollback guards and the existing-account backfill gate. Publication FK
remains deferred with its existing NULL-only pointer guard. No live migration.

Group 1 verification: 3 isolated MySQL tests / 75 assertions passed; Pint, syntax
and diff checks passed. Empty rollback/reapplication and populated guards tested.

## Group 2 - Draft marks scopes and entries

000900 adds marks_batches and marks_entries with fixed DECIMAL(8,2), Boolean absence
flags, the approved unique/composite keys and restrictive author/assignment/scope
FKs. A NULL value plus absent=false means missing; numeric zero is present; absent
requires NULL. No mark defaults to zero. One current entry exists per participant
subject, independent of assignment/reassignment. Models preserve decimal strings,
nullable fields and original/last-editor relationships.

A narrow trigger freezes entry identity/scope and original author/assignment/time;
a subsequent editor may change mutable draft values only through later authorized
services. Cross-table maxima and component applicability cannot be inferred by a
same-row CHECK. Excess fractional scale must be rejected before MySQL conversion;
DECIMAL itself rounds it. Optimistic revisions, teacher scope/effective interval,
admin correction reasons/audits and status locking remain service gates.

The NULL-only ck_marks_batches_submission_pending guard prevents orphan current
pointers until 001000 installs the exact scoped FK, atomically replacing that guard.
No marks-entry, allocation or submission service is implemented here.

Group 2 verification: 3 isolated MySQL tests / 109 assertions passed; Pint, syntax
and diff checks passed. Includes scope mismatches, precision/absence, original
authorship, empty rollback/reapplication and populated rollback rejection.
