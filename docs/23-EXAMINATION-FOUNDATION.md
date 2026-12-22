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
