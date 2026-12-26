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
