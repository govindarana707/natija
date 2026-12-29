# DS05 — Enrollment and permanent roll consolidation

Owner-authorized DS05 only, completed 2026-12-29. Existing academic/staff/examination test data was disposable. No legacy data migration, parity audit, production change, browser check or DS06 execution occurred. The approved final architecture remains 15 business / 19 physical tables.

## Implemented contract

| Former storage/consumer | DS05 replacement |
|---|---|
| roll_allocations; enrollments.roll_allocation_id | enrollments.roll_number VARCHAR(4) ASCII binary, allocation_mode VARCHAR(10), allocated_by BIGINT UNSIGNED → users.id RESTRICT, allocated_at DATETIME(6), all required |
| identifier_sequences Roll scope rows | Nullable enrollments.roll_next_number BIGINT UNSIGNED; generated stored anchor_guard; Roll removed from the sequence-kind allowlist. Other identifier consumers remain for DS09 |
| enrollment_subject_choices; participant_subjects.choice_id | Removed. Every configured examination subject is compulsory; no optional-choice history or zero-choice confirmation fields, triggers, model, result-source branch, action or button |
| Roll model relations/joins | Direct enrollment roll in Admin history, exact-scope Teacher roster and immutable examination roll snapshots |

Database uniqueness: `(student_id, session_id)` across all statuses; `(class_id, section_label, roll_number)` across all statuses; `(class_id, section_label, anchor_guard)` permits one counter anchor per scope. Sectionless uses the non-null empty label, giving class-wide uniqueness; Sectioned uses the existing canonical scalar label, giving section-wise uniqueness. Session/class composite FKs and section-mode guards remain.

The first **real enrollment** in a scope anchors its counter. Allocation locks school singleton, class and existing anchor in the same enrollment transaction. Manual/automatic values are canonical 1–9999; manual forward jumps advance the high-water mark and skipped numbers are never filled. Counter 10000 represents exhaustion. Missing/inconsistent anchors fail closed; no MAX+1, fake owner or new counter table. Counter advance, new owner and audit commit or roll back together, with bounded transaction retries.

SQL rejects enrollment deletion and changes to owner, session/class/section/roll, allocation actor/time/mode, predecessor or entry kind. An anchor cannot move, disappear or decrease. Withdrawal/cancellation/completion retains ownership; subsequent allocations can advance a withdrawn anchor. One separate roll-reservation audit event is replaced by the normal enrollment audit with roll/mode; progression uses its existing atomic receipt. No new live JSON storage was added.

Next-session progression retains the approved DS04 policy: one source enrollment, ended source period, resolved source-class examinations, explicit next-session class, unique destination enrollment and linked predecessor. Promote/Graduate require selected current Published Pass evidence; Graduate additionally requires the final-class flag. Repeat/Complete do not assert passing. Encrypted confirmation binds actor/epoch, source enrollment and class revisions, destination revision and expiry. Retry receipts are idempotent; same-session transfer/reentry and bulk/graph advancement remain unsupported. A wrong ExactArithmetic namespace in the existing progression service was corrected after the new preview test exposed it.

Admin-only enrollment/progression gates and live Teacher assignment scope remain enforced. Blade/Bootstrap design is retained. Exact result calculation, actual Merge Sort merit ranking, HMAC-SHA256 indexed lookup, publication protections, Excel and PDF implementations remain in use.

## Schema and local reset

`2026_12_29_030000_create_ds05_baseline.php` and `database/schema/ds05.php` replace the DS04 clean baseline. These are empty-development installation artifacts, not an upgrade migration for populated installations. Git and DS02 preserve earlier provenance. Empty rollback/remigration works; populated rollback refuses to delete records.

Isolated installation `natija_ds05_20261229_120149` verified **41 tables, 75 foreign keys, 50 triggers**, with foreign-key checks enabled. The guarded `scripts/reset-development.php` verified its named report, current schema-code hash and actual column/collation/generated-expression/constraint/FK-action/trigger metadata before resetting only maintained, loopback, local MySQL `natija`. It retained school configuration and usable Admin login fields, checked every retained value after insertion, installed the baseline, and matched the resulting metadata against the isolated installation. Maintenance was released successfully.

Final direct inventory: **33 business + 8 Laravel infrastructure = 41 physical tables**; both retired tables and six DS04 retired academic tables absent. Retained infrastructure: migrations, sessions, password_reset_tokens, cache, cache_locks, jobs, job_batches, failed_jobs. Other supporting tables remain for their authorized later phases. School configuration, Admin credentials, `.env`, private assets, existing DS02 artifacts, unrelated databases and user edits were preserved. No backup, secret or private student record was committed.

Business inventory: academic_sessions, audit_events, classes, enrollments, exam_classes, exam_participants, exam_schedules, exam_subjects, exam_types, examinations, grading_bands, grading_policies, identifier_sequences, marks_batches, marks_entries, marks_imports, marks_submissions, participant_subjects, participant_symbols, publications, result_access_grants, result_lookup_keys, result_runs, school_profile, student_results, students, subject_results, subjects, submitted_marks, teacher_assignments, users, year_end_plan_exams, year_end_plans.

## Verification and recovery

All DB tests used newly created, owned loopback `natija_academic_test_*` schemas with `NATIJA_MYSQL_TESTS=1`; test workers never reset the local development database. **26 unique focused tests passed across the corrected runs:**

- `php artisan test --compact tests/Feature/StudentEnrollmentTest.php tests/Feature/StudentWithdrawalTest.php`: **9 / 95 assertions**. Activation/date rules, duplicate enrollment, section alignment, skipped gaps/exhaustion, forged fields, Teacher denial, permanent withdrawal ownership, audit rollback and contention.
- `Ds04AcademicsTest` and `Database/DatabaseFoundationIntegrationTest`: **6 passed** in the initial combined run. Session/class/scalar constraints, exact live Teacher authorization, roll scopes, class revisions, actual UI requests and empty migration rollback/remigration.
- `Ds05EnrollmentIntegrityTest` and `Ds05ProgressionTest`: **5 passed across focused runs**. Direct SQL ownership/unique-anchor guards, stale actors, rollback of an existing counter, two real blocked writers obtaining rolls 1/2 with one anchor, next-session repetition/retry, Published-Pass promotion, stale destination preview and failed-result denial. Final changed integrity pair: **2 / 40 assertions**.
- Selected `TeacherMarksTest`, `MarksWorkbookTest`, `SpreadsheetExportTest`, `MarksheetPdfTest`, `ResultsTest`: **5 / 241 assertions**. Exact scope/authorship, import preview/apply/idempotency, student/marks/result/merit exports, exact class results/shared ranks/Merge Sort, real PDF and public-grant withdrawal checks.
- `Unit/OperationalProvisioningGuardTest`: **1 / 4 assertions**; dry-run and nonlocal reset denial. Focused Pint, PHP syntax and diff checks passed.

Initial failures were resolved without weakening security: synthetic users now have valid combined Teacher/Admin lifecycle fields, audit expectations reflect the consolidated event, progression imports the real exact-arithmetic service, and retry equality compares canonical content because MySQL JSON object-key ordering is not stable. Historical per-migration and retired graph/transfer specifications outside the focused set remain known test-modernization debt; the full repository suite is not claimed green. The owner's uncommitted fixed-record recovery test was preserved and not run.

Recovery: stop writes and retain maintenance on installation/verification failure. Do not run a populated down(), disable foreign keys or replay an old restore over newer academic work. DS02 protected database/application/configuration/provenance backups remain the historical recovery point and must be restored together using their documented isolated-restore procedure. A fresh clean DS05 development reset requires the explicit guarded script plus an accepted isolated report and retains school/Admin access; it does not migrate disposable old records. Any future populated cutover/rollback requires its own approved data/recovery plan.

DS05 acceptance is complete. **DS06 is ready for separately authorized examination consolidation**; it has not started. No deployment occurred. Remaining historical test modernization is recorded, not a preservation/security failure in the verified DS05 runtime.
