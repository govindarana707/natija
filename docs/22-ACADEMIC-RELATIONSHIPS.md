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
