# B01.4.5 - Results and Publication Foundation

Authority: [schema](19-DATABASE-SCHEMA-AND-RELATIONSHIP-DESIGN.md),
[integrity contracts](20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md), and
[marks foundation](24-MARKS-AND-GRADING-FOUNDATION.md).

## Group 1 - Result runs

001100 stores result run revisions, global idempotency keys, source/configuration/
roster/policy references and JSON school/policy/input manifests. Approved UQs
prevent duplicate class revisions, equivalent source/policy/calculation identities
and duplicate request keys. Failed retries retain the same identity, not new rows.
No processing or retry service is implemented.

Same-row supplements enforce the dictionary's all-null/all-present verification
actor metadata and equality of the reviewed source to this run's source. SQL cannot
establish equality to a later live class source or a valid/current verified input
manifest. Revision identities remain stable; Complete content cannot be edited or
deleted; verification metadata can be set once. Separate verification authorization,
audit, freshness checks and complete all-section processing remain service gates.

No calculations, ranking, publication, lookup or PDF services are introduced.
All tests use owned disposable MySQL schemas; no development migrations or seeds.

Group 1 verification: 2 isolated MySQL tests / 81 assertions passed; Pint, syntax
and diff checks passed. Empty rollback/reapplication and populated guard verified.

## Group 2 - Student and subject result revisions

001200 stores exact DECIMAL totals, percentage/GPA display values and four-place
weighted sums; JSON identity/configuration/comparability evidence and BINARY(32)
comparability signatures are persisted, not calculated. One student result per
run/participant and one subject result per student result/applicability are unique.
The merit index is deliberately non-unique: eligible comparable students may share
rank 1 (or any other approved shared competition rank).

Approved CHECKs require complete Pass/NG values, valid totals/ranges, no NG GPA or
NG grade point, complete Pass grade evidence and rank eligibility. A dictionary
supplement prevents an Incomplete/Invalid final GPA. Source snapshots reference
immutable submitted marks and retain the separate threshold-band evidence.
Composite FKs align run/class, participant/class, participant-subject and submitted
mark/applicability IDs. They do not prove the source submission is current/Verified,
that a threshold band belongs to the pinned policy, or that computed values match
that policy: these remain locked service checks.

Child rows can be assembled/edited only while parent runs are Running. Complete
revisions reject INSERT/UPDATE/DELETE; both old and new parent references are
checked to prevent moving rows out of sealed revisions. Failed unsealed staging
may be cleaned in child-first order. The service must validate whole-class counts,
input freshness and all calculations before sealing; SQL state-guard fixtures are
not evidence of implemented processing. No formulas, hashes or ranking algorithm.

Group 2 focused coverage passed for shared ranks, constraints and sealing; the
final isolated subject/scope recheck passed 1 test / 51 assertions. Pint, syntax
and diff checks passed. Invalid-parent testing isolates FK insertion rejection
from the separate restrictive-child guard on existing result rows.

## Group 3 - Publication history and completed deferred FK

001300 adds immutable publication events with one row per result run, scoped
supersession history, actor/time/reason/template references and model relationships.
After creating the declared publication UQ it atomically replaces the NULL-only
class-pointer guard with fk_exam_classes_5:
(current_publication_id,id) -> publications(id,exam_class_id), RESTRICT both ways.
Empty rollback restores the guard before dropping the table and preserves the
original pointer index. Populated history rejects rollback before any DDL.

A narrow INSERT guard requires stored Complete/verified/rank-ready run flags and
an already-existing superseded event; it does not prove actual academic readiness.
This also ensures any publication reference is to a Complete run, so existing
Complete-row guards seal all referenced inputs/outputs. Publication UPDATE/DELETE
are rejected. The class pointer, not existence of an old publication event, remains
the authority. No public lookup or publication service is enabled by these models.

## Deferred service invariants

- Processing: lock all relevant class/source/roster/config/policy and current
  Verified submission revisions in the approved order; validate membership/counts,
  applicability, maxima, source authorship, identity/config revisions and pinned
  policy equality. Direct FKs establish existence/scope, not these live equalities.
- Deterministic Result Processing: approved NG/absence/optional rules, exact totals,
  policy classification, weighted GPA and HALF_UP display remain unimplemented.
  Fixtures are explicit synthetic stored values, never a claimed computation.
- Ranking: generate the versioned canonical academic descriptor and signature,
  compare descriptor equality, group only comparable Pass candidates, and implement
  the actual Merge Sort with exact-ratio ordering and approved shared competition
  ranks. Section/student/marks are excluded from the descriptor. No hashing/sorting
  algorithm is implemented; synthetic BINARY(32) values exercise storage only.
- Sealing: assemble complete all-section student/subject evidence while Running,
  validate it before setting Complete/rank_ready, and avoid any later row append or
  rewrite. Failed unsealed staging cleanup must never touch Complete history.
- Verification: authorized, audited once-only processed-result review must compare
  this run and the current live source. A stored verification does not prove it is
  still current after subsequent source changes; do not rewrite old publications.
- Publication readiness: recheck all counts, verified current sources, completeness,
  comparability/ranks, exam/policy/config state and authorization. Complete NG is
  publishable; Incomplete/Invalid is not. All-NG can be rank-ready without any ranks.
  Stored flags alone, as used by SQL guard tests, do not establish these facts.
- Atomic publish/replace/withdraw: immutable event + scoped current pointer + grant
  epoch + accepted lookup keys + audit and approved backup checkpoint form one
  transaction. A failed replacement leaves the old pointer authoritative; withdrawal
  clears the pointer/keys with reason/audit and retains all historical revisions.
- Public lookup/grants, PDF/template generation, imports, authorization/controllers
  and frontend integration remain deferred. No such endpoints/services are added.

Preserve the existing backfill gate, frontend freeze, grading/marks foundation,
unrelated changes and development data. Stop after B01.4.5.

## Final verification and completion

Implemented ResultRun, StudentResult, SubjectResult and Publication with four
approved tables, indexes, casts and forward/inverse relationships. Completed the
previously deferred fk_exam_classes_5 without rewriting the original examination
migration. Order: 001100 runs; 001200 student/subject rows; 001300 publications and
scoped class pointer last. Empty reverse rollback restores the temporary guard.

Added 10 UQs, 14 FKs (including the deferred FK), 21 CHECKs and 11 history guards.
Removed the prior temporary publication CHECK only when its replacement FK exists.
The three dictionary supplements enforce verification actor pairing, reviewed-run
source equality and no final GPA for unfinished results. Full schema: 34 domain
tables + seven Laravel infrastructure tables + ledger = 42 physical tables;
67 named domain UQs, 72 restrictive FKs, 113 CHECKs and 25 triggers.

Verified locally on MySQL 8.4.3 / InnoDB, PHP 8.3.30 and Laravel 12.77.0:

- Focused runs: **2 passed / 81 assertions**; publication/pointer/history:
  **2 passed / 131 assertions**. Student/subject constraint/shared-rank/sealing
  cases passed, including the focused scope recheck **1 passed / 51 assertions**.
- `NATIJA_MYSQL_TESTS=1 php artisan test --compact`: **100 passed / 2,302 assertions**,
  no skips. Includes all 50 isolated MySQL cases and 50 existing Laravel cases.
- Covers migration/rollback/reapplication, populated guards, duplicate revisions/
  request keys, wrong existing scopes, NG/incomplete/Pass/rank constraints, shared
  ranks, exact storage types, historical snapshots, one-time verification, immutable
  revisions, same-class publication/pointer FKs, failed replacement rollback and
  withdrawal primitives retaining history. These are SQL primitive/state tests,
  not implemented services or evidence of algorithm/readiness correctness.
- `php vendor/bin/pint --test`: passed. Syntax and strict UTF-8: **66 PHP files**.
  Constraint names/counts, documented dictionary supplements, documentation links,
  `git diff --check` and staged diff checks passed.
- Triggers supplement mandatory parent/source locking; full concurrency-safe sealing,
  authorization, live readiness and collection completeness remain service gates.
- Successful tests leave no owned test schemas. No development/production writes,
  seeds, dependencies, controllers, frontend changes, browser checks or deployment.
  Existing backfill gate, marks/grading foundations and unrelated changes retained.

**B01.4.5 complete.** No Result Processing, Merge Sort, publication/withdrawal,
lookup, PDF or integration services are implemented. Stop here; the next increment
requires owner authorization.
