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
