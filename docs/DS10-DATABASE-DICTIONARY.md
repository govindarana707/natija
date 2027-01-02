# DS10 database dictionary

MySQL 8.4 · 15 business tables and four infrastructure tables · 292 columns. The schema has 19 primary keys, 42 additional unique constraints, 40 foreign keys, 82 checks, 26 triggers and zero views. This inventory uses metadata only.

The [baseline](../database/schema/ds09.php) supplies the enforced expressions, index order and trigger bodies. Laravel creates the migration ledger. Create parents before children. Set the nullable progression link after creating the exam class. Only user deletion cascades to staff sessions. Audit entity references use application identifiers. Sessions, class revisions and grant epochs have distinct lifetimes.

## Relationships

Each arrow in the [ERD source](DS10-ERD.mmd) represents one foreign key. A nullable component permits an absent parent. A child-side unique key contained within the reference limits the parent to one matching child. Repeated role links use separate arrows. The [data flows](DS10-DFD.mmd) describe authorized reads and writes.

## Field conventions

Columns follow physical order. `?` permits NULL. Other columns are required by MySQL. `AI` means auto-increment. Generated columns are read-only. Defaults and exact CHECK expressions are in the baseline. Unique keys include generated guards. All tables use InnoDB.

## Business tables

### `academic_sessions`

School year, inclusive dates, status and single active guard.

- `id bigint unsigned AI`, `label varchar(30)`, `starts_on date`, `ends_on date`, `status varchar(12)`
- `active_guard tinyint unsigned? generated`, `created_at datetime(6)`, `updated_at datetime(6)`

- PK `id`
- Unique `label`, `active_guard`
- Index `starts_on + ends_on`

### `audit_events`

Append-only actor, subject of action, reason and change evidence. Entity references are logical.

- `id bigint unsigned AI`, `actor_id bigint unsigned?`, `actor_kind varchar(10)`, `action varchar(80)`, `entity_type varchar(80)`
- `entity_id bigint unsigned?`, `correlation_id char(36)`, `reason varchar(1000)?`, `before_data json?`, `after_data json?`
- `occurred_at datetime(6)`, `created_at datetime(6)`, `updated_at datetime(6)`

- PK `id`
- Unique `CASE WHEN action='marks.import_applied' THEN correlation_id ELSE NULL END`
- Index `actor_id + occurred_at`, `correlation_id`, `entity_type + entity_id + occurred_at`
- FK `actor_id` → `users(id)`
- Triggers `trg_audit_events_no_delete`, `trg_audit_events_no_update`

### `classes`

Session-specific grade, scalar section mode, revision and optional progression exam.

- `id bigint unsigned AI`, `session_id bigint unsigned`, `name varchar(60)`, `name_normalized varchar(60)`, `display_order smallint unsigned`
- `section_mode varchar(12)`, `status varchar(12)`, `revision bigint unsigned`, `is_final_class tinyint unsigned`, `progression_exam_class_id bigint unsigned?`
- `created_at datetime(6)`, `updated_at datetime(6)`

- PK `id`
- Unique `id + session_id`, `session_id + name_normalized`
- Index `progression_exam_class_id + id + session_id`
- FK `progression_exam_class_id, id, session_id` → `exam_classes(id, class_id, session_id)`
- FK `session_id` → `academic_sessions(id)`
- Triggers `trg_classes_identity`, `trg_classes_revision`

### `enrollments`

Student/session placement, permanent scoped roll anchor, next number, changes and withdrawal evidence.

- `id bigint unsigned AI`, `student_id bigint unsigned`, `session_id bigint unsigned`, `class_id bigint unsigned`, `section_label varchar(40)`
- `roll_number varchar(4)`, `allocation_mode varchar(10)`, `allocated_by bigint unsigned`, `allocated_at datetime(6)`, `roll_next_number bigint unsigned?`
- `anchor_guard tinyint unsigned? generated`, `previous_enrollment_id bigint unsigned?`, `change_kind varchar(12)`, `starts_on date`, `ends_on date?`
- `status varchar(15)`, `change_reason varchar(500)`, `confirmed_by bigint unsigned`, `confirmed_at datetime(6)`, `revision bigint unsigned`
- `created_at datetime(6)`, `updated_at datetime(6)`

- PK `id`
- Unique `id + class_id`, `id + class_id + section_label`, `id + student_id + class_id + section_label`, `class_id + section_label + anchor_guard`, `class_id + section_label + roll_number`, `student_id + session_id`
- Index `class_id + section_label + status`, `previous_enrollment_id`, `class_id + session_id`, `confirmed_by`, `allocated_by`
- FK `student_id` → `students(id)`
- FK `class_id, session_id` → `classes(id, session_id)`
- FK `class_id` → `classes(id)`
- FK `previous_enrollment_id` → `enrollments(id)`
- FK `confirmed_by` → `users(id)`
- FK `allocated_by` → `users(id)`
- Triggers `trg_enrollments_identity`, `trg_enrollments_no_delete`, `trg_enrollments_section_insert`, `trg_enrollments_section_update`

### `exam_classes`

Class roster lock, grading contract, source and generation, review, publication and grant epoch.

- `id bigint unsigned AI`, `exam_id bigint unsigned`, `session_id bigint unsigned`, `class_id bigint unsigned`, `grading_version varchar(40)`
- `configuration_revision bigint unsigned`, `roster_revision bigint unsigned`, `source_revision bigint unsigned`, `roster_confirmed_by bigint unsigned?`, `roster_confirmed_at datetime(6)?`
- `revision bigint unsigned`, `result_state varchar(12)`, `result_generation bigint unsigned`, `processing_request_key char(36)?`, `input_digest binary(32)?`
- `processed_source_revision bigint unsigned?`, `processed_by bigint unsigned?`, `processed_at datetime(6)?`, `verified_source_revision bigint unsigned?`, `verified_by bigint unsigned?`
- `verified_at datetime(6)?`, `published_by bigint unsigned?`, `published_at datetime(6)?`, `publication_reason varchar(1000)?`, `backup_reference varchar(100)?`
- `template_version varchar(40)?`, `withdrawn_by bigint unsigned?`, `withdrawn_at datetime(6)?`, `withdrawal_reason varchar(1000)?`, `withdrawal_category varchar(30)?`
- `correction_event_id bigint unsigned?`, `grant_epoch bigint unsigned`, `created_at datetime(6)`, `updated_at datetime(6)`

- PK `id`
- Unique `backup_reference`, `processing_request_key`, `exam_id + class_id`, `id + class_id`, `id + exam_id + class_id`, `id + class_id + session_id`
- Index `correction_event_id`, `class_id`, `exam_id + session_id`, `class_id + session_id`, `roster_confirmed_by`, `result_state + id`, `processed_by`, `published_by`, `verified_by`, `withdrawn_by`
- FK `processed_by` → `users(id)`
- FK `verified_by` → `users(id)`
- FK `published_by` → `users(id)`
- FK `withdrawn_by` → `users(id)`
- FK `correction_event_id` → `audit_events(id)`
- FK `exam_id, session_id` → `examinations(id, session_id)`
- FK `class_id, session_id` → `classes(id, session_id)`
- FK `roster_confirmed_by` → `users(id)`
- Triggers `trg_class_pending`, `trg_class_workflow`

### `exam_participants`

Enrollment and identity at roster time, eligibility, roll snapshot and permanent symbol.

- `id bigint unsigned AI`, `exam_class_id bigint unsigned`, `class_id bigint unsigned`, `enrollment_id bigint unsigned`, `section_label varchar(40)`
- `roster_status varchar(10)`, `reason varchar(500)`, `identity_snapshot json`, `roll_snapshot varchar(4)?`, `roster_revision bigint unsigned`
- `recorded_by bigint unsigned`, `exam_id bigint unsigned`, `student_id bigint unsigned`, `created_at datetime(6)`, `updated_at datetime(6)`
- `symbol varchar(30)?`, `allocation_mode varchar(10)?`, `allocation_bs_year smallint unsigned?`, `allocated_by bigint unsigned?`, `allocated_at datetime(6)?`

- PK `id`
- Unique `exam_id + student_id`, `id + exam_class_id + class_id + section_label`, `id + exam_class_id`, `id + student_id + exam_class_id`
- Nonunique index `symbol`. New symbol writes must match the student and examination session in `session_symbols`.
- Index `enrollment_id`, `recorded_by`, `exam_class_id + exam_id + class_id`, `enrollment_id + student_id + class_id + section_label`, `allocated_by`
- FK `recorded_by` → `users(id)`
- FK `exam_class_id, exam_id, class_id` → `exam_classes(id, exam_id, class_id)`
- FK `enrollment_id, student_id, class_id, section_label` → `enrollments(id, student_id, class_id, section_label)`
- FK `allocated_by` → `users(id)`
- Triggers `trg_exam_participants_section_insert`, `trg_exam_participants_section_update`, `trg_participant_retention`, `trg_participant_symbol`

### `exam_subjects`

Compulsory subject snapshot, component limits, pass thresholds, credits and timetable.

- `id bigint unsigned AI`, `exam_class_id bigint unsigned`, `class_id bigint unsigned`, `subject_id bigint unsigned`, `code_snapshot varchar(30)`
- `name_snapshot varchar(150)`, `requirement_kind varchar(12)`, `credit_hours decimal(6,2)`, `theory_max decimal(8,2)?`, `theory_pass decimal(8,2)?`
- `practical_max decimal(8,2)?`, `practical_pass decimal(8,2)?`, `full_marks decimal(9,2) generated`, `revision bigint unsigned`, `created_at datetime(6)`
- `updated_at datetime(6)`, `starts_at datetime(6)?`, `ends_at datetime(6)?`, `location varchar(150)?`, `schedule_revision bigint unsigned?`

- PK `id`
- Unique `exam_class_id + subject_id`, `id + exam_class_id + class_id`
- Index `exam_class_id + class_id`, `subject_id`, `starts_at + ends_at`
- FK `exam_class_id, class_id` → `exam_classes(id, class_id)`
- FK `subject_id` → `subjects(id)`

### `examinations`

Session, fixed type, exam code, window, state and configuration lock.

- `id bigint unsigned AI`, `session_id bigint unsigned`, `type_code varchar(60)`, `code char(9)`, `name varchar(150)`
- `name_normalized varchar(150)`, `starts_on date`, `ends_on date`, `symbol_bs_year smallint unsigned`, `status varchar(15)`
- `configuration_locked_at datetime(6)?`, `revision bigint unsigned`, `symbol_year_locked_at datetime(6)?`, `created_at datetime(6)`, `updated_at datetime(6)`

- PK `id`
- Unique `code`, `session_id + type_code + name_normalized`, `id + session_id`
- Index `session_id + status`
- FK `session_id` → `academic_sessions(id)`
- Triggers `trg_examinations_identity`

### `marks`

One participant/subject entry with components, absence, authorship, revision and submission/review evidence.

- `id bigint unsigned AI`, `participant_id bigint unsigned`, `exam_class_id bigint unsigned`, `exam_subject_id bigint unsigned`, `class_id bigint unsigned`
- `section_label varchar(40)`, `theory_mark decimal(8,2)?`, `practical_mark decimal(8,2)?`, `theory_absent tinyint unsigned`, `practical_absent tinyint unsigned`
- `status varchar(12)`, `revision bigint unsigned`, `author_id bigint unsigned?`, `original_assignment_id bigint unsigned?`, `last_editor_id bigint unsigned?`
- `submitted_by bigint unsigned?`, `submitted_at datetime(6)?`, `reviewed_by bigint unsigned?`, `reviewed_at datetime(6)?`, `review_reason varchar(1000)?`
- `correction_authorized_by bigint unsigned?`, `correction_authorized_at datetime(6)?`, `audit_id bigint unsigned?`, `created_at datetime(6)`, `updated_at datetime(6)`

- PK `id`
- Unique `audit_id`, `id + participant_id`, `participant_id + exam_subject_id`
- Index `original_assignment_id`, `author_id`, `correction_authorized_by`, `last_editor_id`, `participant_id + exam_class_id + class_id + section_label`, `reviewed_by`, `exam_subject_id + exam_class_id + class_id`, `submitted_by`, `exam_class_id + status`, `exam_subject_id + status`, `exam_subject_id + section_label + id`
- FK `original_assignment_id` → `teacher_assignments(id)`
- FK `author_id` → `users(id)`
- FK `correction_authorized_by` → `users(id)`
- FK `last_editor_id` → `users(id)`
- FK `audit_id` → `audit_events(id)`
- FK `participant_id, exam_class_id, class_id, section_label` → `exam_participants(id, exam_class_id, class_id, section_label)`
- FK `reviewed_by` → `users(id)`
- FK `exam_subject_id, exam_class_id, class_id` → `exam_subjects(id, exam_class_id, class_id)`
- FK `submitted_by` → `users(id)`
- Triggers `trg_marks_freeze`, `trg_marks_seed`, `trg_marks_transition`

### `school_profile`

Single school, branding, lookup pause and locked identifier counters.

- `id bigint unsigned`, `name varchar(150)`, `address varchar(255)`, `phone varchar(30)`, `email varchar(254)?`
- `principal_name varchar(150)`, `logo_path varchar(255)?`, `profile_revision bigint unsigned`, `created_at datetime(6)`, `updated_at datetime(6)`
- `next_student bigint unsigned`, `next_teacher bigint unsigned`, `next_exam bigint unsigned`, `lookup_maintenance tinyint(1)`, `next_symbol bigint unsigned`

- PK `id`
- Triggers `trg_symbol_counter`

### `student_results`

One sealed output per participant with totals, grade evidence, comparison group, rank and private lookup.

- `id bigint unsigned AI`, `student_id bigint unsigned`, `exam_class_id bigint unsigned`, `participant_id bigint unsigned`, `document_snapshot json`
- `document_digest binary(32)`, `lookup_version varchar(40)?`, `lookup_digest binary(32)?`, `lookup_identity_revision bigint unsigned?`, `applicable_max_total decimal(14,2)?`
- `obtained_total decimal(14,2)?`, `percentage_display decimal(5,2)?`, `weighted_grade_sum decimal(20,4)?`, `credit_sum decimal(14,2)?`, `gpa_display decimal(6,2)?`
- `result_status varchar(12)`, `comparability_signature binary(32)?`, `rank_number int unsigned?`, `created_at datetime(6)`, `updated_at datetime(6)`

- PK `id`
- Unique `id + exam_class_id + student_id`, `lookup_version + lookup_digest`, `participant_id`, `id + participant_id`
- Index `participant_id + student_id + exam_class_id`, `exam_class_id + result_status + rank_number`, `exam_class_id + comparability_signature + rank_number`
- FK `participant_id, student_id, exam_class_id` → `exam_participants(id, student_id, exam_class_id)`
- Triggers `trg_result_delete`, `trg_result_insert`, `trg_result_seal`

### `students`

Persistent student identity, demographic fields, contacts and identity revision.

- `id bigint unsigned AI`, `student_code char(8)`, `full_name varchar(150)`, `dob date`, `gender varchar(30)`
- `admission_date date`, `guardian_name varchar(150)`, `guardian_contact varchar(50)`, `student_contact varchar(50)?`, `address varchar(255)`
- `email varchar(254)?`, `photo_path varchar(255)?`, `status varchar(20)`, `identity_revision bigint unsigned`, `created_at datetime(6)`
- `updated_at datetime(6)`

- PK `id`
- Unique `student_code`
- Index `full_name`, `status`

### `subjects`

Reusable compulsory subject codes and names.

- `id bigint unsigned AI`, `code varchar(30)`, `name varchar(150)`, `is_active tinyint(1)`, `created_at datetime(6)`
- `updated_at datetime(6)`

- PK `id`
- Unique `code`

### `teacher_assignments`

Teacher, class, section and subject authorization with effective interval.

- `id bigint unsigned AI`, `teacher_user_id bigint unsigned`, `class_id bigint unsigned`, `section_label varchar(40)`, `subject_id bigint unsigned?`
- `starts_at datetime(6)`, `ends_at datetime(6)?`, `status varchar(12)`, `active_guard tinyint unsigned? generated`, `class_teacher_guard tinyint unsigned? generated`, `reason varchar(500)`
- `assigned_by bigint unsigned`, `created_at datetime(6)`, `updated_at datetime(6)`, `teacher_role varchar(10)? generated`

- PK `id`
- Unique `class_id + section_label + subject_id + active_guard` for a subject responsibility.
- Unique `class_id + section_label + class_teacher_guard` for an active Class Teacher. The class identifies the session. Sectionless classes use the empty label. The generated guard is 1 only for active rows with a null subject. These rows can be Active or Ended. Subject duties keep their existing lifecycle.
- Class Teachers can see their roster, read verified and published results and stored cohort ranks, and retrieve PDFs for current publications. Marks entry still requires an exact subject assignment. Ending or transferring class responsibility preserves history and staff audit evidence.
- Index `subject_id`, `assigned_by`, `teacher_user_id + teacher_role`, `class_id + section_label + subject_id + starts_at + ends_at`, `teacher_user_id + status`
- FK `class_id` → `classes(id)`
- FK `subject_id` → `subjects(id)`
- FK `assigned_by` → `users(id)`
- FK `teacher_user_id, teacher_role` → `users(id, role)`
- Triggers `trg_teacher_assignments_section_insert`, `trg_teacher_assignments_section_update`

### `users`

Admin and Teacher identities, employment, credentials, expiry and session revocation.

- `id bigint unsigned AI`, `name varchar(255)`, `email varchar(254)?`, `email_verified_at timestamp?`, `password varchar(255)`
- `remember_token varchar(100)?`, `created_at datetime(6)`, `updated_at datetime(6)`, `username varchar(50)`, `role varchar(10)`
- `status varchar(10)`, `must_change_password tinyint(1)`, `temporary_password_expires_at datetime(6)?`, `password_changed_at datetime(6)?`, `auth_version bigint unsigned`
- `disabled_at datetime(6)?`, `teacher_code char(7)?`, `full_name varchar(150)?`, `gender varchar(30)?`, `dob date?`
- `phone varchar(30)?`, `profile_email varchar(254)?`, `address varchar(255)?`, `qualification varchar(150)?`, `designation varchar(100)?`
- `joining_date date?`, `photo_path varchar(255)?`, `employment_status varchar(20)?`, `teacher_created_at datetime(6)?`, `teacher_updated_at datetime(6)?`

- PK `id`
- Unique `username`, `email`, `id + role`, `teacher_code`
- Index `employment_status`, `role + status`
- Triggers `trg_users_teacher_identity`, `trg_users_teacher_no_delete`

## Infrastructure

### `cache`

Expiring cache entries, including throttle counters.

- `key varchar(255)`, `value mediumtext`, `expiration int`

- PK `key`
- Index `expiration`

### `cache_locks`

Owner and expiry of shared atomic locks.

- `key varchar(255)`, `owner varchar(255)`, `expiration int`

- PK `key`
- Index `expiration`

### `migrations`

Laravel baseline name and installation batch.

- `id int unsigned AI`, `migration varchar(255)`, `batch int`

- PK `id`

### `sessions`

Encrypted session payload, login version and at most one current public result grant.

- `id varchar(255)`, `user_id bigint unsigned?`, `ip_address varchar(45)?`, `user_agent text?`, `payload longtext`
- `last_activity int`, `auth_version bigint unsigned?`, `grant_result_id bigint unsigned?`, `grant_token_digest binary(32)?`, `grant_identity_revision bigint unsigned?`
- `grant_epoch bigint unsigned?`, `grant_issued_at datetime(6)?`, `grant_expires_at datetime(6)?`

- PK `id`
- Unique `grant_token_digest`
- Index `grant_expires_at`, `grant_result_id`, `last_activity`, `user_id`
- FK `user_id` → `users(id)`
- FK `grant_result_id` → `student_results(id)`



### session_symbols

One immutable assignment per academic session and student. The primary key is `(session_id, student_id)` referencing academic sessions and students. The globally unique `symbol` is a case-sensitive string of up to 30 uppercase ASCII letters, digits or hyphens. Legacy aliases stay reserved through participant history. Repeated values in participant snapshots are expected across exams. The public lookup key includes the examination ID.
