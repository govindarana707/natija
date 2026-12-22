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

Scope verification: 3 isolated MySQL tests / 104 assertions; Pint, syntax and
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
