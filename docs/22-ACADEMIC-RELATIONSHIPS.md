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

Group 2 verification: 5 MySQL tests / 134 assertions passed in the final suite. A metadata review
also made section_key explicitly NOT NULL: Laravel otherwise omits nullability
on generated columns, even though COALESCE already prevents a NULL value.
Focused scope/mode checks verify this schema declaration. Pint, syntax and diff
checks passed; no development tables were created or altered.

The generated-key/scope recheck passed: 2 tests / 53 assertions.

## Group 3 - Teacher assignments and identifier sequences

Migration `2026_12_22_000400_create_teacher_assignments_and_sequences.php` adds
`teacher_assignments`, `identifier_sequences` and matching models. Two unique
keys, four restrictive FKs and five CHECKs complete this increment. Assignment
cohort and subject parents must match the same class offering. The active guard
is independent of teacher ID, so a second teacher cannot become responsible for
an already active scope. Ended/Cancelled/Planned history can coexist. Effective
interval overlap and activation authorization remain serialized service checks.

Counters use the approved `(kind,scope_key)` identity: Student/Teacher/Examination
use `global`, Symbol uses `bs:YYYY`, Roll uses `cohort:ID`. The schema's named CHECKs
enforce supported kinds and positive counters; mapping kinds to scope formats,
referenced cohort existence, forward-only advancement, exhaustion, concurrency
locking and immutable sequence identity must be enforced by the later allocation
service/privilege boundary. No fake polymorphic FK or extra owner policy is added.

## Final automated verification

Local MySQL Community 8.4.3 / InnoDB, PHP 8.3.30, Laravel 12.77.0.

- Group 3 focused MySQL tests: **3 passed / 178 assertions**. Covers all-schema
  metadata, all-group reverse rollback/reapplication, teacher reassignment and
  invalid scopes, counter kinds/scopes/uniqueness and populated rollback guards.
- `NATIJA_MYSQL_TESTS=1 php artisan test --compact`: **70 passed / 1,027 assertions**,
  no skips. Includes 20 isolated MySQL cases (nine preserved B01.4.1 and eleven new)
  plus the 50 existing Laravel regression cases. The populated-account backfill
  guard and original B01.4.1 migration/tests remain unchanged.
- `php vendor/bin/pint --test`: passed. PHP syntax and strict UTF-8 checks:
  **25 PHP files passed**. Constraint names/counts match document 20; documentation
  links, `git diff --check` and staged diff checks passed.
- Empty rollback removes the two reservation triggers; reapplication restores
  them. Full metadata checks confirm STORED guards, UTC, timestamp precision,
  24 physical tables and RESTRICT on all 24 foreign keys with MySQL's
  restrict_fk_on_non_standard_key enabled.

## Completion and remaining gates

Nine new tables/models across three dependency groups; 16 domain tables including
B01.4.1, 23 contract tables including seven Laravel infrastructure tables, plus
Laravel's migration ledger (24 physical tables in isolated complete-schema tests).
This increment adds 17 UQs, 23 FKs, 23 CHECKs and two roll-reservation IMM triggers.
Combined domain constraints: 26 named UQs, 24 restrictive FKs and 42 CHECKs.
Existing infrastructure keys retain their original names and schema.

All three groups use InnoDB, utf8mb4, UTC DATETIME(6), microsecond casts, approved
indexes and child-first empty rollback. No development data, B01.4.1 backfill gate,
frontend, controllers, dependencies, allocation services or promotion workflows
were changed. Identity/enrollment/assignment services, audits, terminal history
protection and unresolved business rules remain gated by documents 19/20.

Tests create only fresh owned loopback schemas; successful runs leave none.
No browser or visual checks were performed. No deployment or live migration.
Stop after B01.4.2; next group requires owner authorization.
