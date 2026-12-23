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

## Group 3 - Versioned submissions and immutable rows

001000 creates marks_submissions and submitted_marks before replacing the temporary
batch-pointer guard with fk_marks_batches_3 in one ALTER. Its exact child scope is
(current_submission_id,id) -> marks_submissions(id,batch_id). The target has an
explicit UQ; a submission from another batch cannot become current. Empty rollback
restores the NULL-only guard in the same ALTER, removes the generated FK index and
then drops children before parents. Populated history refuses rollback before DDL.

Submissions have unique batch/submission_no and batch/draft_revision identities,
positive versions and reviewed metadata constraints. A supplementary paired-null
CHECK implements the dictionary's reviewer/time requirement. The DB history guard
permits one Submitted-to-Returned/Verified review metadata transition, freezes
source identity/actor/time and prevents further reviews/deletion. This structural
guard is not authorization or an implemented review workflow.

Snapshot rows reject UPDATE/DELETE, retain original author and last editor, use the
same fixed precision/absence rules, and are aligned to the exact submission and
entry/participant-subject/batch. Corrections create a new version; current drafts
never overwrite the prior relational values. No current submission is auto-selected,
no source values are auto-copied and no marks are submitted by application code.

## Deferred invariants and acceptance limits

- Lock batch, scope, roster, configuration, assignments and policy in the approved
  order. Validate applicable components, maximum marks, completeness and canonical
  <=2-decimal input before persistence. Missing is never silently zero/absence.
- Teachers require current account, assignment, roster/effective-interval and exam
  permission checks; exceptional admin corrections require reason/audit. FKs prove
  IDs and structural scopes, not roles, assignment ownership or permission.
- Atomically snapshot all applicable rows from the exact locked draft, verify
  original-author/editor copying, advance the submission counter, update the current
  pointer and matching batch state, and lock editing until a permitted correction.
  Row immutability does not establish complete snapshot membership or prevent a
  privileged direct INSERT from appending a row; service/DB privileges must seal
  collection assembly. Verified snapshots, not mutable drafts, feed later results.
- Review only the current source revision with authorized actor/reason and audit;
  never overwrite an old reviewed row. Reject stale/duplicate requests under locks.
- Grade bands require serialized overlap/gap/coverage and permitted-code checks
  before activation/pinning. Cross-row policy validation and policy/band immutable
  revision selection remain future services; no official scale is seeded here.
- No marks services, grading/GPA/result algorithms, XLSX, controllers or frontend
  integration are implemented. No development or production migrations or seeds.

The existing publication guard/FK deferral, original account backfill gate,
frontend freeze and unrelated working-tree files remain unchanged.
Stop after B01.4.4; later implementation needs owner authorization.

## Final verification and completion

Five new tables/models: GradingBand, MarksBatch, MarksEntry, MarksSubmission and
SubmittedMark. Existing GradingPolicy is reused with its bands relationship.
Migration order: 000800 bands; 000900 batches/entries with temporary NULL pointer
guard; 001000 submissions/snapshots and the scoped current-submission FK last.
No earlier migration, backfill gate or deferred publication FK was rewritten.

This increment adds 12 UQs, 16 FKs, 25 final CHECKs and eight narrow history guards.
A temporary CHECK exists only before/after the submission migration. The two final
matrix supplements enforce already-required NG code/flag and reviewer/time pairing.
Full schema: 30 domain tables, seven Laravel infrastructure tables and migration
ledger = 38 physical tables; 57 named domain UQs, 58 restrictive FKs, 93 CHECKs and
14 triggers. All were verified on isolated MySQL with standard FK targets enabled.

Verification on local MySQL 8.4.3 / InnoDB, PHP 8.3.30, Laravel 12.77.0:

- Focused bands: **3 passed / 75 assertions**; drafts: **3 passed / 109 assertions**.
  Submission metadata/history/snapshot cases passed; the final revision/scope
  recheck passed **1 test / 40 assertions** before the full regression run.
- `NATIJA_MYSQL_TESTS=1 php artisan test --compact`: **93 passed / 1,952 assertions**,
  no skips, including all **43 isolated MySQL cases** and 50 existing Laravel cases.
- Covers empty rollback/reapplication, populated guards, exact current-pointer FK,
  duplicate batch/entry/submission versions, wrong existing scopes, precision,
  missing/zero/absence, NG/band boundaries, immutable snapshots, one-time review
  metadata and retained original authorship across correction versions.
- `php vendor/bin/pint --test`: passed. Syntax and strict UTF-8: **55 PHP files**.
  Constraint names/counts, documented supplements, documentation links and
  unstaged/staged diff checks passed.
- Successful tests leave no owned test schemas. No development/production writes,
  seeds, browser/visual checks, dependencies, controllers or frontend changes.
  No deployment; only the authorized Git commits/pushes. Unrelated changes remain.

**B01.4.4 complete.** Service-level invariants listed above remain deferred; do not
interpret SQL structure or mock test assembly as an operational marks/grading flow.
Stop here; the next increment requires owner authorization.
