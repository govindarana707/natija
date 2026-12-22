# B01.4.1 - Identity and Academic Foundation

## Implemented scope

Authorized implementation of the first group in [schema design](19-DATABASE-SCHEMA-AND-RELATIONSHIP-DESIGN.md)
and [integrity design](20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md).
The frontend freeze remains unchanged.

- One new migration creates `school_profile`, `teachers`, `students`,
  `academic_sessions`, `classes` and `sections`, and extends existing `users`.
- Seven models: `SchoolProfile`, `User`, `Teacher`, `Student`, `AcademicSession`,
  `SchoolClass` (PHP reserves Class) and `Section`.
- Nine named unique keys, 19 enforced CHECK constraints, the restrictive
  `teachers.user_id` foreign key and approved secondary indexes.
- One generated stored active-session guard permits multiple inactive sessions
  and at most one Active session. No artificial default section or class link.
- InnoDB, utf8mb4, binary canonical-key collations, DATETIME(6) audit timestamps
  and UTC MySQL connections. Existing Laravel password/reset/session/cache/queue
  structures remain in place. `email_verified_at` retains its framework type.
- User/Teacher relationships, date/boolean/integer casts and microsecond model
  timestamps. Privileged state, identifiers and revisions are not mass assignable.
  Existing password hashing/hidden credentials remain. The synthetic User factory
  supplies the new required username and role; it does not provision real accounts.

## Data safety and application gates

The migration checks server version, UTC, starter users shape/storage and target
name collisions before DDL. It refuses a populated users table: existing accounts
need an owner-approved staged username/role/canonical-email backfill, not invented
roles or destructive replacement. No development/production migration was run.

Rollback is supported only while all seven foundation tables are empty. It checks
all tables before dropping anything, restores starter users fields and retains
framework infrastructure. Populated rollback requires a reviewed forward migration
and a data-preservation plan. MySQL DDL auto-commits; use a backup, maintenance window
and reviewed recovery plan before applying outside isolated tests. Preflight does
not make multi-statement DDL atomic or authorize a live migration.

No authentication/provisioning, controllers, policy services, automatic identity
allocation, state-transition services, identity-revision management, normalization,
or frontend integration is implemented. The future service layer must enforce
Teacher-role linkage, audited master archival/identity corrections, canonical name
and email validation, active-session switching under the school-profile lock, and
other cross-row contracts in document 20. Do not treat models as authorization.
Enrollment, offerings, cohorts, assignments and examination/result modules remain
outside this increment; their relationships will follow their actual migrations.
No additional gender vocabulary or unresolved business rule is introduced.

## Verification

The MySQL suite is opt-in; ordinary Laravel tests retain their SQLite configuration.
Run in PowerShell:

```powershell
$env:NATIJA_MYSQL_TESTS = '1'
php artisan test --compact tests/Feature/Database/FoundationTest.php
```

It requires testing environment and a loopback MySQL connection. Optional
`NATIJA_TEST_MYSQL_HOST`, `NATIJA_TEST_MYSQL_PORT`, `NATIJA_TEST_MYSQL_USERNAME` and
`NATIJA_TEST_MYSQL_PASSWORD` configure the test server without reading application
credentials. The local default is Laragon root with an empty password. Never point
these tests at a production server.

Each test creates a new `natija_foundation_test_<random-16-hex>` database without
IF NOT EXISTS and records ownership only after successful creation. Migrations use
that explicit connection. Cleanup drops only the exactly owned generated name;
existing schemas are never reused. The test account needs CREATE/DROP DATABASE
privileges for these disposable schemas. No migrate:fresh or development rollback
is used. An interrupted process may leave a disposable schema requiring separately
verified cleanup; the successful runs left none.

Verified locally on MySQL Community 8.4.3 / InnoDB, PHP 8.3.30 and Laravel 12.77.0:

- Isolated MySQL suite: **9 passed, 244 assertions**. Covers migration, empty
  rollback/reapplication, infrastructure preservation, populated guards, nine
  unique scopes, all 19 CHECKs, FK insert/update/delete restrictions, generated
  Active uniqueness, nullable unique keys, model relationships/casts/password
  handling and microsecond timestamp persistence.
- Empty rollback/reapplication recheck after the final rollback adjustment:
  **1 passed, 24 assertions**.
- Laravel regression suite without MySQL opt-in: **50 passed, 390 assertions**;
  the nine MySQL cases were intentionally skipped there and executed separately above.
- `php vendor/bin/pint --test`, PHP syntax checks on all 11 affected PHP files,
  UTF-8/constraint-document consistency checks and `git diff --check` passed.
- No browser/visual checks, frontend build, database seeding, new dependencies,
  or application deployment performed.

**Next gate:** owner approval for the next B01.4 migration group. This increment
stops at B01.4.1 and does not authorize a development database migration.
