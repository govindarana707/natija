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
