# B01.4.4 - Marks and Grading Foundation

Authority: [schema](19-DATABASE-SCHEMA-AND-RELATIONSHIP-DESIGN.md),
[integrity contracts](20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md), and
[B01.4.3 implementation](23-EXAMINATION-FOUNDATION.md).

## Group 1 - Grading bands

000800 adds grading_bands, its model and the existing GradingPolicy.bands relation.
The existing 000450 grading_policies table/model is reused, never recreated.
Approved DECIMAL types, boundaries, Boolean flags, top-inclusive rule, points,
unique lower bounds/codes per policy and restrictive policy FK are implemented.
A dictionary-consistency CHECK pairs the NG grade code and is_ng flag, preventing
an NG code from carrying a numeric grade point via an inconsistent flag.

Referenced policy band sets cannot be inserted into, updated or deleted. Policy
activation, interval overlap/gap/coverage validation and permitted code vocabulary
remain serialized service checks. Fixtures use synthetic boundaries and a TEST
code only to exercise constraints; no official grading bands or policy are seeded.

All groups preserve InnoDB, utf8mb4, UTC DATETIME(6), isolated test database ownership,
empty-only rollback guards and the existing-account backfill gate. Publication FK
remains deferred with its existing NULL-only pointer guard. No live migration.

Group 1 verification: 3 isolated MySQL tests / 75 assertions passed; Pint, syntax
and diff checks passed. Empty rollback/reapplication and populated guards tested.
