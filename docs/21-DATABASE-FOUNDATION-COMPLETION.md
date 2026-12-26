# B01.5 — Database Foundation Completion

## Scope and readiness

Database foundation audit only: no business services, frontend changes, development/production database writes or deployment. Documents [19](19-DATABASE-SCHEMA-AND-RELATIONSHIP-DESIGN.md) and [20](20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md) remain authoritative. Frontend freeze `v0.1.0-frontend` is preserved.

The foundation is ready for owner-authorized B02 planning and independent implementation. This is automated database verification, not owner acceptance of authentication, academic workflows or production readiness. Stop after B01.5; policy-dependent B02 behavior must await approval.

## Final inventory

| Group | Count | Tables |
| --- | ---: | --- |
| Identity | 4 | school_profile, users, teachers, students |
| Academic and identifiers | 12 | academic_sessions, classes, sections, class_offerings, cohorts, subjects, subject_offerings, roll_allocations, enrollments, enrollment_subject_choices, teacher_assignments, identifier_sequences |
| Examination | 8 | exam_types, examinations, exam_classes, exam_subjects, exam_schedules, exam_participants, participant_symbols, participant_subjects |
| Grading | 2 | grading_policies, grading_bands |
| Marks | 4 | marks_batches, marks_entries, marks_submissions, submitted_marks |
| Results and publication | 4 | result_runs, student_results, subject_results, publications |
| Security and audit | 4 | result_lookup_keys, result_access_grants, marks_imports, audit_events |
| Laravel infrastructure | 7 | password_reset_tokens, sessions, cache, cache_locks, jobs, job_batches, failed_jobs |
| **Total** | **45** | **499 columns; migration ledger excluded** |

There are 46 physical tables including the Laravel migration ledger. Contract tables have 45 primary keys, 72 unique constraints, 83 foreign keys, 124 enforced CHECKs and 28 triggers. Inventory checks compare dictionary types/nullability/explicit collations, ordered unique and foreign-key columns, referential actions and approved logical index coverage, including covering PK/UQ/FK prefixes. Incidental InnoDB supporting index names need not equal documentation labels. CHECK name/enforcement and targeted rejection tests are evidence, not a universal proof of SQL predicate equivalence.

Only sessions.user_id and result_access_grants.session_id have approved ephemeral DELETE CASCADE behavior. Academic/history references retain RESTRICT; no destructive academic cascade was introduced. Models/casts/relationships are exercised by existing module tests. Scoped current-submission and current-publication FKs are complete; dependency-stage NULL guards are not retained in the final schema.

## Semantically aligned differences

B01.5 explicitly permits documentation alignment where consistent with approved requirements:

- `failed_jobs_uuid_unique(uuid)` retains Laravel's existing name and identical uniqueness. The former `uq_failed_jobs_1` spelling conflicted with document 19's unchanged-framework-table requirement. No index was renamed.
- Ten existing CHECKs express dictionary requirements omitted from the original 114-name matrix: `ck_audit_events_staff_actor`, `ck_exam_classes_confirmation_pair`, `ck_exam_participants_roll_snapshot`, `ck_grading_bands_ng_code`, `ck_marks_imports_cancel_actor_pair`, `ck_marks_imports_versions`, `ck_marks_submissions_review_pair`, `ck_result_runs_verification_actor`, `ck_result_runs_verified_source`, `ck_student_results_unfinished_gpa`. Document 20 now explicitly lists all 124. No new grading thresholds or workflow exceptions were approved or introduced.

The B01.4.6 discrepancy statements in [26](26-SECURITY-AND-AUDIT-FOUNDATION.md) remain historical evidence; this audit supersedes their outstanding documentation-alignment item. There are no additional approved deviations or unresolved schema discrepancies.

## Verification and safety

Environment: PHP 8.3.30, Laravel 12.77.0, MySQL 8.4.3, InnoDB, utf8mb4. Application timezone is UTC and MySQL connection timezone is `+00:00`; the new integration test checks configuration and the actual test-session timezone. This does not certify production server configuration.

Database tests require `NATIJA_MYSQL_TESTS=1`, a testing application and loopback MySQL. Each owns a newly created random `natija_academic_test_<16 hex>` schema with an explicit isolated connection. Teardown removes only its owned schema. No application `.env` changes, development migrations, production writes or fixtures with real people were used.

A single new integration case fills the prior coverage gap: normal Laravel migration ledger, complete reverse rollback to the empty ledger, then remigration. It compares columns/defaults/generated expressions, indexes, FK actions, CHECK clauses and trigger definitions before and after. Existing tests are reused for cross-module scope integrity, conditional uniqueness/sectionless conversions, historical rolls/enrollments/symbols, missing/zero/absent marks, immutable submissions/result revisions, shared ranks, scoped publication pointers, digest/grant constraints, import cancellation and append-only audit guards.

Final verification results:

- Full regression, run once: `NATIJA_MYSQL_TESTS=1 php artisan test --compact`: **109 passed / 2,840 assertions**, no failures/skips, **952.52 seconds**. Includes **59 isolated MySQL cases** and 50 Laravel regression cases. Live inventory reported no column discrepancies, missing logical indexes or undocumented CHECKs; ordered UQ/FK contracts passed.
- Focused integration: `NATIJA_MYSQL_TESTS=1 php artisan test --compact tests/Feature/Database/DatabaseFoundationIntegrationTest.php`: **1 passed / 18 assertions**. Initial test-development failures were metadata listing scope and object-identity comparison issues; both were corrected without changing application constraints.
- `node --test tests/Frontend/*.test.mjs`: **62 passed**, no failures/skips; run once.
- `php vendor/bin/pint --test`: passed.
- PHP syntax and strict UTF-8: **82 PHP files** across models, migrations, database tests and support; all passed. Three changed documents decode as UTF-8 and local Markdown links resolve.
- Static comparison confirms all **45 PK definitions**; document 20 contains exactly **124 distinct CHECK names**.
- `git diff --check` and staged whitespace checks: passed. Owned test-schema cleanup is verified with a read-only inventory query after testing.

The full run passed. No genuine schema deviation or application/migration fix was required. No browser, screenshots or visual checks are part of this audit. No dependencies or migrations were added.

## Existing-account backfill gate

The identity foundation migration refuses a populated starter users table before DDL. It does not guess usernames, roles or email normalization. Existing-account deployment requires a separately approved, staged backfill and validation plan. Data-preserving rollback guards remain in place; the complete empty-schema cycle does not authorize rollback of populated academic history. Existing tests cover backfill failure-before-DDL and populated rollback protection.

## Deferred service-level invariants

- Authentication, server-side role/assignment authorization, password/reset policy, session epochs and last-administrator protection.
- Normalization, identifier allocation under locks, forward-only rolls/symbol retirement, promotion/transfers, roster confirmation and configuration locking.
- Cross-table maximum/component validation and input precision before DECIMAL conversion; submission completeness, locking, original authorship, correction permissions and audit emission.
- Approved Result Processing algorithm, exact arithmetic/rounding, explicit Merge Sort, tie handling, deterministic academic comparability and source freshness. No calculations or ranking services exist yet.
- Immutable revision sealing, verification, publication readiness and atomic pointer/epoch/key/audit replacement or withdrawal. Database primitives do not replace transactions with consistent lock ordering.
- HMAC generation/rotation, collision-safe lookup, current corrected DOB validation, access-grant expiry/revision/session checks and revocation, rate limiting and secret management.
- XLSX generation/parsing/validation/apply, cancellation cleanup, private temporary assets, PDF generation and access protection.
- Least-privilege runtime credentials, backup/restore rehearsal, deployment review and retention enforcement. Append-only triggers do not protect against privileged DDL operators.

## Remaining business-policy gates

No new schema blocker is implied by these already-recorded downstream decisions:

- Bulk promotion partial success versus all-or-nothing behavior, retry reporting and batch size.
- Any authorized lifecycle reversal/skip or staff role-replacement exception; normal approved forward paths remain in force.
- Temporary-password expiry/recovery timing: obtain an approved value before dependent authentication behavior.
- Permitted gender labels and final academic/audit/metadata/private-asset retention periods; no automatic academic purge.
- Whether an assigned roll is mandatory before roster confirmation/publication.

These gates must not be resolved by invented defaults. B02 requires its own owner instruction; no authentication or backend service implementation occurs in B01.5.
