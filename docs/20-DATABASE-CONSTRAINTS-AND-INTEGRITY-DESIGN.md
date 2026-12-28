# B01.3 — Final Database Constraints and Integrity Design

**Status:** finalized documentation contract based on owner-approved D01–D10/A01–A11
and the latest clarifications. **Schema source:** [B01.2](19-DATABASE-SCHEMA-AND-RELATIONSHIP-DESIGN.md),
commit `4a4754f`. **45 tables / 499 columns; current implementation evidence is recorded below.**
The original B01.3 task added constraint, transaction, authorization and test contracts; it did
not create migrations/models/triggers, modify data or revise the frozen frontend.

## B05.5 approved lifecycle scope

Owner L01-L13 policies require Active enrollment/Active session sources, explicit
confirmation/reason, preserved history and operation-specific readiness. Transfer
stays in session/class; promotion/repetition target the next chronological eligible
session with approved progression. Completion/graduation wait for period end/readiness,
and graduation needs verified final-class eligibility. Withdrawal takes effect today
in Kathmandu within source dates without an academic-success condition. Other terminals
close at source session end; destination starts after source end. Bulk promotion must
be atomic (max 100), previewed, confirmed, idempotent and audited per batch/student.
Unsupported progression, historical reentry and Pending cancellation remain deferred.
Only withdrawal is enabled now; missing readiness/progression services keep other
operations unavailable. See [implementation and gates](40-LIFECYCLE-AND-TEACHER-ROSTERS.md).

## B05 approved initial-entry and correction scope

Initial enrollment uses Planned/Active sessions and exact Active student/offering/cohort
scope. Inclusive session dates and admission bound starts_on. Kathmandu business date
selects Pending for Planned sessions/future starts, otherwise Active. Pending and Active
entries are mutually exclusive per student/session under the student lock. Both reserve
rolls atomically. Pending activation requires explicit Admin confirmation and full
revalidation; session activation never activates enrollment. See [B05 implementation](39-ENROLLMENT-ROLLS-AND-IDENTITY-CORRECTIONS.md).
Identity corrections require reason, revision check and audit, never change permanent
IDs/history/snapshots, and defer published/lookup-linked cases pending rekey/revocation
services. No new schema, transfer, promotion or optional-choice lifecycle is approved.

## B04.3 owner-approved session amendment

Later owner approval supersedes the earlier absence of a Planned overlap rule:
multiple Planned sessions must have non-overlapping inclusive AD date ranges.
Planned labels/dates may be edited with validation and dependent-record protection.
Only Planned -> Active -> Completed is permitted; display stored Completed as Closed.
Archived is preserved without new transitions. No reopening, ordinary historical
editing or permanent deletion. Activation/closure require explicit Admin confirmation;
never close an existing Active session automatically. Serialize session writers on
school_profile, recheck authorization, and audit within the transaction.

Closure must remain unavailable until downstream readiness services atomically check:
Draft/Scheduled/In Progress/Marks Entry/Processing examinations; required Pending/
Draft/Submitted/Returned marks batches for non-cancelled examinations; incomplete
required result processing/verification/publication; unresolved marks corrections or
result revisions; Pending enrollments; and Active enrollments without approved
completion/promotion/repetition/graduation/withdrawal disposition. Missing services
fail closed. Examinations currently have no cancellation status; do not invent one.
See [B04.3 implementation and deferred closure](35-SESSION-LIFECYCLE.md).

## B01.5 semantic documentation alignment

Original B01.3 no-implementation statements below describe that design task only.
The implementation and current verification are recorded in
[database completion](21-DATABASE-FOUNDATION-COMPLETION.md). Current schema inventory:
45 approved tables / 499 columns / 45 PKs / 72 UQs / 83 FKs / 124 named CHECKs;
the Laravel migration ledger is excluded. The original 114 CHECKs remain, with ten
explicit dictionary-derived same-row couplings listed below. This alignment uses
the B01.5 owner authorization; it introduces no academic rules or schema changes.

The existing failed_jobs UUID key keeps its framework name failed_jobs_uuid_unique,
as document 19 explicitly requires the starter table unchanged. Its columns and
uniqueness are unchanged; the earlier uq_failed_jobs_1 spelling was a naming-only
conflict. No existing index is renamed to make the documentation appear consistent.
Future authorization, transactions, algorithms and operational evidence are still
required; constraint tests are not proof that these services exist.

## B02.2 owner-approved amendment

Current inventory: **45 tables / 500 columns / 125 enforced CHECKs**. The additional
nullable UTC temporary-password expiry is approved explicitly for 24-hour issuance/reset,
exact-boundary rejection and fail-closed missing expiry. No existing account is backfilled.
The B01.5 counts above are historical. PK/UQ/FK counts and lock ordering are unchanged.

## 1. Enforcement layers and evidence boundaries

- **DB:** typed/nullability/default fields, explicit PK/UQ/FK keys, STORED generated
  uniqueness/mode guards and supported deterministic same-row CHECK predicates.
- **TX:** cross-row/scope/time/role/completeness/sequence/readiness invariants under
  deterministic locking and optimistic revisions. Never pretend a CHECK reads parents.
- **IMM:** append-only/snapshot write restrictions, with narrowly scoped database
  trigger contracts below for later migration implementation and direct-SQL tests.
- **OPS:** UTC sessions, restricted credentials/private storage, cleanup/backups and
  retention. DB constraints do not replace staff authorization or public access grants.

SQL expressions below are documentation, **not executed DDL**. The observed server
version and SELECT probes do not prove a proposed constraint/trigger was created or
enforced. All future schema tests require a disposable MySQL database and separate approval.

## 2. Final PK and unique constraint matrix

Every listed UQ is required, not a non-unique FK workaround. Generated NULL guards
permit many historical/inactive records but only the approved active scope. The
framework's string primary keys are retained. Constraint naming: PK is PRIMARY;
Domain UQs use `uq_<table>_<ordinal>`, ordinal in listed order, all under MySQL's identifier limit. The inherited failed_jobs UUID UQ retains its framework name.
Do not create another identical index when an existing starter/PK/UQ index already covers it.

| Table | PK | Required UQs |
| --- | --- | --- |
| `school_profile` | `(id)` | None beyond PK |
| `users` | `(id)` | `uq_users_1(username)`; `uq_users_2(email)` |
| `teachers` | `(id)` | `uq_teachers_1(user_id)`; `uq_teachers_2(teacher_code)` |
| `students` | `(id)` | `uq_students_1(student_code)` |
| `academic_sessions` | `(id)` | `uq_academic_sessions_1(label)`; `uq_academic_sessions_2(active_guard)` |
| `classes` | `(id)` | `uq_classes_1(name_normalized)` |
| `sections` | `(id)` | `uq_sections_1(name_normalized)` |
| `class_offerings` | `(id)` | `uq_class_offerings_1(session_id,class_id)`; `uq_class_offerings_2(id,session_id)`; `uq_class_offerings_3(id,section_mode)` |
| `cohorts` | `(id)` | `uq_cohorts_1(class_offering_id,section_key)`; `uq_cohorts_2(id,class_offering_id)` |
| `subjects` | `(id)` | `uq_subjects_1(code)` |
| `subject_offerings` | `(id)` | `uq_subject_offerings_1(class_offering_id,subject_id)`; `uq_subject_offerings_2(id,class_offering_id)` |
| `roll_allocations` | `(id)` | `uq_roll_allocations_1(cohort_id,roll_number)`; `uq_roll_allocations_2(id,cohort_id,student_id)` |
| `enrollments` | `(id)` | `uq_enrollments_1(session_id,active_student_id)`; `uq_enrollments_2(id,class_offering_id)`; `uq_enrollments_3(id,class_offering_id,cohort_id)`; `uq_enrollments_4(id,student_id,class_offering_id,cohort_id)` |
| `enrollment_subject_choices` | `(id)` | `uq_enrollment_subject_choices_1(enrollment_id,subject_offering_id,active_guard)` |
| `teacher_assignments` | `(id)` | `uq_teacher_assignments_1(cohort_id,subject_offering_id,active_guard)` |
| `identifier_sequences` | `(id)` | `uq_identifier_sequences_1(kind,scope_key)` |
| `exam_types` | `(id)` | `uq_exam_types_1(name_normalized)` |
| `examinations` | `(id)` | `uq_examinations_1(code)`; `uq_examinations_2(session_id,name_normalized)`; `uq_examinations_3(id,session_id)` |
| `exam_classes` | `(id)` | `uq_exam_classes_1(exam_id,class_offering_id)`; `uq_exam_classes_2(id,class_offering_id)`; `uq_exam_classes_3(id,exam_id,class_offering_id)` |
| `exam_subjects` | `(id)` | `uq_exam_subjects_1(exam_class_id,subject_offering_id)`; `uq_exam_subjects_2(id,exam_class_id,class_offering_id)` |
| `exam_schedules` | `(id)` | `uq_exam_schedules_1(exam_subject_id)` |
| `exam_participants` | `(id)` | `uq_exam_participants_1(exam_id,student_id)`; `uq_exam_participants_2(id,exam_class_id,class_offering_id,cohort_id)`; `uq_exam_participants_3(id,exam_class_id)` |
| `participant_symbols` | `(id)` | `uq_participant_symbols_1(symbol)`; `uq_participant_symbols_2(participant_id,current_guard)` |
| `participant_subjects` | `(id)` | `uq_participant_subjects_1(participant_id,exam_subject_id)`; `uq_participant_subjects_2(id,exam_subject_id,cohort_id)`; `uq_participant_subjects_3(id,participant_id)` |
| `marks_batches` | `(id)` | `uq_marks_batches_1(exam_subject_id,cohort_id)`; `uq_marks_batches_2(id,exam_subject_id,cohort_id)` |
| `marks_entries` | `(id)` | `uq_marks_entries_1(participant_subject_id)`; `uq_marks_entries_2(id,batch_id)`; `uq_marks_entries_3(id,participant_subject_id,batch_id)` |
| `marks_submissions` | `(id)` | `uq_marks_submissions_1(batch_id,submission_no)`; `uq_marks_submissions_2(batch_id,draft_revision)`; `uq_marks_submissions_3(id,batch_id)` |
| `submitted_marks` | `(id)` | `uq_submitted_marks_1(submission_id,marks_entry_id)`; `uq_submitted_marks_2(id,participant_subject_id)` |
| `grading_policies` | `(id)` | `uq_grading_policies_1(name,version)` |
| `grading_bands` | `(id)` | `uq_grading_bands_1(grading_policy_id,lower_percent)`; `uq_grading_bands_2(grading_policy_id,grade_code)` |
| `result_runs` | `(id)` | `uq_result_runs_1(exam_class_id,run_no)`; `uq_result_runs_2(exam_class_id,source_revision,grading_policy_id,calculation_version)`; `uq_result_runs_3(request_key)`; `uq_result_runs_4(id,exam_class_id)` |
| `student_results` | `(id)` | `uq_student_results_1(result_run_id,participant_id)`; `uq_student_results_2(id,participant_id)`; `uq_student_results_3(id,result_run_id)` |
| `subject_results` | `(id)` | `uq_subject_results_1(student_result_id,participant_subject_id)` |
| `publications` | `(id)` | `uq_publications_1(result_run_id)`; `uq_publications_2(id,exam_class_id)` |
| `result_lookup_keys` | `(id)` | `uq_result_lookup_keys_1(key_version,lookup_digest)`; `uq_result_lookup_keys_2(publication_id,student_result_id,key_version)` |
| `result_access_grants` | `(id)` | `uq_result_access_grants_1(token_digest)` |
| `marks_imports` | `(id)` | `uq_marks_imports_1(requested_by,request_key)` |
| `audit_events` | `(id)` | None beyond PK |
| `password_reset_tokens` | `(email)` | None beyond PK |
| `sessions` | `(id)` | None beyond PK |
| `cache` | `(key)` | None beyond PK |
| `cache_locks` | `(key)` | None beyond PK |
| `jobs` | `(id)` | None beyond PK |
| `job_batches` | `(id)` | None beyond PK |
| `failed_jobs` | `(id)` | `failed_jobs_uuid_unique(uuid)` |

## 3. Final foreign-key matrix

Names are stable `fk_<table>_<ordinal>`. All UPDATE actions RESTRICT; DELETE action
is explicit below. Exact FK types/collations and supporting indices are in B01.2.
No academic CASCADE or SET NULL. Framework session/grant cleanup is the only CASCADE.

| Name | Child columns | Target PK/UQ | DELETE |
| --- | --- | --- | --- |
| `fk_teachers_1` | `teachers(user_id)` | `users(id)` | RESTRICT |
| `fk_class_offerings_1` | `class_offerings(session_id)` | `academic_sessions(id)` | RESTRICT |
| `fk_class_offerings_2` | `class_offerings(class_id)` | `classes(id)` | RESTRICT |
| `fk_cohorts_1` | `cohorts(class_offering_id)` | `class_offerings(id)` | RESTRICT |
| `fk_cohorts_2` | `cohorts(section_id)` | `sections(id)` | RESTRICT |
| `fk_cohorts_3` | `cohorts(active_offering_id,active_mode)` | `class_offerings(id,section_mode)` | RESTRICT |
| `fk_subject_offerings_1` | `subject_offerings(class_offering_id)` | `class_offerings(id)` | RESTRICT |
| `fk_subject_offerings_2` | `subject_offerings(subject_id)` | `subjects(id)` | RESTRICT |
| `fk_roll_allocations_1` | `roll_allocations(cohort_id)` | `cohorts(id)` | RESTRICT |
| `fk_roll_allocations_2` | `roll_allocations(student_id)` | `students(id)` | RESTRICT |
| `fk_roll_allocations_3` | `roll_allocations(allocated_by)` | `users(id)` | RESTRICT |
| `fk_enrollments_1` | `enrollments(student_id)` | `students(id)` | RESTRICT |
| `fk_enrollments_2` | `enrollments(class_offering_id,session_id)` | `class_offerings(id,session_id)` | RESTRICT |
| `fk_enrollments_3` | `enrollments(cohort_id,class_offering_id)` | `cohorts(id,class_offering_id)` | RESTRICT |
| `fk_enrollments_4` | `enrollments(roll_allocation_id,cohort_id,student_id)` | `roll_allocations(id,cohort_id,student_id)` | RESTRICT |
| `fk_enrollments_5` | `enrollments(previous_enrollment_id)` | `enrollments(id)` | RESTRICT |
| `fk_enrollments_6` | `enrollments(confirmed_by)` | `users(id)` | RESTRICT |
| `fk_enrollment_subject_choices_1` | `enrollment_subject_choices(enrollment_id,class_offering_id)` | `enrollments(id,class_offering_id)` | RESTRICT |
| `fk_enrollment_subject_choices_2` | `enrollment_subject_choices(subject_offering_id,class_offering_id)` | `subject_offerings(id,class_offering_id)` | RESTRICT |
| `fk_enrollment_subject_choices_3` | `enrollment_subject_choices(selected_by)` | `users(id)` | RESTRICT |
| `fk_teacher_assignments_1` | `teacher_assignments(teacher_id)` | `teachers(id)` | RESTRICT |
| `fk_teacher_assignments_2` | `teacher_assignments(cohort_id,class_offering_id)` | `cohorts(id,class_offering_id)` | RESTRICT |
| `fk_teacher_assignments_3` | `teacher_assignments(subject_offering_id,class_offering_id)` | `subject_offerings(id,class_offering_id)` | RESTRICT |
| `fk_teacher_assignments_4` | `teacher_assignments(assigned_by)` | `users(id)` | RESTRICT |
| `fk_examinations_1` | `examinations(session_id)` | `academic_sessions(id)` | RESTRICT |
| `fk_examinations_2` | `examinations(exam_type_id)` | `exam_types(id)` | RESTRICT |
| `fk_exam_classes_1` | `exam_classes(exam_id,session_id)` | `examinations(id,session_id)` | RESTRICT |
| `fk_exam_classes_2` | `exam_classes(class_offering_id,session_id)` | `class_offerings(id,session_id)` | RESTRICT |
| `fk_exam_classes_3` | `exam_classes(grading_policy_id)` | `grading_policies(id)` | RESTRICT |
| `fk_exam_classes_4` | `exam_classes(roster_confirmed_by)` | `users(id)` | RESTRICT |
| `fk_exam_classes_5` | `exam_classes(current_publication_id,id)` | `publications(id,exam_class_id)` | RESTRICT |
| `fk_exam_subjects_1` | `exam_subjects(exam_class_id,class_offering_id)` | `exam_classes(id,class_offering_id)` | RESTRICT |
| `fk_exam_subjects_2` | `exam_subjects(subject_offering_id,class_offering_id)` | `subject_offerings(id,class_offering_id)` | RESTRICT |
| `fk_exam_schedules_1` | `exam_schedules(exam_subject_id)` | `exam_subjects(id)` | RESTRICT |
| `fk_exam_participants_1` | `exam_participants(recorded_by)` | `users(id)` | RESTRICT |
| `fk_exam_participants_2` | `exam_participants(exam_class_id,exam_id,class_offering_id)` | `exam_classes(id,exam_id,class_offering_id)` | RESTRICT |
| `fk_exam_participants_3` | `exam_participants(enrollment_id,student_id,class_offering_id,cohort_id)` | `enrollments(id,student_id,class_offering_id,cohort_id)` | RESTRICT |
| `fk_participant_symbols_1` | `participant_symbols(participant_id)` | `exam_participants(id)` | RESTRICT |
| `fk_participant_symbols_2` | `participant_symbols(allocated_by)` | `users(id)` | RESTRICT |
| `fk_participant_subjects_1` | `participant_subjects(participant_id,exam_class_id,class_offering_id,cohort_id)` | `exam_participants(id,exam_class_id,class_offering_id,cohort_id)` | RESTRICT |
| `fk_participant_subjects_2` | `participant_subjects(exam_subject_id,exam_class_id,class_offering_id)` | `exam_subjects(id,exam_class_id,class_offering_id)` | RESTRICT |
| `fk_participant_subjects_3` | `participant_subjects(choice_id)` | `enrollment_subject_choices(id)` | RESTRICT |
| `fk_marks_batches_1` | `marks_batches(exam_subject_id,exam_class_id,class_offering_id)` | `exam_subjects(id,exam_class_id,class_offering_id)` | RESTRICT |
| `fk_marks_batches_2` | `marks_batches(cohort_id,class_offering_id)` | `cohorts(id,class_offering_id)` | RESTRICT |
| `fk_marks_batches_3` | `marks_batches(current_submission_id,id)` | `marks_submissions(id,batch_id)` | RESTRICT |
| `fk_marks_entries_1` | `marks_entries(batch_id,exam_subject_id,cohort_id)` | `marks_batches(id,exam_subject_id,cohort_id)` | RESTRICT |
| `fk_marks_entries_2` | `marks_entries(participant_subject_id,exam_subject_id,cohort_id)` | `participant_subjects(id,exam_subject_id,cohort_id)` | RESTRICT |
| `fk_marks_entries_3` | `marks_entries(created_by)` | `users(id)` | RESTRICT |
| `fk_marks_entries_4` | `marks_entries(created_assignment_id)` | `teacher_assignments(id)` | RESTRICT |
| `fk_marks_entries_5` | `marks_entries(last_modified_by)` | `users(id)` | RESTRICT |
| `fk_marks_submissions_1` | `marks_submissions(batch_id)` | `marks_batches(id)` | RESTRICT |
| `fk_marks_submissions_2` | `marks_submissions(submitted_by)` | `users(id)` | RESTRICT |
| `fk_marks_submissions_3` | `marks_submissions(reviewed_by)` | `users(id)` | RESTRICT |
| `fk_submitted_marks_1` | `submitted_marks(submission_id,batch_id)` | `marks_submissions(id,batch_id)` | RESTRICT |
| `fk_submitted_marks_2` | `submitted_marks(marks_entry_id,participant_subject_id,batch_id)` | `marks_entries(id,participant_subject_id,batch_id)` | RESTRICT |
| `fk_submitted_marks_3` | `submitted_marks(author_id)` | `users(id)` | RESTRICT |
| `fk_submitted_marks_4` | `submitted_marks(last_editor_id)` | `users(id)` | RESTRICT |
| `fk_grading_policies_1` | `grading_policies(approved_by)` | `users(id)` | RESTRICT |
| `fk_grading_bands_1` | `grading_bands(grading_policy_id)` | `grading_policies(id)` | RESTRICT |
| `fk_result_runs_1` | `result_runs(exam_class_id)` | `exam_classes(id)` | RESTRICT |
| `fk_result_runs_2` | `result_runs(grading_policy_id)` | `grading_policies(id)` | RESTRICT |
| `fk_result_runs_3` | `result_runs(processed_by)` | `users(id)` | RESTRICT |
| `fk_result_runs_4` | `result_runs(verified_by)` | `users(id)` | RESTRICT |
| `fk_student_results_1` | `student_results(result_run_id,exam_class_id)` | `result_runs(id,exam_class_id)` | RESTRICT |
| `fk_student_results_2` | `student_results(participant_id,exam_class_id)` | `exam_participants(id,exam_class_id)` | RESTRICT |
| `fk_subject_results_1` | `subject_results(student_result_id,participant_id)` | `student_results(id,participant_id)` | RESTRICT |
| `fk_subject_results_2` | `subject_results(participant_subject_id,participant_id)` | `participant_subjects(id,participant_id)` | RESTRICT |
| `fk_subject_results_3` | `subject_results(submitted_mark_id,participant_subject_id)` | `submitted_marks(id,participant_subject_id)` | RESTRICT |
| `fk_subject_results_4` | `subject_results(threshold_band_id)` | `grading_bands(id)` | RESTRICT |
| `fk_publications_1` | `publications(result_run_id,exam_class_id)` | `result_runs(id,exam_class_id)` | RESTRICT |
| `fk_publications_2` | `publications(supersedes_publication_id,exam_class_id)` | `publications(id,exam_class_id)` | RESTRICT |
| `fk_publications_3` | `publications(published_by)` | `users(id)` | RESTRICT |
| `fk_result_lookup_keys_1` | `result_lookup_keys(publication_id)` | `publications(id)` | RESTRICT |
| `fk_result_lookup_keys_2` | `result_lookup_keys(student_result_id)` | `student_results(id)` | RESTRICT |
| `fk_result_access_grants_1` | `result_access_grants(session_id)` | `sessions(id)` | CASCADE |
| `fk_result_access_grants_2` | `result_access_grants(publication_id)` | `publications(id)` | RESTRICT |
| `fk_result_access_grants_3` | `result_access_grants(student_result_id)` | `student_results(id)` | RESTRICT |
| `fk_result_access_grants_4` | `result_access_grants(student_id)` | `students(id)` | RESTRICT |
| `fk_marks_imports_1` | `marks_imports(batch_id)` | `marks_batches(id)` | RESTRICT |
| `fk_marks_imports_2` | `marks_imports(requested_by)` | `users(id)` | RESTRICT |
| `fk_marks_imports_3` | `marks_imports(cancelled_by)` | `users(id)` | RESTRICT |
| `fk_audit_events_1` | `audit_events(actor_id)` | `users(id)` | RESTRICT |
| `fk_sessions_1` | `sessions(user_id)` | `users(id)` | CASCADE |

## 4. Final named CHECK matrix

All expressions are ENFORCED same-row predicates. SQL CHECK permits UNKNOWN, so
nullable logic below uses explicit IS NULL/IS NOT NULL; NOT NULL/type constraints
still apply. No expression references an AUTO_INCREMENT id or a different table.
Actor/role/parent/readiness couplings remain TX guards, not unsupported join checks.
Implementation must preserve exact expression grouping and quote identifiers in
migration DDL. These expressions have been reviewed structurally, not executed.

| CHECK name | Table | Predicate |
| --- | --- | --- |
| `ck_users_must_change_password` | `users` | `must_change_password IN (0,1)` |
| `ck_classes_is_active` | `classes` | `is_active IN (0,1)` |
| `ck_sections_is_active` | `sections` | `is_active IN (0,1)` |
| `ck_subjects_is_active` | `subjects` | `is_active IN (0,1)` |
| `ck_subject_offerings_is_active` | `subject_offerings` | `is_active IN (0,1)` |
| `ck_exam_types_is_active` | `exam_types` | `is_active IN (0,1)` |
| `ck_participant_symbols_is_current` | `participant_symbols` | `is_current IN (0,1)` |
| `ck_participant_subjects_is_applicable` | `participant_subjects` | `is_applicable IN (0,1)` |
| `ck_marks_entries_theory_absent` | `marks_entries` | `theory_absent IN (0,1)` |
| `ck_marks_entries_practical_absent` | `marks_entries` | `practical_absent IN (0,1)` |
| `ck_submitted_marks_theory_absent` | `submitted_marks` | `theory_absent IN (0,1)` |
| `ck_submitted_marks_practical_absent` | `submitted_marks` | `practical_absent IN (0,1)` |
| `ck_grading_bands_upper_inclusive` | `grading_bands` | `upper_inclusive IN (0,1)` |
| `ck_grading_bands_is_ng` | `grading_bands` | `is_ng IN (0,1)` |
| `ck_result_runs_rank_ready` | `result_runs` | `rank_ready IN (0,1)` |
| `ck_subject_results_component_passed` | `subject_results` | `component_passed IN (0,1)` |
| `ck_school_profile_singleton` | `school_profile` | `id = 1` |
| `ck_school_profile_revision` | `school_profile` | `profile_revision >= 1` |
| `ck_users_role` | `users` | `role IN ('Admin','Teacher')` |
| `ck_users_status` | `users` | `status IN ('Active','Disabled')` |
| `ck_users_username_format` | `users` | `REGEXP_LIKE(username,'^[!-?A-~]{3,50}$','c') AND username = LOWER(username) COLLATE utf8mb4_bin` |
| `ck_users_email_namespace` | `users` | `email IS NULL OR (LOCATE('@',email) > 1 AND CHAR_LENGTH(email)=CHAR_LENGTH(TRIM(email)) AND email = LOWER(email) COLLATE utf8mb4_bin)` |
| `ck_users_auth_version` | `users` | `auth_version >= 1` |
| `ck_teachers_code` | `teachers` | `REGEXP_LIKE(teacher_code,'^TCH[0-9]{4}$','c') AND SUBSTRING(teacher_code,4) <> '0000'` |
| `ck_teachers_dates` | `teachers` | `dob <= joining_date` |
| `ck_teachers_employment_status` | `teachers` | `employment_status IN ('Active','OnLeave','Left','Retired')` |
| `ck_students_code` | `students` | `REGEXP_LIKE(student_code,'^ST[0-9]{6}$','c') AND SUBSTRING(student_code,3) <> '000000'` |
| `ck_students_dates` | `students` | `dob <= admission_date` |
| `ck_students_status` | `students` | `status IN ('Active','Archived')` |
| `ck_students_revision` | `students` | `identity_revision >= 1` |
| `ck_academic_sessions_status` | `academic_sessions` | `status IN ('Planned','Active','Completed','Archived')` |
| `ck_academic_sessions_dates` | `academic_sessions` | `ends_on >= starts_on` |
| `ck_class_offerings_status` | `class_offerings` | `status IN ('Active','Closed')` |
| `ck_class_offerings_section_mode` | `class_offerings` | `section_mode IN ('Sectionless','Sectioned')` |
| `ck_cohorts_status` | `cohorts` | `status IN ('Active','Closed')` |
| `ck_subjects_canonical` | `subjects` | `CHAR_LENGTH(TRIM(code)) > 0 AND CHAR_LENGTH(code)=CHAR_LENGTH(TRIM(code)) AND code = UPPER(code) COLLATE utf8mb4_bin` |
| `ck_subject_offerings_requirement_kind` | `subject_offerings` | `requirement_kind IN ('Compulsory','Optional')` |
| `ck_subject_offerings_credits` | `subject_offerings` | `credit_hours > 0` |
| `ck_roll_allocations_allocation_mode` | `roll_allocations` | `allocation_mode IN ('Manual','Automatic')` |
| `ck_roll_allocations_roll_format` | `roll_allocations` | `REGEXP_LIKE(roll_number,'^[1-9][0-9]{0,3}$','c')` |
| `ck_enrollments_change_kind` | `enrollments` | `change_kind IN ('Entry','Transfer','Promotion','Repeat','Reentry')` |
| `ck_enrollments_status` | `enrollments` | `status IN ('Pending','Active','Transferred','Promoted','Repeated','Graduated','Withdrawn','Completed','Cancelled')` |
| `ck_enrollments_dates` | `enrollments` | `ends_on IS NULL OR ends_on >= starts_on` |
| `ck_enrollments_active_dates` | `enrollments` | `status <> 'Active' OR ends_on IS NULL` |
| `ck_enrollments_terminal_dates` | `enrollments` | `status IN ('Pending','Active') OR ends_on IS NOT NULL` |
| `ck_enrollments_revision` | `enrollments` | `revision >= 1` |
| `ck_enrollments_reason` | `enrollments` | `CHAR_LENGTH(TRIM(change_reason)) > 0` |
| `ck_enrollment_subject_choices_dates` | `enrollment_subject_choices` | `ended_at IS NULL OR ended_at >= selected_at` |
| `ck_teacher_assignments_status` | `teacher_assignments` | `status IN ('Planned','Active','Ended','Cancelled')` |
| `ck_teacher_assignments_dates` | `teacher_assignments` | `ends_at IS NULL OR ends_at > starts_at` |
| `ck_teacher_assignments_reason` | `teacher_assignments` | `CHAR_LENGTH(TRIM(reason)) > 0` |
| `ck_identifier_sequences_kind` | `identifier_sequences` | `kind IN ('Student','Teacher','Examination','Symbol','Roll')` |
| `ck_identifier_sequences_positive` | `identifier_sequences` | `next_number >= 1` |
| `ck_examinations_code` | `examinations` | `REGEXP_LIKE(code,'^EXM[0-9]{6}$','c') AND SUBSTRING(code,4) <> '000000'` |
| `ck_examinations_dates` | `examinations` | `ends_on >= starts_on` |
| `ck_examinations_year` | `examinations` | `symbol_bs_year BETWEEN 1000 AND 9999` |
| `ck_examinations_revision` | `examinations` | `revision >= 1` |
| `ck_examinations_status` | `examinations` | `status IN ('Draft','Scheduled','In Progress','Marks Entry','Processing','Completed','Archived')` |
| `ck_exam_classes_versions` | `exam_classes` | `configuration_revision >= 1 AND roster_revision >= 1 AND source_revision >= 1 AND grant_epoch >= 1` |
| `ck_exam_subjects_requirement_kind` | `exam_subjects` | `requirement_kind IN ('Compulsory','Optional')` |
| `ck_exam_subjects_credits_revision` | `exam_subjects` | `credit_hours > 0 AND revision >= 1` |
| `ck_exam_subjects_has_component` | `exam_subjects` | `theory_max IS NOT NULL OR practical_max IS NOT NULL` |
| `ck_exam_subjects_theory` | `exam_subjects` | `(theory_max IS NULL AND theory_pass IS NULL) OR (theory_max IS NOT NULL AND theory_pass IS NOT NULL AND theory_max > 0 AND theory_pass BETWEEN 0 AND theory_max)` |
| `ck_exam_subjects_practical` | `exam_subjects` | `(practical_max IS NULL AND practical_pass IS NULL) OR (practical_max IS NOT NULL AND practical_pass IS NOT NULL AND practical_max > 0 AND practical_pass BETWEEN 0 AND practical_max)` |
| `ck_exam_schedules_dates` | `exam_schedules` | `ends_at > starts_at AND revision >= 1` |
| `ck_exam_participants_roster_status` | `exam_participants` | `roster_status IN ('Included','Excluded')` |
| `ck_exam_participants_reason_revision` | `exam_participants` | `CHAR_LENGTH(TRIM(reason)) > 0 AND roster_revision >= 1` |
| `ck_participant_symbols_allocation_mode` | `participant_symbols` | `allocation_mode IN ('Manual','Automatic')` |
| `ck_participant_symbols_symbol_format` | `participant_symbols` | `REGEXP_LIKE(symbol,'^[A-Z0-9-]{1,30}$','c')` |
| `ck_participant_symbols_automatic` | `participant_symbols` | `allocation_mode <> 'Automatic' OR (allocation_bs_year IS NOT NULL AND allocation_bs_year BETWEEN 1000 AND 9999 AND REGEXP_LIKE(symbol,'^[0-9]{10}$','c') AND LEFT(symbol,4)=CAST(allocation_bs_year AS CHAR) AND RIGHT(symbol,6) <> '000000')` |
| `ck_participant_subjects_excluded_reason` | `participant_subjects` | `is_applicable=1 OR (reason IS NOT NULL AND CHAR_LENGTH(TRIM(reason)) > 0)` |
| `ck_marks_batches_status` | `marks_batches` | `status IN ('Pending','Draft','Submitted','Returned','Verified')` |
| `ck_marks_batches_revision` | `marks_batches` | `draft_revision >= 1` |
| `ck_marks_entries_theory_nonnegative` | `marks_entries` | `theory_mark IS NULL OR theory_mark >= 0` |
| `ck_marks_entries_theory_absence` | `marks_entries` | `theory_absent=0 OR theory_mark IS NULL` |
| `ck_marks_entries_practical_nonnegative` | `marks_entries` | `practical_mark IS NULL OR practical_mark >= 0` |
| `ck_marks_entries_practical_absence` | `marks_entries` | `practical_absent=0 OR practical_mark IS NULL` |
| `ck_submitted_marks_theory_nonnegative` | `submitted_marks` | `theory_mark IS NULL OR theory_mark >= 0` |
| `ck_submitted_marks_theory_absence` | `submitted_marks` | `theory_absent=0 OR theory_mark IS NULL` |
| `ck_submitted_marks_practical_nonnegative` | `submitted_marks` | `practical_mark IS NULL OR practical_mark >= 0` |
| `ck_submitted_marks_practical_absence` | `submitted_marks` | `practical_absent=0 OR practical_mark IS NULL` |
| `ck_marks_entries_revision` | `marks_entries` | `revision >= 1` |
| `ck_marks_submissions_status` | `marks_submissions` | `status IN ('Submitted','Returned','Verified')` |
| `ck_marks_submissions_versions` | `marks_submissions` | `submission_no >= 1 AND draft_revision >= 1` |
| `ck_marks_submissions_review` | `marks_submissions` | `((status='Submitted' AND reviewed_at IS NULL) OR (status IN ('Returned','Verified') AND reviewed_at IS NOT NULL)) AND (status <> 'Returned' OR (review_reason IS NOT NULL AND CHAR_LENGTH(TRIM(review_reason)) > 0))` |
| `ck_grading_policies_status` | `grading_policies` | `status IN ('Draft','Active','Retired')` |
| `ck_grading_policies_contract` | `grading_policies` | `version >= 1 AND rounding_mode='HALF_UP' AND display_places=2` |
| `ck_grading_bands_bounds` | `grading_bands` | `lower_percent >= 0 AND lower_percent < upper_percent AND upper_percent <= 100` |
| `ck_grading_bands_top` | `grading_bands` | `(upper_inclusive=1 AND upper_percent=100) OR (upper_inclusive=0 AND upper_percent<100)` |
| `ck_grading_bands_points` | `grading_bands` | `(is_ng=1 AND grade_point IS NULL) OR (is_ng=0 AND grade_point IS NOT NULL AND grade_point>=0)` |
| `ck_result_runs_status` | `result_runs` | `status IN ('Running','Complete','Failed')` |
| `ck_result_runs_versions` | `result_runs` | `run_no>=1 AND source_revision>=1 AND configuration_revision>=1 AND roster_revision>=1` |
| `ck_result_runs_verification` | `result_runs` | `(verified_at IS NULL AND verified_source_revision IS NULL) OR (verified_at IS NOT NULL AND verified_source_revision IS NOT NULL AND status='Complete')` |
| `ck_student_results_result_status` | `student_results` | `result_status IN ('Pass','NG','Incomplete','Invalid')` |
| `ck_subject_results_result_status` | `subject_results` | `result_status IN ('Pass','NG','Incomplete','Invalid')` |
| `ck_student_results_totals` | `student_results` | `(applicable_max_total IS NULL OR applicable_max_total>0) AND (obtained_total IS NULL OR obtained_total>=0) AND (obtained_total IS NULL OR applicable_max_total IS NULL OR obtained_total<=applicable_max_total)` |
| `ck_student_results_percentage` | `student_results` | `percentage_display IS NULL OR percentage_display BETWEEN 0 AND 100` |
| `ck_student_results_gpa` | `student_results` | `(weighted_grade_sum IS NULL OR weighted_grade_sum>=0) AND (credit_sum IS NULL OR credit_sum>0) AND (gpa_display IS NULL OR gpa_display>=0)` |
| `ck_student_results_ng_gpa` | `student_results` | `result_status <> 'NG' OR gpa_display IS NULL` |
| `ck_student_results_rank` | `student_results` | `(rank_number IS NULL) OR (rank_number>=1 AND result_status='Pass' AND comparability_signature IS NOT NULL)` |
| `ck_student_results_complete` | `student_results` | `result_status NOT IN ('Pass','NG') OR (applicable_max_total IS NOT NULL AND obtained_total IS NOT NULL AND percentage_display IS NOT NULL)` |
| `ck_subject_results_totals` | `subject_results` | `subject_max>0 AND (subject_obtained IS NULL OR subject_obtained BETWEEN 0 AND subject_max)` |
| `ck_subject_results_ng_points` | `subject_results` | `result_status <> 'NG' OR grade_point IS NULL` |
| `ck_publications_reason` | `publications` | `CHAR_LENGTH(TRIM(reason))>0` |
| `ck_result_lookup_keys_revision` | `result_lookup_keys` | `identity_revision>=1` |
| `ck_result_access_grants_time` | `result_access_grants` | `expires_at = DATE_ADD(issued_at, INTERVAL 15 MINUTE) AND identity_revision>=1 AND grant_epoch>=1` |
| `ck_marks_imports_limits` | `marks_imports` | `size_bytes>0 AND size_bytes<=5000000 AND row_count<=1000` |
| `ck_marks_imports_status` | `marks_imports` | `status IN ('Uploaded','Validated','Rejected','Applied','Expired','Cancelled')` |
| `ck_marks_imports_cancelled` | `marks_imports` | `(status='Cancelled' AND cancelled_at IS NOT NULL AND applied_at IS NULL) OR (status<>'Cancelled' AND cancelled_at IS NULL)` |
| `ck_marks_imports_applied` | `marks_imports` | `(status='Applied' AND applied_at IS NOT NULL AND cancelled_at IS NULL) OR (status<>'Applied' AND applied_at IS NULL)` |
| `ck_marks_imports_cleanup` | `marks_imports` | `delete_after <= DATE_ADD(created_at,INTERVAL 24 HOUR) AND delete_after>=created_at` |
| `ck_audit_events_actor_kind` | `audit_events` | `actor_kind IN ('Staff','System')` |
| `ck_student_results_pass_gpa` | `student_results` | `result_status <> 'Pass' OR (weighted_grade_sum IS NOT NULL AND credit_sum IS NOT NULL AND gpa_display IS NOT NULL)` |
| `ck_subject_results_complete_grade` | `subject_results` | `(result_status NOT IN ('Pass','NG')) OR (subject_obtained IS NOT NULL AND grade_code IS NOT NULL AND ((result_status='NG' AND grade_code='NG' AND grade_point IS NULL) OR (result_status='Pass' AND grade_code<>'NG' AND grade_point IS NOT NULL AND component_passed=1)))` |

### B01.5 aligned dictionary predicates (114 baseline + 10 = 124)

These are already-required dictionary/decision couplings, not new thresholds,
calculation rules or workflow exceptions. B01.5 aligns their names explicitly:

| CHECK name | Table | Predicate |
| --- | --- | --- |
| `ck_audit_events_staff_actor` | `audit_events` | `actor_kind<>'Staff' OR actor_id IS NOT NULL` |
| `ck_exam_classes_confirmation_pair` | `exam_classes` | `(roster_confirmed_by IS NULL) = (roster_confirmed_at IS NULL)` |
| `ck_exam_participants_roll_snapshot` | `exam_participants` | `roll_snapshot IS NULL OR REGEXP_LIKE(roll_snapshot,'^[1-9][0-9]{0,3}$','c')` |
| `ck_grading_bands_ng_code` | `grading_bands` | `is_ng = (grade_code='NG')` |
| `ck_marks_imports_cancel_actor_pair` | `marks_imports` | `(cancelled_by IS NULL) = (cancelled_at IS NULL)` |
| `ck_marks_imports_versions` | `marks_imports` | `expected_draft_revision>=1 AND expected_configuration_revision>=1 AND expected_roster_revision>=1` |
| `ck_marks_submissions_review_pair` | `marks_submissions` | `(reviewed_by IS NULL) = (reviewed_at IS NULL)` |
| `ck_result_runs_verification_actor` | `result_runs` | `(verified_by IS NULL) = (verified_at IS NULL)` |
| `ck_result_runs_verified_source` | `result_runs` | `verified_source_revision IS NULL OR verified_source_revision=source_revision` |
| `ck_student_results_unfinished_gpa` | `student_results` | `result_status NOT IN ('Incomplete','Invalid') OR gpa_display IS NULL` |

Temporary NULL-pointer CHECKs used during dependency staging are absent once the
scoped current-submission/current-publication FKs exist; they are not final schema
predicates. Retain the FK protections and data-preserving rollback guards.

Tables without a named predicate above rely on PK/UQ/FK/types/nullability and explicit
TX/IMM contracts; this is intentional, not an implicit CHECK that reads parent data.

### B02.2 temporary-password expiry

| CHECK name | Table | Predicate |
| --- | --- | --- |
| `ck_users_temporary_expiry` | `users` | `must_change_password=1 OR temporary_password_expires_at IS NULL` |

Expiry comparison with the current UTC instant is a service/middleware rule, not a
time-dependent CHECK. Temporary NULL expiry is retained for pre-existing accounts but
fails authentication closed. A successful permanent change clears expiry atomically.

## 5. Conditional uniqueness and composite alignment

| Rule | Required structural enforcement | Transaction enforcement |
| --- | --- | --- |
| One Active session | UQ(academic_sessions.active_guard), generated 1 for Active else NULL | Lock school_profile row, close/activate atomically. |
| One Active enrollment/student/session | UQ(session_id,active_student_id), generated student_id for Active | Lock student and affected session/offering/cohorts; close/create segments together. |
| One Active teacher/scope | UQ(cohort_id,subject_offering_id,active_guard) | Lock cohort/offering; verify effective intervals including Planned records. |
| Sectionless identity | UQ(class_offering_id,section_key), generated COALESCE(section_id,0) | Never accept supplied internal ID 0; no synthetic default section. |
| No mixed active modes | cohorts(active_offering_id,active_mode) → class_offerings(id,section_mode) | Close old Active cohorts, switch mode, activate target cohorts and transfer active enrollment segments in one transaction. Closed historical rows have NULL conditional FK and remain unchanged. |
| One student participation per exam | UQ(exam_id,student_id) | Parent composite FKs prove matching exam/class and enrollment/student/cohort; a transfer never grants second participation. |
| Roll/symbol retirement | UQ(cohort_id,roll_number), global UQ(symbol), current symbol guard | Keep retired reservations, reasoned correction, forward-only counters, confirmed BS year lock. |

Explicit same-order composite keys—not just individual FKs—align session/class
offerings, cohorts, enrollment/student, exam classes, participant subjects, batch
marks, submitted values and result/publication pointers. Every FK target in section 3
is a complete declared PK/UQ; no prefix/non-unique target is used. Nullable references
are allowed only for the documented not-yet-ready/optional state.

A composite FK does NOT establish account role, assignment time, optional-choice
ownership, applicable-subject completeness or a verified source. TX must additionally
join choice → enrollment/subject and verify participant-subject applicability against
the frozen roster. The current publication/result/student association is checked at
every lookup/grant/download, even where individual IDs already have valid FKs.

## 6. Transactions and consistent lock order

Plan all affected rows before writing. Use this single lock order, skipping unused
tiers and sorting numeric IDs inside each table (sequence keys lexically):

1. school_profile singleton when switching Active sessions, provisioning/last-admin work.
2. users, then students (all affected permanent students, ascending ID).
3. academic_sessions, class_offerings, cohorts, subject_offerings, teacher_assignments.
4. examinations, exam_classes, exam_subjects, exam_participants, participant_subjects.
5. marks_batches, then marks_entries.
6. identifier_sequences by (kind,scope_key); use uniqueness-safe create/lock for absent row.
7. marks_submissions/submitted_marks, result_runs/results/publications, lookup keys,
   imports/grants and audit events as needed.

Do not acquire an earlier-tier row after holding a later tier. If a scope plan changes,
roll back, recompute and retry the whole transaction with bounded deadlock/serialization
handling. Revalidate the plan after locks: pre-read IDs are not an authorization/readiness
decision. New child rows may be inserted after their parents/sequence are locked; this
does not authorize locking a previously existing parent out of order. No external
file parsing, PDF generation, email, backup copy or user confirmation inside SQL locks.

| Operation | Atomic boundary and required proof |
| --- | --- |
| Provision/reset/disable | Admin authorization; lock affected account(s), school row for last-admin decisions. Hash temporary password through Laravel, first-change flag, auth_version increment/session deletion/remember rotation. Registered usernames/email canonical/disjoint/unique. Preserve profile/audit. |
| Session/mode conversion | Lock planned students/scopes in the fixed order; re-read Active enrollments, end original segments, close old cohorts, switch mode and create target segments/reservations. Audit reason/confirmation. No committed mixed mode or Active enrollment in newly closed cohort. Frozen rosters/authorship are never retargeted. |
| Assignment change | Revalidate Admin role, effective intervals and one Active teacher; end/create assignment with reason. Original mark author/assignment immutable. Cohort closure does not silently grant/cancel historical exam responsibility. |
| Identifier allocation | Lock exam/roster/cohort as applicable, then counter. Validate allowed range/current next value and target UQ, reserve target and advance counter in the same commit. First symbol also locks BS year. No precomputed MAX+1. |
| Manual draft/save | Live account/role/assignment/effective-time/exam/config checks; parent limits, applicability, absence and precision checks; expected row/batch revisions; persist rows/audit and increment draft/class-source revisions only for real changes. |
| Submit/return/reopen | Recheck complete applicable roster; copy immutable values/version, update batch pointer/state and audit. Admin return reason mandatory. Exceptional correction retains old verified evidence and starts a new controlled draft version; source verification becomes stale. |
| Import apply/cancel | Parse/preview privately outside transaction. Confirm against current role/scope/config/roster/identity/draft and import state under batch/row locks; validate every supplied row, apply all or none, no automatic submission. Cancellation locks import row and only changes Uploaded/Validated → Cancelled, never an Applied undo. |
| Class processing/review | Lock included students and class source/batches in order, use only current Verified snapshots; pin policy/config/roster/source versions and calculation contract. Reuse identical source/policy/calculation/request identity; stage all results, exact ranks and verify expected counts before Complete. Separate admin processed-result verification attests same source. |
| Publish/replace/withdraw | Recheck entire class readiness/current versions; backup checkpoint per approved operations; new immutable publication + current pointer + all accepted-key index rows + epoch + audit commit together. Withdraw requires admin/reason and clears pointer/index. Old authoritative revision remains until replacement/withdrawal commits. |
| Correct identity | Admin reason, lock student then affected publication/class scopes; preserve old snapshot, update current identity/revision, rekey all current indexes and invalidate grants. Old published DOB remains historical; corrected DOB is live lookup credential. |
| Grant/authorization | Check current identity/class/publication using current locking reads in the same order; bind one result/session, 15-minute expiry. Recheck before each response/PDF authorization; avoid a stale repeatable-read snapshot as authority. PDF rendering happens after authorization, outside long locks. |

UQs are the final conflict guard, not a replacement for transaction validation.
Catch a duplicate/deadlock as a conflict/retry, never overwrite someone else's row.
Use affected-row revision comparison to reject lost updates. Never disable
foreign_key_checks or use INSERT IGNORE/REPLACE to hide integrity failures.

## 7. Identifier and authentication contracts

- Canonical usernames: printable ASCII 3–50, lowercase, no whitespace/control/@.
  Registered email is canonical lowercase, optional blank → NULL, proper server-side
  email validation and containing @. At login choose email only when @ exists,
  username otherwise; no OR query across overlapping namespaces. Teacher contact
  email is official profile data, not an automatically registered login identifier.
- Student ST###### and Teacher TCH#### immutable global sequences; EXM###### is now
  a global Examination sequence too. Numeric suffix starts at 1, never recycled/reset.
  Validate exhaustion before reservation; do not wrap or widen formats silently.
- Symbol: explicit confirmed four-digit exam BS year + six annual digits for automatic
  allocation; global annual counter across exams. Manual canonical [A-Z0-9-]{1,30}.
  First symbol of either mode permanently locks exam year. Retired corrected symbols
  remain globally unique registry rows forever, not reusable free values.
  Set examinations.symbol_year_locked_at in that first allocation transaction;
  never clear it or change symbol_bs_year afterward, including after retirement.
- Roll: canonical [1-9][0-9]{0,3}, scoped by actual cohort including sectionless.
  NEW manual allocation cannot go below next_number; larger manual value advances
  to n+1. Automatic allocation never fills gaps. A student may reference their own
  earlier reservation, but another student cannot receive it.
- Counter scopes: Student/Teacher/Examination = global; Symbol = bs:YYYY; Roll =
  cohort:ID. An absent sequence row is inserted uniquely then locked/retried safely.
  Advance+reservation commit/rollback together. The value after the maximum can mark
  exhaustion, but never allocate it as a code.
- Last Active Admin cannot be disabled. No public registration/multi-role accounts;
  activated Teacher account must link one profile. All temporary/reset passwords are
  hashed, first-login change mandatory. No new role replacement/reverse-state endpoint
  is inferred from this design; unresolved service gates remain in document 19.

## 8. State transition and authorization matrix

| Resource | Authorized path | Guard |
| --- | --- | --- |
| Exam | Admin normal forward Draft → Scheduled → In Progress → Marks Entry → Processing → Completed → Archived | Valid dates/config/roster and current source. No unspecified skip/reverse transitions. |
| Batch draft | Assigned Teacher or explicitly authorized Admin: Pending/Returned → Draft; partial saves | Account Active/version current, teacher profile and effective assignment, applicable participant, editable exam; import/manual same limits. |
| Submission | Draft → Submitted | Complete applicable values or explicit absence, full roster, current revisions; immutable copied rows. |
| Review | Admin: Submitted → Returned or Verified | Return reason mandatory; record reviewer/time, lock Submitted/Verified. Teacher cannot review. |
| Exceptional correction | Authorized Admin controlled reopening of Verified batch | Reason/audit, original verified snapshot retained; new draft/submission version, invalidate affected source verification. No edit to published content. |
| Result run | Admin process Running → Complete/Failed, then separate result verification | Current Verified marks, complete all-section class/applicability, pinned policy/input and exact rank eligibility; no incomplete cohort publication. |
| Publication | Admin explicit initial publish, replacement or withdrawal | Complete verified current run/rank readiness; class-wide atomicity, mandatory reason, current pointer/epoch and audit. |
| Import | Authorized actor: Uploaded → Validated → Applied, or Rejected/Expired; Uploaded/Validated → Cancelled | Batch editable, fresh revisions, supplied-row atomicity, no submission. Cancelled terminal, no Applied undo. |
| Public result/PDF | Guest with exact exam/symbol/current-DOB lookup and per-result session grant | Current publication only, generic errors/rate limit; 15-minute token/session/identity/epoch guards. Own rank only. |
| Profile/identity | Admin official edits; Teacher read-only official profile, own password through real future auth service | Audited identity changes, no credential logging. Students are not accounts. |

### Approved Teacher roster projection

New owner approval permits permanent Student ID, full name, roll number, class and
section only for an authorized assigned roster. Symbol number requires an authorized
examination context. Subject applicability and marks information remain within the
assigned scope; class membership does not grant access to other-subject data.

Deny student DOB, address, guardian details, personal phone, email and private photo
paths; deny unrestricted student search, historical enrollment browsing and student
identity/enrollment mutations. Other unapproved student/result fields remain denied.
Use identical row/field restrictions for Excel outputs, including hidden data.
Revalidate authenticated Active account, auth_version, completed mandatory change,
linked Teacher, current effective assignment, resource scope and applicable roster
server-side on every request. Preview/export URLs or previously cached grants cannot
replace these checks; recheck at generation/download/apply as relevant.

This approval is documented, not an endpoint/policy implementation. Current raw
Student/Enrollment Teacher reads remain denied until authorized roster integration.
The functional-module permission and negative-test obligations are recorded in
[B03 closure/B04 plan](33-B03-FOUNDATION-CLOSURE-AND-B04-PLAN.md).

Authorization uses the confirmed exam roster, not a requirement that its original enrollment is still Active after transfer. Frozen participation remains valid; account/assignment/exam-state checks still apply.

A Returned flag alone does not authorize a teacher to bypass Completed/Archived
exam restrictions. Normal editable-phase corrections and audited exceptional Admin
corrections are distinct. Any additional late teacher correction/reverse-state
permission requires the still-unspecified exception policy; do not invent a bypass.

Student master status stays Active/Archived; enrollment histories carry transfer,
promotion/repeat/graduation/withdrawal/completion. No automatic translation from a
synthetic Inactive enrollment into a new backend identity status.

## 9. Immutable data protection

Foreign keys alone cannot enforce immutability. Later migrations must implement these
narrow trigger/privilege contracts in addition to application guards; **no trigger
has been created or tested now**:

| Object | Database trigger contract / permitted writes |
| --- | --- |
| submitted_marks | Reject UPDATE/DELETE after insertion. Submission corrections create a new version. |
| marks_submissions | Never change batch/version/draft/submission actor/time or copied values. Allow one authorized review transition from Submitted to Returned/Verified; preserve review history, forbid deletion. Actor authorization remains TX. |
| student_results / subject_results | Reject UPDATE/DELETE once parent run Complete or referenced by any publication; allow only unsealed staging while Running. Failed staging cleanup cannot touch historical Complete/published rows. |
| result_runs | Inputs/output identity/source/policy/manifest/snapshots immutable once Complete. Permit only first separately authorized verification metadata before publication; no re-verification overwrite. No delete of sealed/published runs. Source invalidation compares live revision, not overwriting old evidence. |
| publications | Append-only, no UPDATE/DELETE. Replacement/withdrawal affects class pointer/index/epoch and audit, not historical event/content. |
| audit_events / identifier reservations | Academic audit is append-only. Identifier strings/ownership cannot change or be deleted. A current symbol may transition is_current 1→0 once for audited pre-publication correction; retired symbols cannot reactivate. No normal purge/reassignment; retention gates do not authorize permanent-code reuse. |

Use separate privileged migration/restore credentials; application DB permissions do
not include schema alteration or bypass rights. Triggers are a future direct-SQL guard,
not a substitute for row locks, authorized actors or cryptographic checks. Session/
grant/cache/import-artifact cleanup is deliberately outside academic immutability.

## 10. Grading, comparability, publication and public access

NG dominates any applicable failed/absent component or NG percentage band. Every
selected applicable optional must pass. Absence contributes zero only to aggregate
numerator; missing remains missing and blocks required submission/publication.
Complete NG retains exact totals/percentage but no final GPA. Preserve approved
policy revision, threshold evidence, component source and school/identity snapshots.

Exact percentage = totals ratio; exact GPA = grade-point*credit sum / credit sum.
Compare exact ratios before HALF_UP 2-place display. Comparability uses versioned
canonical subject/config/credit/policy/calculation descriptor, deterministic sorting
and SHA-256 signature plus descriptor equality. Section/student/marks are excluded.
Actual Merge Sort and shared competition ranking are required, never manual rank edit.
Result Processing and HMAC lookup remain required; Binary Search/custom hash-table
claims are not introduced.

Only current Verified submission values enter a Complete class run. Separate
processed-result review must match live source_revision. Corrected data invalidates
unpublished verification and produces a new class run/ranking, not result edits.
Published NG is permitted when complete/verified; incomplete cohorts cannot receive
final ranking publication. Each screen/report/PDF/published XLSX pins the same current
publication/run. Old current remains until a replacement or explicit withdrawal commits. An all-NG class can be complete/rank-ready with no eligible ranks; rank readiness is completeness, not a requirement to have a passing student.

HMAC-SHA256 input is framed/versioned selected-exam identity, canonical symbol and
CURRENT corrected AD DOB; server secret/key versions are separate from SQL. Digest
UQ selects only a candidate. Recheck current pointer/result/student/identity/epoch;
no independent symbol/DOB existence disclosure. Key rotation stages new rows for
current publications, verifies coverage/revisions, switches accepted key set and
retires old derived rows/secrets safely. Publication changes update every accepted
key version atomically. No O(1) claim for the B-tree.

Grants store only random-token digest, session/publication/student-result/student
references, identity_revision, grant_epoch and 15-minute expiry. Relevant identity
correction rekeys current indices and invalidates old grants; snapshots remain
unchanged. Withdrawal/replacement bump epoch and replace/remove current index.
Every result/PDF authorization checks grant and live publication again; no public
predictable PDF storage. Expired grants removed within 24h.

## 11. Migration dependency order

No migrations are written/run. This is the required later dependency order:

1. Verify backups, real applied schema, existing rows, UTC connection settings and
   disposable test target. Reuse the eight Laravel tables; validate/backfill canonical
   username/email/roles before enforcing new non-null/UQs. Never recreate/reset users.
2. school_profile, extended users/sessions, teachers, students, sequences, audit.
3. Academic sessions/classes/sections/subjects; class_offerings (including mode UQ),
   cohorts with conditional STORED mode FK, subject_offerings, roll_allocations,
   enrollments (self lineage late if necessary), choices, teacher_assignments.
4. Grading policies/bands and exam types; examinations; exam_classes WITHOUT its
   current-publication FK; subject configuration/schedules/roster/symbols/applicability.
5. marks_batches WITHOUT current-submission FK; marks_entries; marks_submissions;
   submitted_marks; then add current-submission composite FK.
6. result_runs/student_results/subject_results; publications (self supersedes late);
   then class current-publication FK; lookup keys/grants/imports.
7. Add/validate supporting indices, supported CHECKs and immutable-trigger contracts;
   inspect SHOW CREATE TABLE/INFORMATION_SCHEMA on the disposable target. No permanent
   foreign_key_checks disable, no non-standard FK target relaxation, no aliases table.
8. Reverse dependencies for a reviewed rollback; no cascade-delete shortcut for
   academic history. Synthetic factories and controlled initial Admin provisioning
   are separate future work.

## 12. Safe local compatibility inspection

Read-only evidence from this task (no default database selected; no .env credentials
read, no schema/table creation, no migration/seed/application code):

| Observation | Result |
| --- | --- |
| mysql client / mysqld --version | Both 8.4.3, Win64 MySQL Community binaries under Laragon. |
| SELECT VERSION(), @@version_comment | Running server 8.4.3 / MySQL Community Server - GPL. |
| Default engine / SHOW ENGINES | InnoDB default, transactions/row locks/FKs available. |
| Character set / collation | utf8mb4 / utf8mb4_0900_ai_ci; utf8mb4_bin also present. |
| SQL mode | ONLY_FULL_GROUP_BY, STRICT_TRANS_TABLES, NO_ZERO_IN_DATE, NO_ZERO_DATE, ERROR_FOR_DIVISION_BY_ZERO, NO_ENGINE_SUBSTITUTION. |
| restrict_fk_on_non_standard_key | ON; every referenced target in this design is explicit PK/UQ. |
| Session / host time zone | SYSTEM / Nepal Standard Time. Future app connections MUST use UTC; nothing was changed here. |
| Scalar probes | JSON_VALID(valid JSON)=1; REGEXP_LIKE(EXM000001,expected regex)=1; exact DECIMAL ROUND(1.005,2)=1.01. |
| Not executed | CREATE/ALTER/INSERT/UPDATE/DELETE, generated-key/CHECK/FK/trigger enforcement, concurrency, migration/restore tests, named-timezone conversion or performance tests. |

The initial JSON probe was retried using stdin SQL to avoid shell quoting; the final
valid-JSON result above is the feature observation, not a claim that malformed input
was valid. No login secret was passed; client warnings from the no-password option
do not imply credentials were exposed. The inspection connected as local root without
a supplied password; future application/test configuration must use dedicated
least-privilege accounts, not reuse this inspection identity. No account was changed.

Compatibility requirements:
- Use STORED, not VIRTUAL, generated FK columns; explicit same-order referenced
  PK/UQ, identical signedness/types/character collation and no prefix references.
  RESTRICT actions are deliberate; never introduce SET NULL/CASCADE on stored
  generated/base-column business references. [MySQL 8.4 FK manual](https://dev.mysql.com/doc/refman/8.4/en/create-table-foreign-keys.html).
- CHECKs are named uniquely, enforced, deterministic and same-row, with explicit
  NULL handling; no AUTO_INCREMENT IDs, NOW(), subqueries or variables. Avoid
  propagating FK actions on checked columns. [MySQL 8.4 CHECK manual](https://dev.mysql.com/doc/refman/8.4/en/create-table-check-constraints.html).
- RESTRICT does not propagate changes. Review the specific action/CHECK interaction,
  not a blanket assumption that FKs prove all business predicates. [MySQL CHECK design notes](https://dev.mysql.com/worklog/task/?id=929).
- Keep utf8mb4 text with binary comparison where declared; do not cast strings to
  BINARY before REGEXP_LIKE. Input precision/canonicalization must be validated
  before SQL conversion even under strict mode. [MySQL regex manual](https://dev.mysql.com/doc/refman/8.4/en/regexp.html).

These capabilities are expected for the observed release; actual migration and
constraint/trigger syntax/enforcement remain acceptance gates on disposable MySQL.
No compatibility failure was confirmed by SELECT inspection. UTC connections and
future schema enforcement tests are still required; no global/server settings changed.

## 13. Required integrity test cases (not executed)

| ID | MySQL database / integration test |
| --- | --- |
| T01 | Duplicate Active sessions/enrollments/assignments fail, including simultaneous transactions and differing teachers/cohorts; historical NULL guards permit retained rows. |
| T02 | Duplicate sectionless cohorts fail; mixed Active sectioned/sectionless mode FK fails; conversion rollback restores former state and historical cohort/enrollment/roster IDs remain unchanged. |
| T03 | Every composite FK rejects a wrong session/class/subject/student/cohort/batch/submission/run/publication; explicit PK/UQ targets work with restrict_fk_on_non_standard_key ON. |
| T04 | Same student cannot obtain second participation in the same exam after transfer, even to another class; a different exam remains allowed. |
| T05 | Username spaces/@/controls/non-ASCII/length fail; case-equivalent username/email duplicates fail; nullable emails coexist; login namespace is disjoint; no alias table needed. |
| T06 | Concurrent ST/TCH/EXM counters allocate uniquely; manual/auto roll forward-only, 9999 exhaustion, no retired reassignment; own reservation return is not new allocation. No permanent code reuse/overflow. |
| T07 | Manual symbol allowed alphabet/case/length; annual automatic collisions across exams handled; first allocation of either mode locks year; retired corrected symbols remain unique forever. |
| T08 | Exact component 0/missing/absence, negative/max/max+0.01/excess scale; theory/practical-only/both, NG dominance, selected optional failure, complete-NG percentage/no-GPA. |
| T09 | Submission full-roster completeness, return reason, teacher read-only locks, reassignment original authors, exceptional correction/new version and direct-SQL immutable trigger rejection. |
| T10 | Idempotent class process/request identity, source/policy/config/identity change stale review; exact ratios/weights/bands/HALF_UP, signature equality, competition ties and no section-based rank cohorts. |
| T11 | Atomic class publication, incomplete cohort block, complete verified NG allowed, previous current during failed replacement, explicit withdrawal/reason, no current pointer to another class and same PDF/report/export revision. |
| T12 | XLSX duplicates/unknown/out-of-scope/name mismatch/formulas/macros/external links/size/rows/archive expansion; blank-preserve/zero/Boolean absence; partial warnings and atomic supplied-row apply, stale confirmation, repeated request and Cancelled terminal/no Applied undo. |
| T13 | Last Admin concurrent disable blocked; temporary first change, disabled-session revocation, role/assignment/direct-URL denial and no public/student registration. |
| T14 | Current corrected DOB plus immutable historical DOB, HMAC rotation coverage/revision races, generic failures/rate limits, session/token/15-minute expiry and epoch/identity/current-publication invalidation, direct/superseded PDF denial. |
| T15 | UTC/Kathmandu boundary and local schedule range/participant collision tests; no duplicate stored schedule date. |
| T16 | 24h file/grant cleanup, protected audit redaction, 90-day operational logs, restrictive academic delete, retained school assets and approved backup/restore RPO/RTO evidence. |

## 14. Completion and remaining gates

Documentation baseline is complete for the approved decisions: 45 PKs, 72 explicit
UQs, 83 FKs and the original 114 named CHECK predicates, plus explicit TX/IMM/OPS contracts. B01.5 aligns ten dictionary predicates above, bringing the current named matrix to 124.
Source-of-truth counts/columns/keys/types, constraint-name uniqueness/length, generated
guards, code/participation/cancellation coverage, local links and staged whitespace
are checked without creating a schema.

Remaining material service gates are exactly document 19 section 15: bulk-promotion
partial-success contract, unapproved lifecycle bypass/role replacement, gender
vocabulary, final academic retention duration and
whether missing roll blocks roster readiness. B02.2 resolves temporary-password expiry at 24 hours. They do not reopen approved NG,
numbering, comparability, corrected-DOB or algorithm requirements. No such policy
is silently invented, and no schema/data change is performed to work around it.

No migrations, models, triggers or application code are implemented, no dependencies
installed, no database writes/destructive commands performed, and no browser or visual
checks. Preserve frontend freeze/unrelated work. **Stop after B01.3.**


## Approved optional-zero confirmation amendment (2026-12-28)

Inventory remains 45 tables; approved column total is now 502 (previous 500 + 2). `exam_participants.optional_zero_confirmed_by` is nullable BIGINT UNSIGNED, indexed RESTRICT/RESTRICT FK to users; `optional_zero_confirmed_at` is nullable UTC DATETIME(6). `ck_participants_optional_zero` enforces paired NULL/non-NULL. No implicit confirmation or backfill. Admin explicit confirmation uses existing examination/roster revisions, reason, eligibility locks and transactional audit. Provisional choice/configuration/enrollment/reference-date changes invalidate confirmation; finalized values are immutable. Migration is additive and not applied to development data by tests.

## Approved lifecycle configuration integrity amendment

Implement B13's exact named FK/UQ/CHECK/index and sealing/membership guards in additive migration 2026_12_29_000100. Four new tables and three class_offerings columns; existing rows retain NULL bindings and revision 1. Rollback refuses approved/bound/history-referenced configuration. Expected test scope includes empty rollback/remigration, cross-scope rejection, final membership, immutable versions and concurrency. No automatic provisioning, account backfill or permissive readiness inference. Audit-backed idempotency is conditional on permanent receipt retention and transaction-wide school-singleton locking, not a database composite uniqueness claim. L14–L30/E01–E07 remain separate service obligations.
