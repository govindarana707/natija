# B01.4.3 - Examination Foundation

Authority: [schema](19-DATABASE-SCHEMA-AND-RELATIONSHIP-DESIGN.md) and
[integrity contracts](20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md).

## Owner-approved prerequisite and dependency order

Owner explicitly approved adding the missing grading_policies table/model as a
separate prerequisite commit. Migration 000450 implements its approved dictionary,
UQ, FK, two CHECKs, status index, JSON contract and UTC microsecond timestamps.
No policy values, grading bands, activation service or grading calculations are
seeded/implemented. Synthetic JSON in tests is not an academic grading policy.

Implementation order after B01.4.2:

1. 000450: grading_policies (implemented here; do not recreate in B01.4.4).
2. Examination types/headers, followed by exam classes/configuration/schedules.
3. Historical participants, permanent symbols and subject applicability.
4. Later grading_bands/services extend this existing prerequisite. B01.4.4 must
   inspect the applied ledger/model first, and retain policy revision immutability
   and approval validation gates. No grading_bands table/model is added here.
5. Add exam_classes.current_publication_id composite FK only after publications
   exists, as explicitly required by docs 19/20. Its pointer is not public access.

All migrations/tests use the existing InnoDB/utf8mb4/UTC patterns. Tests create and
clean only owned loopback MySQL schemas. Existing-account backfill gate, frontend
freeze and unrelated files remain unchanged; no development migrations are run.

Prerequisite verification: 2 isolated MySQL tests / 40 assertions passed; Pint,
syntax and diff checks passed. No grading bands or live data writes.

## Examination scopes

000500 adds exam_types, examinations and exam_classes, with typed/cast models and
session/type/class/policy relationships. Codes are globally unique EXM###### with
nonzero suffix; normalized names are unique per session. Composite keys align all
participating classes with the same session and examination. No code allocator.

The symbol-year update guard preserves the year/lock once explicitly locked; the
later first-symbol transaction must set that lock for either allocation mode.
Referenced policy content/approval metadata cannot be changed; status lifecycle
validation and grading-band completeness remain future services.

Two explicit CHECKs cover already-approved dictionary/dependency requirements:
ck_exam_classes_confirmation_pair enforces the paired nullable actor/time, and
ck_exam_classes_publication_pending temporarily requires a NULL publication pointer.
The future publication migration must replace the latter atomically with the exact
fk_exam_classes_5 composite FK. It must not leave an unconstrained pointer or clear
an existing valid publication on ordinary source changes. No Publication model or
publishing behavior is implemented.

Scope verification: 3 isolated MySQL tests / 106 assertions in the final suite; Pint, syntax and
diff checks passed. Rollback refuses populated examination tables before DDL.

## Subject configuration and schedules

000600 adds exam_subjects and exam_schedules. Applicable components have positive
maxima and paired pass values in [0,max]; absent components use NULL/NULL. At least
one component is required. STORED NOT NULL full_marks is derived by MySQL and
cannot be independently written. Decimal casts preserve exact configured values;
no result processing or grading formula is implemented.

Snapshots remain independent of later master edits. Composite FKs align the
curriculum and exam class; one schedule belongs to each exam subject, with a
strictly positive interval, revision and optional location. UTC starts/ends are
the sole stored schedule dates. Asia/Kathmandu endpoint containment within the
parent examination and participant conflict checks across exams need serialized
service validation. Configuration/snapshot locking after marks entry, revision
invalidation and rescheduling authorization remain deferred.

Configuration verification: 3 isolated MySQL tests / 110 assertions passed; Pint,
syntax and diff checks passed. Empty rollback/reapplication and populated guards
were tested. Snapshot fixtures are synthetic, not official grading rules.

## Roster, symbols and subject applicability

000700 adds exam_participants, participant_symbols and participant_subjects with
forward/inverse model relationships, JSON identity snapshots, decimal/date/boolean
casts and read-only-by-default mass assignment for official roster/reservations.
One examination/permanent-student UQ survives placement transfers and exclusions.
Composite FKs retain the original class, cohort, enrollment and permanent student.
Identity corrections do not silently update the stored roster identity snapshot.
A named roll-snapshot CHECK implements the dictionary's approved canonical nullable
1-9999 roll format; it does not make a roll mandatory for roster confirmation.

Global symbol uniqueness includes all retired rows. A stored guard permits one
current symbol per participant and many retired rows. Triggers preserve identity,
allocation metadata and retired correction history, reject deletion/reactivation,
and require a correction reason for current-to-retired transitions. No symbols
are generated by an application service; tests only insert synthetic fixtures.
Automatic shape/year/suffix and manual uppercase ASCII formats are checked in SQL.

Compulsory rows may have NULL choice; optional rows can reference historical choice
evidence. Composite FKs align participant/class/cohort/configuration, and explicit
exclusions require a reason. Choice FK existence alone does not prove ownership.

## Deferred service invariants and implementation progress

- Validate optional choice enrollment/subject offering, effective dates and kind;
  materialize complete compulsory/selected optional applicability at confirmation.
  Reject unrelated choices, stale rosters and incomplete configuration.
- Confirm roster with authorized actor/time; preserve original enrollment even
  after transfer. Controlled corrections require audit/authorization, optimistic
  revisions and source invalidation rather than silent retargeting.
- Validate schedule local AD endpoints in Asia/Kathmandu within examination dates,
  and serialize participant overlap detection across all examinations.
- Enforce exam-wide configuration locks after first marks entry, including subject
  snapshots, weights, dates and applicability. No marking/workflow service exists.
- Symbol allocation must check confirmed roster and permitted pre-publication state,
  serialize annual counters/unique reservations, set the first-symbol year lock
  for either mode and atomically retire/replace with an audit reason. Validate the
  automatic counter year against the parent exam's confirmed BS year. Do not clear
  or change a locked year, including after correction.
- Preserve referenced policy/band revisions; approval, complete policy/band validation
  and lifecycle transitions remain deferred. B01.4.4 adds bands/services around the
  existing grading_policies migration/model, never a duplicate table.
- Publication FK replacement is a later dependency task; the temporary NULL pointer
  guard must remain until its scoped FK is installed. No publication/result logic.

No frontend, authentication, controllers, allocation, promotion or marks-entry
services are implemented. No grading thresholds or unresolved academic rules are
invented. Populated rollback guards reject before DDL; MySQL multi-statement DDL
is not transactional and requires separately approved backup/maintenance planning
outside disposable tests. Stop after B01.4.3.

## Final verification and completion

- Implemented all eight requested examination tables/models plus the explicitly
  approved grading_policies prerequisite: nine new tables/models, 25 domain tables
  total; seven Laravel infrastructure tables plus migration ledger make 33 physical
  tables in the complete isolated test schema. No grading_bands or publications.
- Added 19 UQs, 18 FKs, 26 CHECKs and four triggers; all installed academic FKs use
  UPDATE/DELETE RESTRICT. Three CHECKs supplement the named matrix using approved
  dictionary/dependency invariants: confirmation pairing, canonical nullable roll
  snapshot, and temporary NULL publication pointer. The final publication FK is
  deferred exactly as documented; no unconstrained non-NULL pointer is permitted.
- Complete schema metadata: 45 named domain UQs, 42 FKs, 68 CHECKs, six triggers;
  STORED full marks/current-symbol guards, InnoDB/utf8mb4, UTC DATETIME(6), standard
  composite FK targets and reverse dependency rollback/reapplication verified.
- Focused prerequisite/configuration suites passed (2/40 and 3/110 respectively).
  Final scope cases passed 3/106; final roster cases passed 5/275. Immutable text
  comparisons are byte-exact, including case-only policy/correction changes.
- `NATIJA_MYSQL_TESTS=1 php artisan test --compact`: **83 passed / 1,558 assertions**,
  no skips. Includes 33 isolated MySQL cases and the 50 existing Laravel regressions.
- `php vendor/bin/pint --test`: passed. PHP syntax/strict UTF-8: **43 files passed**.
  Constraint names/counts and dictionary supplements, documentation links,
  `git diff --check` and staged whitespace checks passed.
- Successful test runs left no owned test schemas. No development/production
  migrations, seeding, frontend changes, browser/visual checks or deployment.
  Existing account backfill gate, prior migration/test contracts and unrelated
  working-tree changes preserved. Git commits/pushes only as owner authorized.

**B01.4.3 complete.** B01.4.4 must reuse grading_policies (000450), its model,
referenced-content guard and exam class FK. Do not create a duplicate prerequisite;
grading bands/logic and all deferred service gates require the next authorized task.
