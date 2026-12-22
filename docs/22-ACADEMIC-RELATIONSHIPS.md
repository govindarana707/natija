# B01.4.2 - Academic Relationships

Authority: [schema](19-DATABASE-SCHEMA-AND-RELATIONSHIP-DESIGN.md),
[integrity contracts](20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md) and
[B01.4.1](21-IDENTITY-ACADEMIC-FOUNDATION.md). No development database migration,
frontend changes, services or new dependencies are authorized by this increment.

## Group 1 - Academic scopes and curriculum

Migration `2026_12_22_000200_create_academic_scopes_and_curriculum.php` adds
`class_offerings`, `cohorts`, `subjects` and `subject_offerings`; four matching
models add forward/inverse relationships to existing session/class/section models.
Eight unique keys, seven restrictive FKs (including the conditional stored mode
FK) and eight CHECKs implement the approved database contracts. Credit hours have
no invented default. Canonical subject code NFC validation remains a service concern.

Sectionless identity uses COALESCE(section_id,0), not nullable-column uniqueness.
Active cohorts must match the offering mode. A controlled transaction can close
original cohorts and switch mode while retaining original IDs and historical rows.
No conversion workflow is implemented. Empty rollback reverses dependency order;
populated rollback fails before dropping any table. MySQL DDL is not atomic.

Tests use newly owned loopback MySQL schemas, exact-name cleanup and explicit test
connections, following B01.4.1 safety gates without changing its migration/tests.
B01.4.1's populated-account backfill gate remains unchanged. Ordinary Laravel tests
retain SQLite defaults; set NATIJA_MYSQL_TESTS=1 to run the new MySQL cases.

Group 1 verification: 3 MySQL tests / 81 assertions passed; Pint, affected PHP
syntax and diff checks passed. No browser or development-data checks performed.

## Group 2 - Roll reservations, enrollments and optional choices

Migration `2026_12_22_000300_create_rolls_and_enrollments.php` adds three tables
and matching models: `RollAllocation`, `Enrollment`, `EnrollmentSubjectChoice`.
Seven unique keys, 12 restrictive FKs and ten CHECKs align session/offering,
cohort/offering and roll/cohort/student ownership. Pending enrollments can retain
NULL roll references; no roster-readiness policy is inferred. All timestamps are
UTC DATETIME(6); Eloquent preserves microseconds.

The active enrollment guard enforces one placement per student/session while
allowing retained terminal and pending segments. Choices retain retired selections
and permit one current enrollment/subject choice. Cross-offering choices fail FKs.
Only Optional offerings are eligible at the later service boundary: the approved
schema has no Optional-kind discriminator FK or cross-table CHECK. Do not mistake
scope alignment for optional eligibility, actor authorization or lineage validation.

Two narrow IMM triggers forbid changing roll PK/cohort/student/number and deleting
any reservation, including an unreferenced one. No reusable-retirement flag exists.
Other audit fields are not rewritten by this increment. Forward-only numbers,
sequence locking, controlled transfers, same-student lineage and terminal-segment
immutability remain later TX/service/privilege gates; no allocation/promotion
service is implemented. Database FKs are RESTRICT, never academic CASCADE.

Rollback checks all group tables for data before dropping children then parents;
MySQL removes the empty roll-table triggers with its table. Existing populated
B01.4.1 tables do not block applying this new group or require rerunning that gate.

Group 2 verification: 5 MySQL tests / 133 assertions passed. A metadata review
also made section_key explicitly NOT NULL: Laravel otherwise omits nullability
on generated columns, even though COALESCE already prevents a NULL value.
Focused scope/mode checks verify this schema declaration. Pint, syntax and diff
checks passed; no development tables were created or altered.

The generated-key/scope recheck passed: 2 tests / 53 assertions.
