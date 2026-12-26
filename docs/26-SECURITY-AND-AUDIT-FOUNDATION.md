# B01.4.6 - Security and Audit Foundation

Authority: [schema](19-DATABASE-SCHEMA-AND-RELATIONSHIP-DESIGN.md),
[integrity contracts](20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md) and
[results/publication foundation](25-RESULTS-AND-PUBLICATION-FOUNDATION.md).

## Group 1 - Lookup index, access grants and session prerequisite

001400 implements result_lookup_keys and result_access_grants, their approved
BINARY(32) digest fields, version/uniqueness constraints, references, indexes and
exact 15-minute lifetime/revision CHECKs. No HMAC or token generation is implemented;
non-UTF-8 synthetic byte fixtures verify storage and hidden model serialization.

The grant FK requires the approved sessions.id binary collation. This migration
also completes the previously missing nullable sessions.auth_version and
fk_sessions_1 (user DELETE CASCADE / UPDATE RESTRICT). It preserves the framework
handler/rows/indexes, rejects orphan users or unexpected prior collation before DDL,
and does not authenticate/invalidate anyone. An Eloquent Session relation model is
added only for read access; session IDs/payload/IP/user agent are hidden. Laravel
continues to manage sessions; future middleware handles authenticated epochs.

Rollback rejects populated security tables, non-NULL session epochs or IDs that
would collide under the original starter collation before changing any schema.
No legacy session row is silently deleted or backfilled. Only ephemeral session /
grant cleanup cascades; publication, result and student references are restrictive.

Digest fields are hidden, not encrypted/access-controlled by Eloquent. Publication /
result / student association and current pointer/identity epochs require service
joins; approved FKs here are individual references, not an invented composite key.

Group 1 focused verification: 3 MySQL tests / 112 assertions passed. The existing
internal comparability digest is also hidden from StudentResult serialization.
Pint, affected syntax and diff checks passed; no live session rows were changed.

## Group 2 - Import metadata and cancellation

001500 adds marks_imports, its model and batch/actor relationships. Size/row limits,
status/application/cancellation timestamps and bounded 24-hour cleanup metadata
are checked in SQL. Dictionary supplements require positive expected revisions and
paired cancellation actor/time. Request identity, file checksum and source metadata
cannot be retargeted; Applied/Cancelled are terminal and prior actor/time evidence
is retained. Cleanup bookkeeping remains possible without undoing terminal state.
No trigger writes marks, parses files or applies an import.

File checksum and private artifact paths are hidden from serialization. No file is
created, uploaded or removed by this foundation. Actual safe-path handling,
permission/assignment checks, source-revision equality, XLSX validation, complete
preview, transactional apply and the 24-hour deletion job remain future services.

Group 2 focused verification: 2 MySQL tests / 98 assertions passed; Pint, syntax
and diff checks passed. Empty rollback/reapplication and populated history guards
were tested; cancellation left stored marks unchanged.

## Group 3 - Academic audit and complete inventory

001600 adds audit_events with the approved actor/action/entity/correlation/time and
JSON metadata fields, restrictive actor FK and lookup indexes. Staff requires a
valid actor; identified System events may omit it. Entity references intentionally
remain logical IDs, not an invented polymorphic FK or dynamic model relationship.
SQL UPDATE/DELETE guards back append-only storage, while authorized emission,
operation-specific reasons, controlled vocabularies, redaction and least-privilege
DB permissions remain future service/operational work. Before/after JSON is hidden
from generic model serialization; that does not validate or sanitize its contents.

## Deferred services and boundaries

- Generate canonical framed HMAC-SHA256 with established libraries, current corrected
  DOB and accepted key versions; secrets stay outside SQL. No cryptographic service,
  custom hash implementation, candidate validation or O(1) database claim is added.
- Stage/verify rotation coverage for every current publication/result and identity
  revision before switching accepted versions; atomically rekey on publication or
  identity changes. Index rows are replaceable, not immutable academic history.
- Validate grant token AND session, exact current publication/result/student joins,
  expiry/revocation, live identity revision and class epoch on every protected read.
  Bind random raw token only in session; never URLs/logs. Session auth-version
  middleware and account invalidation remain deferred. Expired grants need cleanup.
- Imports require role/assignment/exam-state checks, current revision comparison,
  strict template/student-ID matching, duplicate/unknown/out-of-scope/missing row
  checks, marks/components validation and bounded XLSX/formula/macro/archive handling.
  Parse/preview and transactional apply are unimplemented. Cancellation never undoes
  Applied marks and must be audited with timely private artifact removal.
- Enforce safe private paths, sanitized source names, minimal reports/outcomes,
  removal by delete_after (within 24h), path clearing and retention/backup policy.
  Timestamps alone do not run a cleanup job or delete a file.
- Audit emission must be atomic with each authorized academic change, attribute
  staff/system actions correctly, redact credentials/tokens/lookup tuples/unneeded
  DOB, and preserve append-only history under reviewed backup/restore privileges.

No authentication, lookup, grant-validation, import-parser, PDF, controller or
frontend integration is implemented. Existing data/foreground design/backfill gate
and unrelated working-tree changes are preserved. Stop after B01.4.6.

## Final inventory reconciliation (docs 19 and 20)

The owned MySQL schema contains all **45 approved tables and 499 columns**;
Laravel's migration ledger is a separate 46th physical table. All approved column
names/types/nullability and explicit collations match. All **83 FKs** match their
ordered child/parent columns and referential actions exactly, including the two
approved ephemeral CASCADE paths and the previously completed publication FK.
All **72 logical UQs** and **114 named baseline CHECKs** are present/enforced.

Reported deviations are retained explicitly, not silently applied to docs 19/20:

1. The starter's `failed_jobs_uuid_unique(uuid)` remains unchanged, as doc 19's
   infrastructure-preservation contract requires. Doc 20 instead names that same
   logical key `uq_failed_jobs_1`. This is a constraint-name discrepancy, not a
   missing uniqueness guarantee. Owner/documentation resolution is deferred.
2. The implementation has **124 CHECKs**, ten more than the named final matrix.
   These implement previously documented dictionary/dependency rules:
   ck_audit_events_staff_actor; ck_exam_classes_confirmation_pair;
   ck_exam_participants_roll_snapshot; ck_grading_bands_ng_code;
   ck_marks_imports_cancel_actor_pair; ck_marks_imports_versions;
   ck_marks_submissions_review_pair; ck_result_runs_verification_actor;
   ck_result_runs_verified_source; ck_student_results_unfinished_gpa.
   Temporary pointer guards are absent after their completed FK migrations.
3. The approved sessions extension was absent before this increment. 001400 now
   supplies its binary ID, auth_version and fk_sessions_1 prerequisite without
   editing old migrations, changing the framework handler or backfilling accounts.

The reconciliation checks declared logical index coverage (including covering
PK/UQ/FK prefixes), not identical names for incidental InnoDB supporting indexes.
It checks CHECK presence/enforcement plus focused behavior, not a general SQL
predicate-equivalence proof. Cross-row services remain explicitly deferred above.
The original 45-table/499-column/72-UQ/83-FK/114-CHECK design is not rewritten.

## Final verification and completion

Implemented the four requested tables/models: ResultLookupKey, ResultAccessGrant,
MarksImport and AuditEvent. Added the minimal Session relation model for the
existing framework table, not a new session handler or authentication service.
Migration order: 001400 session prerequisite + keys/grants; 001500 imports;
001600 audit. No earlier migration/backfill gate was rewritten.

This increment adds four logical UQs, eleven FKs (including fk_sessions_1), eleven
CHECKs (three dictionary supplements) and three history guards. Complete inventory:
45 contract tables / 499 columns, plus the migration ledger = 46 physical tables;
72 logical UQs, 83 FKs, 124 enforced CHECKs and 28 triggers. The exact deviations
from docs 19/20 are recorded above, without changing those approved documents.

Verification on MySQL 8.4.3 / InnoDB, PHP 8.3.30 and Laravel 12.77.0:

- Focused access: 3 cases; imports: **2 passed / 98 assertions**; audit/inventory:
  3 cases. The enhanced isolated inventory recheck passed **1 / 234 assertions**.
- `NATIJA_MYSQL_TESTS=1 php artisan test --compact`: **108 passed / 2,820 assertions**,
  no skips. Includes all **58 isolated MySQL cases** and 50 Laravel regression cases.
- Covers empty/reverse rollback and reapplication; populated/session-epoch/case/
  orphan guards; exact binary storage and hidden serialization; lookup versions,
  uniqueness, session binding and exact grant lifetime; allowed ephemeral cascades;
  import limits/revisions/lifecycle/cancellation without marks changes; audit actor,
  JSON/reference/append-only constraints; complete dictionary and FK/UQ/index audit.
- `php vendor/bin/pint --test`: passed. Syntax and strict UTF-8: **78 PHP files**.
  New constraint names/counts and dictionary supplements, documentation links and
  unstaged/staged diff checks passed. No column or missing-index discrepancies.
- Successful runs leave no owned test schemas. No development/production migrations,
  seeds, uploads, parsing, browser/visual checks, dependencies or deployment. Only
  owner-authorized Git commits/pushes; frontend freeze and unrelated changes retained.

No implementation blocker remains for this increment. The framework unique-index
name discrepancy and ten supplemental CHECKs require explicit owner/documentation
alignment if exact final-matrix naming/counts are to be standardized. Do not rename
or weaken them silently. Runtime security, cryptographic/import services, middleware,
cleanup/audit emission and operational privileges remain deferred as listed above.
**Stop after B01.4.6.**
