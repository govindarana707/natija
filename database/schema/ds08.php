<?php
// DS07 clean development baseline: schema only; no operational records or credentials.
return [
    'tables' => [
        'academic_sessions' => <<<'SQL'
CREATE TABLE `academic_sessions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `label` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `starts_on` date NOT NULL,
  `ends_on` date NOT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'Planned',
  `active_guard` tinyint unsigned GENERATED ALWAYS AS (if((`status` = _utf8mb4'Active'),1,NULL)) STORED,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_academic_sessions_1` (`label`),
  UNIQUE KEY `uq_academic_sessions_2` (`active_guard`),
  KEY `academic_sessions_starts_on_ends_on_index` (`starts_on`,`ends_on`),
  CONSTRAINT `ck_academic_sessions_dates` CHECK ((`ends_on` >= `starts_on`)),
  CONSTRAINT `ck_academic_sessions_status` CHECK ((`status` in (_utf8mb4'Planned',_utf8mb4'Active',_utf8mb4'Completed',_utf8mb4'Archived')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'audit_events' => <<<'SQL'
CREATE TABLE `audit_events` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `actor_id` bigint unsigned DEFAULT NULL,
  `actor_kind` varchar(10) NOT NULL,
  `action` varchar(80) NOT NULL,
  `entity_type` varchar(80) NOT NULL,
  `entity_id` bigint unsigned DEFAULT NULL,
  `correlation_id` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `reason` varchar(1000) DEFAULT NULL,
  `before_data` json DEFAULT NULL,
  `after_data` json DEFAULT NULL,
  `occurred_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  KEY `audit_events_entity_type_entity_id_occurred_at_index` (`entity_type`,`entity_id`,`occurred_at`),
  KEY `audit_events_actor_id_occurred_at_index` (`actor_id`,`occurred_at`),
  KEY `audit_events_correlation_id_index` (`correlation_id`),
  CONSTRAINT `ck_audit_events_actor_kind` CHECK ((`actor_kind` in (_utf8mb4'Staff',_utf8mb4'System'))),
  CONSTRAINT `ck_audit_events_staff_actor` CHECK (((`actor_kind` <> _utf8mb4'Staff') or (`actor_id` is not null)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'cache' => <<<'SQL'
CREATE TABLE `cache` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` mediumtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` int NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        'cache_locks' => <<<'SQL'
CREATE TABLE `cache_locks` (
  `key` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `owner` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expiration` int NOT NULL,
  PRIMARY KEY (`key`),
  KEY `cache_locks_expiration_index` (`expiration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        'classes' => <<<'SQL'
CREATE TABLE `classes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `session_id` bigint unsigned NOT NULL,
  `name` varchar(60) NOT NULL,
  `name_normalized` varchar(60) COLLATE utf8mb4_bin NOT NULL,
  `display_order` smallint unsigned NOT NULL DEFAULT 0,
  `section_mode` varchar(12) NOT NULL DEFAULT 'Sectionless',
  `status` varchar(12) NOT NULL DEFAULT 'Active',
  `revision` bigint unsigned NOT NULL DEFAULT 1,
  `is_final_class` tinyint unsigned NOT NULL DEFAULT 0,
  `progression_exam_class_id` bigint unsigned DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_classes_session_name` (`session_id`,`name_normalized`),
  UNIQUE KEY `uq_classes_session` (`id`,`session_id`),
  CONSTRAINT `ck_classes_mode` CHECK (`section_mode` IN ('Sectioned','Sectionless')),
  CONSTRAINT `ck_classes_status` CHECK (`status` IN ('Active','Closed')),
  CONSTRAINT `ck_classes_final` CHECK (`is_final_class` IN (0,1)),
  CONSTRAINT `ck_classes_revision` CHECK (`revision`>=1),
  CONSTRAINT `ck_classes_name` CHECK (CHAR_LENGTH(TRIM(`name`))>0 AND CHAR_LENGTH(TRIM(`name_normalized`))>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'enrollments' => <<<'SQL'
CREATE TABLE `enrollments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `session_id` bigint unsigned NOT NULL,
  `class_id` bigint unsigned NOT NULL,
  `section_label` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  `roll_number` varchar(4) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  `allocation_mode` varchar(10) NOT NULL,
  `allocated_by` bigint unsigned NOT NULL,
  `allocated_at` datetime(6) NOT NULL,
  `roll_next_number` bigint unsigned DEFAULT NULL,
  `anchor_guard` tinyint unsigned GENERATED ALWAYS AS (if(roll_next_number IS NULL,NULL,1)) STORED,
  `previous_enrollment_id` bigint unsigned DEFAULT NULL,
  `change_kind` varchar(12) NOT NULL DEFAULT 'Entry',
  `starts_on` date NOT NULL,
  `ends_on` date DEFAULT NULL,
  `status` varchar(15) NOT NULL DEFAULT 'Pending',
  `change_reason` varchar(500) NOT NULL,
  `confirmed_by` bigint unsigned NOT NULL,
  `confirmed_at` datetime(6) NOT NULL,
  `revision` bigint unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_enrollments_2` (`id`,`class_id`),
  UNIQUE KEY `uq_enrollments_3` (`id`,`class_id`,`section_label`),
  UNIQUE KEY `uq_enrollments_4` (`id`,`student_id`,`class_id`,`section_label`),
  UNIQUE KEY `uq_enrollments_student_session` (`student_id`,`session_id`),
  UNIQUE KEY `uq_enrollments_roll_scope` (`class_id`,`section_label`,`roll_number`),
  UNIQUE KEY `uq_enrollments_counter_anchor` (`class_id`,`section_label`,`anchor_guard`),
  CONSTRAINT `ck_enrollments_roll_format` CHECK (REGEXP_LIKE(roll_number,'^[1-9][0-9]{0,3}$','c')),
  CONSTRAINT `ck_enrollments_allocation_mode` CHECK (allocation_mode IN ('Manual','Automatic')),
  CONSTRAINT `ck_enrollments_counter` CHECK (roll_next_number IS NULL OR (roll_next_number BETWEEN 1 AND 10000 AND roll_next_number>CAST(roll_number AS UNSIGNED))),
  KEY `enrollments_cohort_id_status_index` (`class_id`,`section_label`,`status`),
  KEY `enrollments_previous_enrollment_id_index` (`previous_enrollment_id`),
  CONSTRAINT `ck_enrollments_active_dates` CHECK (((`status` <> _utf8mb4'Active') or (`ends_on` is null))),
  CONSTRAINT `ck_enrollments_change_kind` CHECK ((`change_kind` in (_utf8mb4'Entry',_utf8mb4'Promotion',_utf8mb4'Repeat'))),
  CONSTRAINT `ck_enrollments_dates` CHECK (((`ends_on` is null) or (`ends_on` >= `starts_on`))),
  CONSTRAINT `ck_enrollments_reason` CHECK ((char_length(trim(`change_reason`)) > 0)),
  CONSTRAINT `ck_enrollments_revision` CHECK ((`revision` >= 1)),
  CONSTRAINT `ck_enrollments_status` CHECK ((`status` in (_utf8mb4'Pending',_utf8mb4'Active',_utf8mb4'Promoted',_utf8mb4'Repeated',_utf8mb4'Graduated',_utf8mb4'Withdrawn',_utf8mb4'Completed',_utf8mb4'Cancelled'))),
  CONSTRAINT `ck_enrollments_terminal_dates` CHECK (((`status` in (_utf8mb4'Pending',_utf8mb4'Active')) or (`ends_on` is not null))),
  CONSTRAINT `ck_enrollments_section` CHECK (BINARY section_label=BINARY UPPER(TRIM(section_label)) AND NOT REGEXP_LIKE(section_label,'[[:cntrl:]]|  '))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'exam_classes' => <<<'SQL'
CREATE TABLE `exam_classes` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exam_id` bigint unsigned NOT NULL,
  `session_id` bigint unsigned NOT NULL,
  `class_id` bigint unsigned NOT NULL,
  grading_version varchar(40) NOT NULL DEFAULT 'D06-A04-v1',
  `configuration_revision` bigint unsigned NOT NULL DEFAULT '1',
  `roster_revision` bigint unsigned NOT NULL DEFAULT '1',
  `source_revision` bigint unsigned NOT NULL DEFAULT '1',
  `roster_confirmed_by` bigint unsigned DEFAULT NULL,
  `roster_confirmed_at` datetime(6) DEFAULT NULL,
  revision bigint unsigned NOT NULL DEFAULT 1,
  result_state varchar(12) COLLATE utf8mb4_0900_bin NOT NULL DEFAULT 'Pending',
  result_generation bigint unsigned NOT NULL DEFAULT 0,
  processing_request_key char(36) CHARACTER SET ascii COLLATE ascii_bin NULL UNIQUE,
  input_digest binary(32) NULL,
  processed_source_revision bigint unsigned NULL,
  processed_by bigint unsigned NULL, processed_at datetime(6) NULL,
  verified_source_revision bigint unsigned NULL,
  verified_by bigint unsigned NULL, verified_at datetime(6) NULL,
  published_by bigint unsigned NULL, published_at datetime(6) NULL,
  publication_reason varchar(1000) NULL, backup_reference varchar(100) NULL UNIQUE, template_version varchar(40) NULL,
  withdrawn_by bigint unsigned NULL, withdrawn_at datetime(6) NULL,
  withdrawal_reason varchar(1000) NULL, withdrawal_category varchar(30) NULL,
  correction_event_id bigint unsigned NULL,
  `grant_epoch` bigint unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_classes_1` (`exam_id`,`class_id`),
  UNIQUE KEY `uq_exam_classes_2` (`id`,`class_id`),
  UNIQUE KEY `uq_exam_classes_3` (`id`,`exam_id`,`class_id`),
  KEY `exam_classes_class_offering_id_index` (`class_id`),
  KEY ix_result_state(result_state,id),
  CONSTRAINT ck_class_grading CHECK (grading_version='D06-A04-v1'),
  CONSTRAINT ck_class_result CHECK (result_state IN ('Pending','Processed','Verified','Published','Withdrawn')
    AND revision>0 AND grant_epoch>0
    AND IF(result_state='Pending',processing_request_key IS NULL AND input_digest IS NULL AND processed_by IS NULL AND processed_at IS NULL AND processed_source_revision IS NULL,
      result_generation>0 AND processing_request_key IS NOT NULL AND input_digest IS NOT NULL AND processed_by IS NOT NULL AND processed_at IS NOT NULL AND processed_source_revision IS NOT NULL AND processed_source_revision=source_revision)
    AND IF(result_state IN ('Verified','Published','Withdrawn'),verified_by IS NOT NULL AND verified_at IS NOT NULL AND verified_source_revision IS NOT NULL AND verified_source_revision=source_revision AND verified_at>=processed_at,
      verified_by IS NULL AND verified_at IS NULL AND verified_source_revision IS NULL)
    AND IF(result_state IN ('Published','Withdrawn'),published_by IS NOT NULL AND published_at IS NOT NULL AND published_at>=verified_at AND publication_reason IS NOT NULL AND LENGTH(TRIM(publication_reason))>0 AND template_version IS NOT NULL AND backup_reference IS NOT NULL,
      published_by IS NULL AND published_at IS NULL AND publication_reason IS NULL AND template_version IS NULL AND backup_reference IS NULL)
    AND IF(result_state='Withdrawn',withdrawn_by IS NOT NULL AND withdrawn_at IS NOT NULL AND withdrawn_at>=published_at AND withdrawal_reason IS NOT NULL AND LENGTH(TRIM(withdrawal_reason))>0 AND withdrawal_category IS NOT NULL,
      withdrawn_by IS NULL AND withdrawn_at IS NULL AND withdrawal_reason IS NULL AND withdrawal_category IS NULL)),
  CONSTRAINT `ck_exam_classes_confirmation_pair` CHECK (((`roster_confirmed_by` is null) = (`roster_confirmed_at` is null))),
  CONSTRAINT `ck_exam_classes_versions` CHECK (((`configuration_revision` >= 1) and (`roster_revision` >= 1) and (`source_revision` >= 1) and (`grant_epoch` >= 1))),
  UNIQUE KEY `uq_exam_classes_class_session` (`id`,`class_id`,`session_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'exam_participants' => <<<'SQL'
CREATE TABLE `exam_participants` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exam_class_id` bigint unsigned NOT NULL,
  `class_id` bigint unsigned NOT NULL,
  `enrollment_id` bigint unsigned NOT NULL,
  `section_label` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  `roster_status` varchar(10) NOT NULL DEFAULT 'Included',
  `reason` varchar(500) NOT NULL,
  `identity_snapshot` json NOT NULL,
  `roll_snapshot` varchar(4) DEFAULT NULL,
  `roster_revision` bigint unsigned NOT NULL DEFAULT '1',
  `recorded_by` bigint unsigned NOT NULL,
  `exam_id` bigint unsigned NOT NULL,
  `student_id` bigint unsigned NOT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  symbol varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL,
  allocation_mode varchar(10) COLLATE utf8mb4_0900_bin NULL,
  allocation_bs_year smallint unsigned NULL,
  allocated_by bigint unsigned NULL,
  allocated_at datetime(6) NULL,
  UNIQUE KEY uq_participant_symbol (symbol),
  CONSTRAINT ck_participant_symbol CHECK (
    (symbol IS NULL AND allocation_mode IS NULL AND allocation_bs_year IS NULL AND allocated_by IS NULL AND allocated_at IS NULL)
    OR (symbol IS NOT NULL AND REGEXP_LIKE(symbol,'^[A-Z0-9-]{1,30}$','c')
      AND allocated_by IS NOT NULL AND allocated_at IS NOT NULL AND allocation_mode IS NOT NULL
      AND ((allocation_mode='Manual' AND allocation_bs_year IS NULL)
        OR (allocation_mode='Automatic' AND allocation_bs_year IS NOT NULL AND allocation_bs_year BETWEEN 1000 AND 9999
          AND REGEXP_LIKE(symbol,'^[0-9]{10}$','c') AND LEFT(symbol,4)=CAST(allocation_bs_year AS CHAR) AND RIGHT(symbol,6)<>'000000')))),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_participants_1` (`exam_id`,`student_id`),
  UNIQUE KEY uq_result_owner(id,student_id,exam_class_id),
  UNIQUE KEY `uq_exam_participants_2` (`id`,`exam_class_id`,`class_id`,`section_label`),
  UNIQUE KEY `uq_exam_participants_3` (`id`,`exam_class_id`),
  KEY `exam_participants_enrollment_id_index` (`enrollment_id`),
  CONSTRAINT `ck_exam_participants_reason_revision` CHECK (((char_length(trim(`reason`)) > 0) and (`roster_revision` >= 1))),
  CONSTRAINT `ck_exam_participants_roll_snapshot` CHECK (((`roll_snapshot` is null) or regexp_like(`roll_snapshot`,_utf8mb4'^[1-9][0-9]{0,3}$',_utf8mb4'c'))),
  CONSTRAINT `ck_exam_participants_roster_status` CHECK ((`roster_status` in (_utf8mb4'Included',_utf8mb4'Excluded'))),
  CONSTRAINT `ck_exam_participants_section` CHECK (BINARY section_label=BINARY UPPER(TRIM(section_label)) AND NOT REGEXP_LIKE(section_label,'[[:cntrl:]]|  '))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'exam_subjects' => <<<'SQL'
CREATE TABLE `exam_subjects` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exam_class_id` bigint unsigned NOT NULL,
  `class_id` bigint unsigned NOT NULL,
  `subject_id` bigint unsigned NOT NULL,
  `code_snapshot` varchar(30) NOT NULL,
  `name_snapshot` varchar(150) NOT NULL,
  `requirement_kind` varchar(12) NOT NULL,
  `credit_hours` decimal(6,2) NOT NULL,
  `theory_max` decimal(8,2) DEFAULT NULL,
  `theory_pass` decimal(8,2) DEFAULT NULL,
  `practical_max` decimal(8,2) DEFAULT NULL,
  `practical_pass` decimal(8,2) DEFAULT NULL,
  `full_marks` decimal(9,2) GENERATED ALWAYS AS ((coalesce(`theory_max`,0) + coalesce(`practical_max`,0))) STORED NOT NULL,
  `revision` bigint unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  starts_at datetime(6) NULL,
  ends_at datetime(6) NULL,
  location varchar(150) NULL,
  schedule_revision bigint unsigned NULL,
  KEY ix_subject_interval (starts_at,ends_at),
  CONSTRAINT ck_subject_schedule CHECK (
    (starts_at IS NULL AND ends_at IS NULL AND location IS NULL AND schedule_revision IS NULL)
    OR (starts_at IS NOT NULL AND ends_at IS NOT NULL AND ends_at>starts_at AND schedule_revision IS NOT NULL AND schedule_revision>=1)),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_subjects_1` (`exam_class_id`,`subject_id`),
  UNIQUE KEY `uq_exam_subjects_2` (`id`,`exam_class_id`,`class_id`),
  CONSTRAINT `ck_exam_subjects_credits_revision` CHECK (((`credit_hours` > 0) and (`revision` >= 1))),
  CONSTRAINT `ck_exam_subjects_has_component` CHECK (((`theory_max` is not null) or (`practical_max` is not null))),
  CONSTRAINT `ck_exam_subjects_practical` CHECK ((((`practical_max` is null) and (`practical_pass` is null)) or ((`practical_max` is not null) and (`practical_pass` is not null) and (`practical_max` > 0) and (`practical_pass` between 0 and `practical_max`)))),
  CONSTRAINT `ck_exam_subjects_requirement_kind` CHECK (`requirement_kind`='Compulsory'),
  CONSTRAINT `ck_exam_subjects_theory` CHECK ((((`theory_max` is null) and (`theory_pass` is null)) or ((`theory_max` is not null) and (`theory_pass` is not null) and (`theory_max` > 0) and (`theory_pass` between 0 and `theory_max`))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'examinations' => <<<'SQL'
CREATE TABLE `examinations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `session_id` bigint unsigned NOT NULL,
  type_code varchar(60) COLLATE utf8mb4_0900_bin NOT NULL,
  `code` char(9) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `name` varchar(150) NOT NULL,
  `name_normalized` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `starts_on` date NOT NULL,
  `ends_on` date NOT NULL,
  `symbol_bs_year` smallint unsigned NOT NULL,
  `status` varchar(15) NOT NULL DEFAULT 'Draft',
  `configuration_locked_at` datetime(6) DEFAULT NULL,
  `revision` bigint unsigned NOT NULL DEFAULT '1',
  `symbol_year_locked_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_examinations_2` (`session_id`,type_code,`name_normalized`),
  UNIQUE KEY `uq_examinations_3` (`id`,`session_id`),
  UNIQUE KEY `uq_examinations_1` (`code`),
  KEY `examinations_session_id_status_index` (`session_id`,`status`),
  CONSTRAINT ck_examinations_type CHECK (type_code IN ('Terminal','Unit Test','Final')),
  CONSTRAINT `ck_examinations_code` CHECK ((regexp_like(`code`,_utf8mb4'^EXM[0-9]{6}$',_utf8mb4'c') and (substr(`code`,4) <> _utf8mb4'000000'))),
  CONSTRAINT `ck_examinations_dates` CHECK ((`ends_on` >= `starts_on`)),
  CONSTRAINT `ck_examinations_revision` CHECK ((`revision` >= 1)),
  CONSTRAINT `ck_examinations_status` CHECK ((`status` in (_utf8mb4'Draft',_utf8mb4'Scheduled',_utf8mb4'In Progress',_utf8mb4'Marks Entry',_utf8mb4'Processing',_utf8mb4'Completed',_utf8mb4'Archived'))),
  CONSTRAINT `ck_examinations_year` CHECK ((`symbol_bs_year` between 1000 and 9999))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'failed_jobs' => <<<'SQL'
CREATE TABLE `failed_jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `uuid` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `connection` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `queue` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `exception` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `failed_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `failed_jobs_uuid_unique` (`uuid`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        'identifier_sequences' => <<<'SQL'
CREATE TABLE `identifier_sequences` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `kind` varchar(15) NOT NULL,
  `scope_key` varchar(80) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `next_number` bigint unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_identifier_sequences_1` (`kind`,`scope_key`),
  CONSTRAINT `ck_identifier_sequences_kind` CHECK ((`kind` in (_utf8mb4'Student',_utf8mb4'Teacher',_utf8mb4'Examination'))),
  CONSTRAINT `ck_identifier_sequences_positive` CHECK ((`next_number` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'job_batches' => <<<'SQL'
CREATE TABLE `job_batches` (
  `id` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `total_jobs` int NOT NULL,
  `pending_jobs` int NOT NULL,
  `failed_jobs` int NOT NULL,
  `failed_job_ids` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `options` mediumtext COLLATE utf8mb4_unicode_ci,
  `cancelled_at` int DEFAULT NULL,
  `created_at` int NOT NULL,
  `finished_at` int DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        'jobs' => <<<'SQL'
CREATE TABLE `jobs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `attempts` tinyint unsigned NOT NULL,
  `reserved_at` int unsigned DEFAULT NULL,
  `available_at` int unsigned NOT NULL,
  `created_at` int unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `jobs_queue_index` (`queue`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        'marks' => <<<'SQL'
CREATE TABLE marks (
  id bigint unsigned NOT NULL AUTO_INCREMENT,
  participant_id bigint unsigned NOT NULL,
  exam_class_id bigint unsigned NOT NULL,
  exam_subject_id bigint unsigned NOT NULL,
  class_id bigint unsigned NOT NULL,
  section_label varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  theory_mark decimal(8,2) NULL,
  practical_mark decimal(8,2) NULL,
  theory_absent tinyint unsigned NOT NULL DEFAULT 0,
  practical_absent tinyint unsigned NOT NULL DEFAULT 0,
  status varchar(12) COLLATE utf8mb4_0900_bin NOT NULL DEFAULT 'Pending',
  revision bigint unsigned NOT NULL DEFAULT 1,
  author_id bigint unsigned NULL,
  original_assignment_id bigint unsigned NULL,
  last_editor_id bigint unsigned NULL,
  submitted_by bigint unsigned NULL,
  submitted_at datetime(6) NULL,
  reviewed_by bigint unsigned NULL,
  reviewed_at datetime(6) NULL,
  review_reason varchar(1000) NULL,
  correction_authorized_by bigint unsigned NULL,
  correction_authorized_at datetime(6) NULL,
  audit_id bigint unsigned NULL,
  created_at datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (id),
  UNIQUE KEY uq_marks_scope (participant_id,exam_subject_id),
  UNIQUE KEY uq_marks_output (id,participant_id),
  UNIQUE KEY uq_marks_event (audit_id),
  KEY ix_marks_readiness (exam_class_id,status),
  KEY ix_marks_review (exam_subject_id,status),
  KEY ix_marks_section (exam_subject_id,section_label,id),
  CONSTRAINT ck_marks_scores CHECK (
    theory_absent IN (0,1) AND practical_absent IN (0,1)
    AND (theory_mark IS NULL OR (theory_mark>=0 AND theory_absent=0))
    AND (practical_mark IS NULL OR (practical_mark>=0 AND practical_absent=0))),
  CONSTRAINT ck_marks_revision CHECK (revision>=1),
  CONSTRAINT ck_marks_author CHECK (
    (status='Pending' AND author_id IS NULL AND last_editor_id IS NULL AND original_assignment_id IS NULL
      AND theory_mark IS NULL AND practical_mark IS NULL AND theory_absent=0 AND practical_absent=0 AND audit_id IS NULL)
    OR (status IN ('Draft','Submitted','Returned','Verified') AND author_id IS NOT NULL AND last_editor_id IS NOT NULL AND audit_id IS NOT NULL)),
  CONSTRAINT ck_marks_submission CHECK (
    (status IN ('Pending','Draft') AND submitted_by IS NULL AND submitted_at IS NULL)
    OR (status IN ('Submitted','Returned','Verified') AND submitted_by IS NOT NULL AND submitted_at IS NOT NULL)),
  CONSTRAINT ck_marks_review CHECK (
    (status IN ('Returned','Verified') AND reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL
      AND review_reason IS NOT NULL AND CHAR_LENGTH(TRIM(review_reason))>0)
    OR (status IN ('Pending','Draft','Submitted') AND reviewed_by IS NULL AND reviewed_at IS NULL AND review_reason IS NULL)),
  CONSTRAINT ck_marks_correction CHECK (
    (correction_authorized_by IS NULL AND correction_authorized_at IS NULL)
    OR (correction_authorized_by IS NOT NULL AND correction_authorized_at IS NOT NULL AND status IN ('Returned','Draft','Submitted')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'marks_imports' => <<<'SQL'
CREATE TABLE `marks_imports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  exam_subject_id bigint unsigned NOT NULL,
  section_label varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  `requested_by` bigint unsigned NOT NULL,
  `request_key` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `template_version` varchar(40) NOT NULL,
  `expected_source_revision` bigint unsigned NOT NULL,
  `expected_configuration_revision` bigint unsigned NOT NULL,
  `expected_roster_revision` bigint unsigned NOT NULL,
  `metadata_snapshot` json NOT NULL,
  `source_name` varchar(255) NOT NULL,
  `file_checksum` binary(32) NOT NULL,
  `size_bytes` int unsigned NOT NULL,
  `row_count` smallint unsigned NOT NULL DEFAULT '0',
  `private_path` varchar(255) DEFAULT NULL,
  `validation_report_path` varchar(255) DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'Uploaded',
  `outcome` json DEFAULT NULL,
  `applied_at` datetime(6) DEFAULT NULL,
  `delete_after` datetime(6) NOT NULL,
  `cleaned_at` datetime(6) DEFAULT NULL,
  `cancelled_by` bigint unsigned DEFAULT NULL,
  `cancelled_at` datetime(6) DEFAULT NULL,
  `cancel_reason` varchar(500) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_marks_imports_1` (`requested_by`,`request_key`),
  KEY `ix_import_subject_status` (`exam_subject_id`,`status`),
  KEY `marks_imports_file_checksum_index` (`file_checksum`),
  KEY `marks_imports_delete_after_index` (`delete_after`),
  CONSTRAINT `ck_marks_imports_applied` CHECK ((((`status` = _utf8mb4'Applied') and (`applied_at` is not null) and (`cancelled_at` is null)) or ((`status` <> _utf8mb4'Applied') and (`applied_at` is null)))),
  CONSTRAINT `ck_marks_imports_cancel_actor_pair` CHECK (((`cancelled_by` is null) = (`cancelled_at` is null))),
  CONSTRAINT `ck_marks_imports_cancelled` CHECK ((((`status` = _utf8mb4'Cancelled') and (`cancelled_at` is not null) and (`applied_at` is null)) or ((`status` <> _utf8mb4'Cancelled') and (`cancelled_at` is null)))),
  CONSTRAINT `ck_marks_imports_cleanup` CHECK (((`delete_after` <= (`created_at` + interval 24 hour)) and (`delete_after` >= `created_at`))),
  CONSTRAINT `ck_marks_imports_limits` CHECK (((`size_bytes` > 0) and (`size_bytes` <= 5000000) and (`row_count` <= 1000))),
  CONSTRAINT `ck_marks_imports_status` CHECK ((`status` in (_utf8mb4'Uploaded',_utf8mb4'Validated',_utf8mb4'Rejected',_utf8mb4'Applied',_utf8mb4'Expired',_utf8mb4'Cancelled'))),
  CONSTRAINT `ck_marks_imports_versions` CHECK (((`expected_source_revision` >= 1) and (`expected_configuration_revision` >= 1) and (`expected_roster_revision` >= 1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'password_reset_tokens' => <<<'SQL'
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        'result_access_grants' => <<<'SQL'
CREATE TABLE `result_access_grants` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `session_id` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `token_digest` binary(32) NOT NULL,
  `exam_class_id` bigint unsigned NOT NULL,
  `student_result_id` bigint unsigned NOT NULL,
  `student_id` bigint unsigned NOT NULL,
  `identity_revision` bigint unsigned NOT NULL,
  `grant_epoch` bigint unsigned NOT NULL,
  `issued_at` datetime(6) NOT NULL,
  `expires_at` datetime(6) NOT NULL,
  `revoked_at` datetime(6) DEFAULT NULL,
  `revoke_reason` varchar(100) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_result_access_grants_1` (`token_digest`),
  KEY `result_access_grants_session_id_expires_at_index` (`session_id`,`expires_at`),
  KEY `result_access_grants_expires_at_index` (`expires_at`),
  KEY `result_access_grants_student_id_identity_revision_index` (`student_id`,`identity_revision`),
  KEY `result_access_grants_exam_class_id_index` (`exam_class_id`),
  CONSTRAINT `ck_result_access_grants_time` CHECK (((`expires_at` = (`issued_at` + interval 15 minute)) and (`identity_revision` >= 1) and (`grant_epoch` >= 1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'school_profile' => <<<'SQL'
CREATE TABLE `school_profile` (
  `id` bigint unsigned NOT NULL DEFAULT '1',
  `name` varchar(150) NOT NULL,
  `address` varchar(255) NOT NULL,
  `phone` varchar(30) NOT NULL,
  `email` varchar(254) DEFAULT NULL,
  `principal_name` varchar(150) NOT NULL,
  `logo_path` varchar(255) DEFAULT NULL,
  `profile_revision` bigint unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  next_symbol bigint unsigned NOT NULL DEFAULT 1,
  CONSTRAINT ck_school_symbol CHECK (next_symbol BETWEEN 1 AND 1000000),
  PRIMARY KEY (`id`),
  CONSTRAINT `ck_school_profile_revision` CHECK ((`profile_revision` >= 1)),
  CONSTRAINT `ck_school_profile_singleton` CHECK ((`id` = 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'sessions' => <<<'SQL'
CREATE TABLE `sessions` (
  `id` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `user_id` bigint unsigned DEFAULT NULL,
  `ip_address` varchar(45) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_unicode_ci,
  `payload` longtext COLLATE utf8mb4_unicode_ci NOT NULL,
  `last_activity` int NOT NULL,
  `auth_version` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sessions_user_id_index` (`user_id`),
  KEY `sessions_last_activity_index` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        'student_results' => <<<'SQL'
CREATE TABLE `student_results` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  student_id bigint unsigned NOT NULL,
  `exam_class_id` bigint unsigned NOT NULL,
  `participant_id` bigint unsigned NOT NULL,
  document_snapshot JSON NOT NULL,
  document_digest BINARY(32) NOT NULL,
  lookup_version varchar(40) CHARACTER SET ascii COLLATE ascii_bin NULL,
  lookup_digest binary(32) NULL,
  lookup_identity_revision bigint unsigned NULL,
  `applicable_max_total` decimal(14,2) DEFAULT NULL,
  `obtained_total` decimal(14,2) DEFAULT NULL,
  `percentage_display` decimal(5,2) DEFAULT NULL,
  `weighted_grade_sum` decimal(20,4) DEFAULT NULL,
  `credit_sum` decimal(14,2) DEFAULT NULL,
  `gpa_display` decimal(6,2) DEFAULT NULL,
  `result_status` varchar(12) NOT NULL DEFAULT 'Incomplete',
  `comparability_signature` binary(32) DEFAULT NULL,
  `rank_number` int unsigned DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY uq_student_results_1 (participant_id),
  UNIQUE KEY `uq_student_results_2` (`id`,`participant_id`),
  UNIQUE KEY uq_lookup(lookup_version,lookup_digest),
  UNIQUE KEY uq_grant_scope(id,exam_class_id,student_id),
  KEY ix_class_rank(exam_class_id,result_status,rank_number),
  CONSTRAINT ck_lookup CHECK (IF(lookup_digest IS NULL,lookup_version IS NULL AND lookup_identity_revision IS NULL,lookup_version IS NOT NULL AND lookup_identity_revision IS NOT NULL AND lookup_identity_revision>0)=1),
  CONSTRAINT ck_result_complete CHECK (result_status IN ('Pass','NG') AND ((result_status='Pass')=(rank_number IS NOT NULL)) AND JSON_TYPE(document_snapshot)='OBJECT'),
  KEY `student_results_merit_index` (`exam_class_id`,`comparability_signature`,`rank_number`),
  CONSTRAINT `ck_student_results_complete` CHECK (((`result_status` not in (_utf8mb4'Pass',_utf8mb4'NG')) or ((`applicable_max_total` is not null) and (`obtained_total` is not null) and (`percentage_display` is not null)))),
  CONSTRAINT `ck_student_results_gpa` CHECK ((((`weighted_grade_sum` is null) or (`weighted_grade_sum` >= 0)) and ((`credit_sum` is null) or (`credit_sum` > 0)) and ((`gpa_display` is null) or (`gpa_display` >= 0)))),
  CONSTRAINT `ck_student_results_ng_gpa` CHECK (((`result_status` <> _utf8mb4'NG') or (`gpa_display` is null))),
  CONSTRAINT `ck_student_results_pass_gpa` CHECK (((`result_status` <> _utf8mb4'Pass') or ((`weighted_grade_sum` is not null) and (`credit_sum` is not null) and (`gpa_display` is not null)))),
  CONSTRAINT `ck_student_results_percentage` CHECK (((`percentage_display` is null) or (`percentage_display` between 0 and 100))),
  CONSTRAINT `ck_student_results_rank` CHECK (((`rank_number` is null) or ((`rank_number` >= 1) and (`result_status` = _utf8mb4'Pass') and (`comparability_signature` is not null)))),
  CONSTRAINT `ck_student_results_result_status` CHECK ((`result_status` in (_utf8mb4'Pass',_utf8mb4'NG',_utf8mb4'Incomplete',_utf8mb4'Invalid'))),
  CONSTRAINT `ck_student_results_totals` CHECK ((((`applicable_max_total` is null) or (`applicable_max_total` > 0)) and ((`obtained_total` is null) or (`obtained_total` >= 0)) and ((`obtained_total` is null) or (`applicable_max_total` is null) or (`obtained_total` <= `applicable_max_total`)))),
  CONSTRAINT `ck_student_results_unfinished_gpa` CHECK (((`result_status` not in (_utf8mb4'Incomplete',_utf8mb4'Invalid')) or (`gpa_display` is null)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'students' => <<<'SQL'
CREATE TABLE `students` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_code` char(8) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `full_name` varchar(150) NOT NULL,
  `dob` date NOT NULL,
  `gender` varchar(30) NOT NULL,
  `admission_date` date NOT NULL,
  `guardian_name` varchar(150) NOT NULL,
  `guardian_contact` varchar(50) NOT NULL,
  `student_contact` varchar(50) DEFAULT NULL,
  `address` varchar(255) NOT NULL,
  `email` varchar(254) DEFAULT NULL,
  `photo_path` varchar(255) DEFAULT NULL,
  `status` varchar(20) NOT NULL DEFAULT 'Active',
  `identity_revision` bigint unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_students_1` (`student_code`),
  KEY `students_full_name_index` (`full_name`),
  KEY `students_status_index` (`status`),
  CONSTRAINT `ck_students_code` CHECK ((regexp_like(`student_code`,_utf8mb4'^ST[0-9]{6}$',_utf8mb4'c') and (substr(`student_code`,3) <> _utf8mb4'000000'))),
  CONSTRAINT `ck_students_dates` CHECK ((`dob` <= `admission_date`)),
  CONSTRAINT `ck_students_revision` CHECK ((`identity_revision` >= 1)),
  CONSTRAINT `ck_students_status` CHECK ((`status` in (_utf8mb4'Active',_utf8mb4'Archived')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'subjects' => <<<'SQL'
CREATE TABLE `subjects` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `name` varchar(150) NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_subjects_1` (`code`),
  CONSTRAINT `ck_subjects_canonical` CHECK (((char_length(trim(`code`)) > 0) and (char_length(`code`) = char_length(trim(`code`))) and (`code` = (upper(`code`) collate utf8mb4_bin)))),
  CONSTRAINT `ck_subjects_is_active` CHECK ((`is_active` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'teacher_assignments' => <<<'SQL'
CREATE TABLE `teacher_assignments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `teacher_user_id` bigint unsigned NOT NULL,
  `class_id` bigint unsigned NOT NULL,
  `section_label` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  `subject_id` bigint unsigned NOT NULL,
  `starts_at` datetime(6) NOT NULL,
  `ends_at` datetime(6) DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'Planned',
  `active_guard` tinyint unsigned GENERATED ALWAYS AS (if((`status` = _utf8mb4'Active'),1,NULL)) STORED,
  `reason` varchar(500) NOT NULL,
  `assigned_by` bigint unsigned NOT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `teacher_role` varchar(10) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci GENERATED ALWAYS AS (_utf8mb4'Teacher') STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_teacher_assignments_1` (`class_id`,`section_label`,`subject_id`,`active_guard`),
  KEY `teacher_assignments_teacher_id_status_index` (`teacher_user_id`,`status`),
  KEY `teacher_assignments_scope_dates_index` (`class_id`,`section_label`,`subject_id`,`starts_at`,`ends_at`),
  CONSTRAINT `ck_teacher_assignments_dates` CHECK (((`ends_at` is null) or (`ends_at` > `starts_at`))),
  CONSTRAINT `ck_teacher_assignments_reason` CHECK ((char_length(trim(`reason`)) > 0)),
  CONSTRAINT `ck_teacher_assignments_status` CHECK ((`status` in (_utf8mb4'Planned',_utf8mb4'Active',_utf8mb4'Ended',_utf8mb4'Cancelled'))),
  CONSTRAINT `ck_teacher_assignments_section` CHECK (BINARY section_label=BINARY UPPER(TRIM(section_label)) AND NOT REGEXP_LIKE(section_label,'[[:cntrl:]]|  '))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'users' => <<<'SQL'
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `remember_token` varchar(100) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `username` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `role` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `status` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Active',
  `must_change_password` tinyint(1) NOT NULL DEFAULT '1',
  `temporary_password_expires_at` datetime(6) DEFAULT NULL,
  `password_changed_at` datetime(6) DEFAULT NULL,
  `auth_version` bigint unsigned NOT NULL DEFAULT '1',
  `disabled_at` datetime(6) DEFAULT NULL,
  `teacher_code` char(7) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,
  `full_name` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `gender` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `dob` date DEFAULT NULL,
  `phone` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `profile_email` varchar(254) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `address` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `qualification` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `designation` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `joining_date` date DEFAULT NULL,
  `photo_path` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `employment_status` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci DEFAULT NULL,
  `teacher_created_at` datetime(6) DEFAULT NULL,
  `teacher_updated_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_1` (`username`),
  UNIQUE KEY `uq_users_id_role` (`id`,`role`),
  UNIQUE KEY `uq_users_2` (`email`),
  UNIQUE KEY `uq_users_teacher_code` (`teacher_code`),
  KEY `users_role_status_index` (`role`,`status`),
  KEY `ix_users_employment` (`employment_status`),
  CONSTRAINT `ck_users_auth_version` CHECK ((`auth_version` >= 1)),
  CONSTRAINT `ck_users_email_namespace` CHECK (((`email` is null) or ((locate(_utf8mb4'@',`email`) > 1) and (char_length(`email`) = char_length(trim(`email`))) and (`email` = (lower(`email`) collate utf8mb4_bin))))),
  CONSTRAINT `ck_users_must_change_password` CHECK ((`must_change_password` in (0,1))),
  CONSTRAINT `ck_users_role` CHECK ((`role` in (_utf8mb4'Admin',_utf8mb4'Teacher'))),
  CONSTRAINT `ck_users_status` CHECK ((`status` in (_utf8mb4'Active',_utf8mb4'Disabled'))),
  CONSTRAINT `ck_users_teacher_profile` CHECK ((((cast(`role` as char charset binary) = _utf8mb4'Teacher') and (`teacher_code` is not null) and (`full_name` is not null) and (`gender` is not null) and (`dob` is not null) and (`phone` is not null) and (`address` is not null) and (`qualification` is not null) and (`designation` is not null) and (`joining_date` is not null) and (`employment_status` is not null) and (`teacher_created_at` is not null) and (`teacher_updated_at` is not null)) or ((cast(`role` as char charset binary) = _utf8mb4'Admin') and (`teacher_code` is null)))),
  CONSTRAINT `ck_users_teacher_values` CHECK ((((`teacher_code` is null) or (regexp_like(`teacher_code`,_utf8mb4'^TCH[0-9]{4}$',_utf8mb4'c') and (substr(`teacher_code`,4) <> _utf8mb4'0000'))) and ((`employment_status` is null) or (`employment_status` in (_utf8mb4'Active',_utf8mb4'OnLeave',_utf8mb4'Left',_utf8mb4'Retired'))) and ((`dob` is null) or (`dob` <= `joining_date`)))),
  CONSTRAINT `ck_users_temporary_expiry` CHECK (((`must_change_password` = 1) or (`temporary_password_expires_at` is null))),
  CONSTRAINT `ck_users_username_format` CHECK ((regexp_like(`username`,_utf8mb4'^[!-?A-~]{3,50}$',_utf8mb4'c') and (`username` = (lower(`username`) collate utf8mb4_bin))))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
    ],
    'foreign_keys' => [
        <<<'SQL'
ALTER TABLE exam_classes ADD FOREIGN KEY (processed_by) REFERENCES users(id)
SQL,
        <<<'SQL'
ALTER TABLE exam_classes ADD FOREIGN KEY (verified_by) REFERENCES users(id)
SQL,
        <<<'SQL'
ALTER TABLE exam_classes ADD FOREIGN KEY (published_by) REFERENCES users(id)
SQL,
        <<<'SQL'
ALTER TABLE exam_classes ADD FOREIGN KEY (withdrawn_by) REFERENCES users(id)
SQL,
        <<<'SQL'
ALTER TABLE exam_classes ADD FOREIGN KEY (correction_event_id) REFERENCES audit_events(id)
SQL,
        <<<'SQL'
ALTER TABLE marks
 ADD CONSTRAINT fk_mark_owner FOREIGN KEY (participant_id,exam_class_id,class_id,section_label) REFERENCES exam_participants(id,exam_class_id,class_id,section_label),
 ADD CONSTRAINT fk_mark_subject FOREIGN KEY (exam_subject_id,exam_class_id,class_id) REFERENCES exam_subjects(id,exam_class_id,class_id),
 ADD CONSTRAINT fk_mark_author FOREIGN KEY (author_id) REFERENCES users(id),
 ADD CONSTRAINT fk_mark_assignment FOREIGN KEY (original_assignment_id) REFERENCES teacher_assignments(id),
 ADD CONSTRAINT fk_mark_editor FOREIGN KEY (last_editor_id) REFERENCES users(id),
 ADD CONSTRAINT fk_mark_submitter FOREIGN KEY (submitted_by) REFERENCES users(id),
 ADD CONSTRAINT fk_mark_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id),
 ADD CONSTRAINT fk_mark_correction FOREIGN KEY (correction_authorized_by) REFERENCES users(id),
 ADD CONSTRAINT fk_mark_evidence FOREIGN KEY (audit_id) REFERENCES audit_events(id)
SQL,
        <<<'SQL'
ALTER TABLE marks_imports ADD CONSTRAINT fk_import_subject FOREIGN KEY (exam_subject_id) REFERENCES exam_subjects(id)
SQL,
        <<<'SQL'
ALTER TABLE exam_participants ADD CONSTRAINT fk_participant_allocator FOREIGN KEY (allocated_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE enrollments ADD CONSTRAINT fk_enrollments_allocator FOREIGN KEY (allocated_by) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `audit_events` ADD CONSTRAINT `fk_audit_events_1` FOREIGN KEY (`actor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE classes ADD CONSTRAINT fk_classes_session FOREIGN KEY (session_id) REFERENCES academic_sessions(id) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE classes ADD CONSTRAINT fk_classes_progression_exam FOREIGN KEY (progression_exam_class_id,id,session_id) REFERENCES exam_classes(id,class_id,session_id) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `enrollments` ADD CONSTRAINT `fk_enrollments_1` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `enrollments` ADD CONSTRAINT `fk_enrollments_2` FOREIGN KEY (`class_id`,`session_id`) REFERENCES `classes` (`id`,`session_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `enrollments` ADD CONSTRAINT `fk_enrollments_3` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `enrollments` ADD CONSTRAINT `fk_enrollments_5` FOREIGN KEY (`previous_enrollment_id`) REFERENCES `enrollments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `enrollments` ADD CONSTRAINT `fk_enrollments_6` FOREIGN KEY (`confirmed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `exam_classes` ADD CONSTRAINT `fk_exam_classes_1` FOREIGN KEY (`exam_id`,`session_id`) REFERENCES `examinations` (`id`,`session_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `exam_classes` ADD CONSTRAINT `fk_exam_classes_2` FOREIGN KEY (`class_id`,`session_id`) REFERENCES `classes` (`id`,`session_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `exam_classes` ADD CONSTRAINT `fk_exam_classes_4` FOREIGN KEY (`roster_confirmed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `exam_participants` ADD CONSTRAINT `fk_exam_participants_1` FOREIGN KEY (`recorded_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `exam_participants` ADD CONSTRAINT `fk_exam_participants_2` FOREIGN KEY (`exam_class_id`,`exam_id`,`class_id`) REFERENCES `exam_classes` (`id`,`exam_id`,`class_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `exam_participants` ADD CONSTRAINT `fk_exam_participants_3` FOREIGN KEY (`enrollment_id`,`student_id`,`class_id`,`section_label`) REFERENCES `enrollments` (`id`,`student_id`,`class_id`,`section_label`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `exam_subjects` ADD CONSTRAINT `fk_exam_subjects_1` FOREIGN KEY (`exam_class_id`,`class_id`) REFERENCES `exam_classes` (`id`,`class_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `exam_subjects` ADD CONSTRAINT `fk_exam_subjects_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `examinations` ADD CONSTRAINT `fk_examinations_1` FOREIGN KEY (`session_id`) REFERENCES `academic_sessions` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_imports` ADD CONSTRAINT `fk_marks_imports_2` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_imports` ADD CONSTRAINT `fk_marks_imports_3` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `result_access_grants` ADD CONSTRAINT `fk_result_access_grants_1` FOREIGN KEY (`session_id`) REFERENCES `sessions` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE result_access_grants ADD CONSTRAINT fk_grant_owner FOREIGN KEY (student_result_id,exam_class_id,student_id) REFERENCES student_results(id,exam_class_id,student_id) ON DELETE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `result_access_grants` ADD CONSTRAINT `fk_result_access_grants_4` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `sessions` ADD CONSTRAINT `fk_sessions_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE student_results ADD CONSTRAINT fk_result_owner FOREIGN KEY (participant_id,student_id,exam_class_id) REFERENCES exam_participants(id,student_id,exam_class_id)
SQL,
        <<<'SQL'
ALTER TABLE `teacher_assignments` ADD CONSTRAINT `fk_teacher_assignments_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `teacher_assignments` ADD CONSTRAINT `fk_teacher_assignments_3` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `teacher_assignments` ADD CONSTRAINT `fk_teacher_assignments_4` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `teacher_assignments` ADD CONSTRAINT `fk_teacher_assignments_user` FOREIGN KEY (`teacher_user_id`,`teacher_role`) REFERENCES `users` (`id`,`role`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
    ],
    'triggers' => [
        <<<'SQL'
CREATE TRIGGER trg_class_pending BEFORE INSERT ON exam_classes FOR EACH ROW BEGIN
 IF NEW.result_state<>'Pending' OR NEW.result_generation<>0 OR NEW.revision<>1 OR NEW.correction_event_id IS NOT NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Class results start pending'; END IF;
END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_class_workflow BEFORE UPDATE ON exam_classes FOR EACH ROW BEGIN
 IF NEW.grant_epoch<OLD.grant_epoch OR NEW.revision<OLD.revision OR NEW.result_generation<OLD.result_generation THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Result counters cannot regress'; END IF;
 IF OLD.result_state<>'Pending' AND (NOT (OLD.exam_id <=> NEW.exam_id) OR NOT (OLD.session_id <=> NEW.session_id) OR NOT (OLD.class_id <=> NEW.class_id) OR NOT (OLD.source_revision <=> NEW.source_revision) OR NOT (OLD.configuration_revision <=> NEW.configuration_revision) OR NOT (OLD.roster_revision <=> NEW.roster_revision) OR NOT (OLD.roster_confirmed_by <=> NEW.roster_confirmed_by) OR NOT (OLD.roster_confirmed_at <=> NEW.roster_confirmed_at) OR NOT (OLD.grading_version <=> NEW.grading_version)) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Frozen class source requires controlled invalidation'; END IF;
 IF OLD.result_state IN ('Published','Withdrawn') AND (NOT (OLD.published_at <=> NEW.published_at) OR NOT (OLD.published_by <=> NEW.published_by) OR NOT (OLD.publication_reason <=> NEW.publication_reason) OR NOT (OLD.backup_reference <=> NEW.backup_reference) OR NOT (OLD.template_version <=> NEW.template_version) OR NEW.result_state NOT IN ('Published','Withdrawn')) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Published class remains sealed'; END IF;
 IF OLD.result_state='Withdrawn' AND (NOT (OLD.withdrawn_at <=> NEW.withdrawn_at) OR NOT (OLD.withdrawn_by <=> NEW.withdrawn_by) OR NOT (OLD.withdrawal_reason <=> NEW.withdrawal_reason) OR NOT (OLD.withdrawal_category <=> NEW.withdrawal_category) OR NEW.result_state<>'Withdrawn') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Withdrawal is terminal'; END IF;
 IF OLD.result_state=NEW.result_state AND (NOT (OLD.processing_request_key <=> NEW.processing_request_key) OR NOT (OLD.input_digest <=> NEW.input_digest) OR NOT (OLD.processed_by <=> NEW.processed_by) OR NOT (OLD.processed_at <=> NEW.processed_at) OR NOT (OLD.processed_source_revision <=> NEW.processed_source_revision) OR NOT (OLD.result_generation <=> NEW.result_generation) OR NOT (OLD.verified_by <=> NEW.verified_by) OR NOT (OLD.verified_at <=> NEW.verified_at) OR NOT (OLD.verified_source_revision <=> NEW.verified_source_revision) OR NOT (OLD.correction_event_id <=> NEW.correction_event_id)) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Result provenance is immutable'; END IF;
 IF NEW.result_state<>OLD.result_state THEN
 IF NEW.revision<>OLD.revision+1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Result revision required'; END IF;
 CASE
 WHEN OLD.result_state='Pending' AND NEW.result_state='Processed' THEN
 IF NEW.result_generation<>OLD.result_generation+1 OR OLD.roster_confirmed_at IS NULL
 OR NOT EXISTS(SELECT 1 FROM examinations WHERE id=OLD.exam_id AND status='Processing')
 OR NOT EXISTS(SELECT 1 FROM student_results WHERE exam_class_id=OLD.id)
 OR (SELECT COUNT(*) FROM student_results WHERE exam_class_id=OLD.id)<>(SELECT COUNT(*) FROM exam_participants WHERE exam_class_id=OLD.id AND roster_status='Included')
 OR EXISTS(SELECT 1 FROM marks WHERE exam_class_id=OLD.id AND status<>'Verified')
 OR NOT EXISTS(SELECT 1 FROM exam_subjects WHERE exam_class_id=OLD.id)
 OR (SELECT COUNT(*) FROM marks WHERE exam_class_id=OLD.id)<>(SELECT COUNT(*) FROM student_results WHERE exam_class_id=OLD.id)*(SELECT COUNT(*) FROM exam_subjects WHERE exam_class_id=OLD.id) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Complete class of verified marks required'; END IF;
 WHEN NEW.result_state='Pending' AND OLD.result_state IN ('Processed','Verified') THEN
 IF NEW.result_generation<>OLD.result_generation OR NEW.correction_event_id IS NULL OR NEW.correction_event_id<=>OLD.correction_event_id
 OR NOT EXISTS(SELECT 1 FROM audit_events a JOIN marks m ON m.id=a.entity_id JOIN users u ON u.id=a.actor_id JOIN examinations e ON e.id=OLD.exam_id
 WHERE a.id=NEW.correction_event_id AND a.action='marks.correction_authorized' AND a.entity_type='Mark'
 AND m.exam_class_id=OLD.id AND m.status='Verified' AND e.status='Processing' AND u.status='Active' AND u.role='Admin'
 AND LENGTH(TRIM(a.reason))>0 AND JSON_EXTRACT(a.before_data,'$.revision')=m.revision AND JSON_EXTRACT(a.before_data,'$.source_revision')=OLD.source_revision) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Audited unpublished correction required'; END IF;
 WHEN OLD.result_state='Processed' AND NEW.result_state='Verified' THEN
 IF NOT (OLD.processing_request_key <=> NEW.processing_request_key) OR NOT (OLD.input_digest <=> NEW.input_digest) OR NOT (OLD.processed_by <=> NEW.processed_by) OR NOT (OLD.processed_at <=> NEW.processed_at) OR NOT (OLD.processed_source_revision <=> NEW.processed_source_revision) OR NOT (OLD.result_generation <=> NEW.result_generation) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Processed header changed'; END IF;
 WHEN OLD.result_state='Verified' AND NEW.result_state='Published' THEN
 IF NOT (OLD.processing_request_key <=> NEW.processing_request_key) OR NOT (OLD.input_digest <=> NEW.input_digest) OR NOT (OLD.processed_by <=> NEW.processed_by) OR NOT (OLD.processed_at <=> NEW.processed_at) OR NOT (OLD.processed_source_revision <=> NEW.processed_source_revision) OR NOT (OLD.result_generation <=> NEW.result_generation) OR NOT (OLD.verified_by <=> NEW.verified_by) OR NOT (OLD.verified_at <=> NEW.verified_at) OR NOT (OLD.verified_source_revision <=> NEW.verified_source_revision) OR NEW.grant_epoch<>OLD.grant_epoch+1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Verified header changed'; END IF;
 WHEN OLD.result_state='Published' AND NEW.result_state='Withdrawn' THEN
 IF NOT (OLD.processing_request_key <=> NEW.processing_request_key) OR NOT (OLD.input_digest <=> NEW.input_digest) OR NOT (OLD.processed_by <=> NEW.processed_by) OR NOT (OLD.processed_at <=> NEW.processed_at) OR NOT (OLD.processed_source_revision <=> NEW.processed_source_revision) OR NOT (OLD.result_generation <=> NEW.result_generation) OR NOT (OLD.verified_by <=> NEW.verified_by) OR NOT (OLD.verified_at <=> NEW.verified_at) OR NOT (OLD.verified_source_revision <=> NEW.verified_source_revision) OR NEW.grant_epoch<>OLD.grant_epoch+1 OR EXISTS(SELECT 1 FROM student_results WHERE exam_class_id=OLD.id AND lookup_digest IS NOT NULL) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Clear all class indexes before withdrawal'; END IF;
 ELSE SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid class result transition'; END CASE;
 END IF;
END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_result_insert BEFORE INSERT ON student_results FOR EACH ROW BEGIN
 IF NEW.lookup_digest IS NOT NULL OR NOT EXISTS(SELECT 1 FROM exam_classes c JOIN exam_participants p ON p.exam_class_id=c.id
 WHERE c.id=NEW.exam_class_id AND c.result_state='Pending' AND c.roster_confirmed_at IS NOT NULL AND p.id=NEW.participant_id AND p.roster_status='Included' FOR SHARE) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Only included students in a pending class can receive results'; END IF;
END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_result_delete BEFORE DELETE ON student_results FOR EACH ROW BEGIN
 IF NOT EXISTS(SELECT 1 FROM exam_classes WHERE id=OLD.exam_class_id AND result_state='Pending' FOR SHARE) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sealed results cannot be deleted'; END IF;
END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_result_seal BEFORE UPDATE ON student_results FOR EACH ROW BEGIN
 IF NOT (OLD.id <=> NEW.id) OR NOT (OLD.exam_class_id <=> NEW.exam_class_id) OR NOT (OLD.student_id <=> NEW.student_id) OR NOT (OLD.participant_id <=> NEW.participant_id) OR NOT (OLD.applicable_max_total <=> NEW.applicable_max_total) OR NOT (OLD.obtained_total <=> NEW.obtained_total) OR NOT (OLD.percentage_display <=> NEW.percentage_display) OR NOT (OLD.weighted_grade_sum <=> NEW.weighted_grade_sum) OR NOT (OLD.credit_sum <=> NEW.credit_sum) OR NOT (OLD.gpa_display <=> NEW.gpa_display) OR NOT (OLD.result_status <=> NEW.result_status) OR NOT (OLD.comparability_signature <=> NEW.comparability_signature) OR NOT (OLD.rank_number <=> NEW.rank_number) OR NOT (OLD.document_digest <=> NEW.document_digest) OR NOT (OLD.created_at <=> NEW.created_at) OR NOT (CAST(NEW.document_snapshot AS BINARY)<=>CAST(OLD.document_snapshot AS BINARY)) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sealed academic output is immutable'; END IF;
 IF NOT EXISTS(SELECT 1 FROM exam_classes WHERE id=OLD.exam_class_id AND result_state='Published' FOR SHARE) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Lookup changes require a published class'; END IF;
END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_marks_freeze BEFORE DELETE ON marks FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Frozen marks cannot be deleted'
SQL,
        <<<'SQL'
CREATE TRIGGER trg_marks_seed BEFORE INSERT ON marks FOR EACH ROW BEGIN
 IF NEW.status<>'Pending' OR NEW.revision<>1 OR NOT EXISTS (
 SELECT 1 FROM exam_participants p JOIN exam_classes c ON c.id=p.exam_class_id
 WHERE p.id=NEW.participant_id AND p.roster_status='Included' AND c.roster_confirmed_at IS NULL) THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Only Included pending roster rows may be initialized'; END IF;
END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_marks_transition BEFORE UPDATE ON marks FOR EACH ROW BEGIN
 DECLARE tm DECIMAL(8,2);
 DECLARE pm DECIMAL(8,2);
 DECLARE phase_name VARCHAR(20);
 DECLARE event_actor BIGINT UNSIGNED;
 DECLARE event_action VARCHAR(80);
 DECLARE event_role VARCHAR(12);
 IF OLD.id<>NEW.id OR OLD.participant_id<>NEW.participant_id OR OLD.exam_class_id<>NEW.exam_class_id
    OR OLD.class_id<>NEW.class_id OR BINARY OLD.section_label<>BINARY NEW.section_label OR OLD.exam_subject_id<>NEW.exam_subject_id
    OR NEW.revision<>OLD.revision+1 OR OLD.created_at<>NEW.created_at
    OR (OLD.author_id IS NOT NULL AND (NOT(OLD.author_id <=> NEW.author_id) OR NOT (OLD.original_assignment_id <=> NEW.original_assignment_id))) THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Mark identity, revision and original authorship are protected'; END IF;
 SELECT s.theory_max,s.practical_max,e.status INTO tm,pm,phase_name FROM exam_subjects s
 JOIN exam_classes c ON c.id=s.exam_class_id JOIN examinations e ON e.id=c.exam_id
 JOIN exam_participants p ON p.exam_class_id=c.id
 WHERE s.id=OLD.exam_subject_id AND p.id=OLD.participant_id AND p.roster_status='Included'
 AND c.roster_confirmed_at IS NOT NULL AND e.configuration_locked_at IS NOT NULL AND c.published_at IS NULL FOR SHARE;
 IF phase_name IS NULL OR phase_name NOT IN ('Marks Entry','Processing')
    OR (phase_name='Processing' AND OLD.status<>'Verified' AND OLD.correction_authorized_by IS NULL) THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Locked or published marks cannot change'; END IF;
 SELECT a.actor_id,a.action,u.role INTO event_actor,event_action,event_role FROM audit_events a JOIN users u ON u.id=a.actor_id
 JOIN exam_classes c ON c.id=NEW.exam_class_id
 WHERE a.id=NEW.audit_id AND a.entity_type='Mark' AND a.entity_id=OLD.id AND u.status='Active'
 AND JSON_EXTRACT(a.before_data,'$.revision')=OLD.revision AND JSON_EXTRACT(a.after_data,'$.revision')=NEW.revision
 AND JSON_EXTRACT(a.before_data,'$.source_revision')=c.source_revision
 AND JSON_UNQUOTE(JSON_EXTRACT(a.after_data,'$.status'))=NEW.status
 AND (NEW.status NOT IN ('Verified','Returned') OR (BINARY a.reason=BINARY NEW.review_reason AND u.role='Admin')) FOR SHARE;
 IF event_actor IS NULL OR NOT (
    (NEW.status='Draft' AND OLD.status IN ('Pending','Draft','Returned') AND event_action='marks.draft_saved' AND NEW.last_editor_id=event_actor)
    OR (NEW.status='Submitted' AND OLD.status='Draft' AND event_action='marks.submitted' AND NEW.submitted_by=event_actor)
    OR (NEW.status='Verified' AND OLD.status='Submitted' AND event_action='marks.verified' AND NEW.reviewed_by=event_actor)
    OR (NEW.status='Returned' AND OLD.status='Submitted' AND event_action='marks.returned' AND NEW.reviewed_by=event_actor)
    OR (NEW.status='Returned' AND OLD.status='Verified' AND event_action='marks.correction_authorized'
        AND NEW.correction_authorized_by=event_actor AND NEW.reviewed_by=event_actor AND NEW.correction_authorized_at IS NOT NULL
        AND EXISTS(SELECT 1 FROM exam_classes WHERE id=OLD.exam_class_id AND result_state='Pending'))
 ) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid or unaudited mark transition'; END IF;
 IF NEW.status<>'Draft' AND (NOT (NEW.theory_mark <=> OLD.theory_mark) OR NOT (NEW.practical_mark <=> OLD.practical_mark)
    OR NEW.theory_absent<>OLD.theory_absent OR NEW.practical_absent<>OLD.practical_absent OR NOT (NEW.last_editor_id <=> OLD.last_editor_id)) THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Submitted scores and authorship are locked'; END IF;
 IF OLD.status<>'Verified' AND NEW.status<>'Verified' AND (NOT (OLD.correction_authorized_by <=> NEW.correction_authorized_by)
    OR NOT (OLD.correction_authorized_at <=> NEW.correction_authorized_at)) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Correction requires Verified authorization'; END IF;
 IF NEW.status IN ('Returned','Verified') AND (NOT (NEW.submitted_by <=> OLD.submitted_by) OR NOT (NEW.submitted_at <=> OLD.submitted_at)) THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Review cannot alter submission provenance'; END IF;
 IF (tm IS NULL AND (NEW.theory_mark IS NOT NULL OR NEW.theory_absent)) OR (pm IS NULL AND (NEW.practical_mark IS NOT NULL OR NEW.practical_absent))
    OR (NEW.status<>'Returned' AND (NEW.theory_mark>tm OR NEW.practical_mark>pm)) OR (NEW.status IN ('Submitted','Verified') AND
       ((tm IS NOT NULL AND NEW.theory_mark IS NULL AND NOT NEW.theory_absent) OR (pm IS NOT NULL AND NEW.practical_mark IS NULL AND NOT NEW.practical_absent))) THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid component bounds or incomplete submission'; END IF;
END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_symbol_counter BEFORE UPDATE ON school_profile FOR EACH ROW BEGIN
 IF NEW.next_symbol<OLD.next_symbol THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Symbol counter cannot decrease'; END IF;
END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_participant_symbol BEFORE UPDATE ON exam_participants FOR EACH ROW BEGIN
 IF OLD.symbol IS NOT NULL AND (NEW.id<>OLD.id OR NEW.exam_id<>OLD.exam_id OR NEW.exam_class_id<>OLD.exam_class_id
 OR NEW.student_id<>OLD.student_id OR NEW.enrollment_id<>OLD.enrollment_id OR NEW.class_id<>OLD.class_id
 OR BINARY NEW.section_label<>BINARY OLD.section_label OR NOT (BINARY NEW.symbol <=> BINARY OLD.symbol)
 OR NOT (NEW.allocation_mode <=> OLD.allocation_mode) OR NOT (NEW.allocation_bs_year <=> OLD.allocation_bs_year)
 OR NOT (NEW.allocated_by <=> OLD.allocated_by) OR NOT (NEW.allocated_at <=> OLD.allocated_at)) THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Allocated symbol and ownership are immutable'; END IF;
END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_participant_retention BEFORE DELETE ON exam_participants FOR EACH ROW
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Participants are permanent'
SQL,
        <<<'SQL'
CREATE TRIGGER trg_enrollments_identity BEFORE UPDATE ON enrollments FOR EACH ROW BEGIN
 IF NOT (NEW.id <=> OLD.id) OR NEW.student_id<>OLD.student_id OR NEW.session_id<>OLD.session_id OR NEW.class_id<>OLD.class_id OR BINARY NEW.section_label<>BINARY OLD.section_label OR NEW.roll_number<>OLD.roll_number OR NEW.allocation_mode<>OLD.allocation_mode OR NEW.allocated_by<>OLD.allocated_by OR NEW.allocated_at<>OLD.allocated_at OR NOT (NEW.previous_enrollment_id <=> OLD.previous_enrollment_id) OR NEW.change_kind<>OLD.change_kind THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Enrollment identity and permanent roll ownership are immutable'; END IF;
 IF (OLD.roll_next_number IS NULL AND NEW.roll_next_number IS NOT NULL) OR (OLD.roll_next_number IS NOT NULL AND (NEW.roll_next_number IS NULL OR NEW.roll_next_number<OLD.roll_next_number)) THEN
 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Roll counter anchor cannot move or decrease'; END IF;
END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_enrollments_no_delete BEFORE DELETE ON enrollments FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Permanent enrollment roll ownership cannot be deleted'
SQL,
        <<<'SQL'
CREATE TRIGGER trg_enrollments_section_insert BEFORE INSERT ON enrollments FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_enrollments_section_update BEFORE UPDATE ON enrollments FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_exam_participants_section_insert BEFORE INSERT ON exam_participants FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_exam_participants_section_update BEFORE UPDATE ON exam_participants FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_teacher_assignments_section_insert BEFORE INSERT ON teacher_assignments FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_teacher_assignments_section_update BEFORE UPDATE ON teacher_assignments FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_audit_events_no_update BEFORE UPDATE ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Academic audit events are append-only'
SQL,
        <<<'SQL'
CREATE TRIGGER trg_audit_events_no_delete BEFORE DELETE ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Academic audit events are append-only'
SQL,
        <<<'SQL'
CREATE TRIGGER trg_examinations_identity BEFORE UPDATE ON examinations FOR EACH ROW BEGIN
                IF NOT (NEW.id <=> OLD.id) OR NOT (NEW.code <=> OLD.code) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Examination identity is immutable';
                END IF;
                IF OLD.symbol_year_locked_at IS NOT NULL AND
                    (NOT (NEW.symbol_year_locked_at <=> OLD.symbol_year_locked_at) OR NEW.symbol_bs_year <> OLD.symbol_bs_year) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Examination symbol year lock is permanent';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_marks_imports_history BEFORE UPDATE ON marks_imports FOR EACH ROW BEGIN
                IF NEW.id<>OLD.id OR NEW.exam_subject_id<>OLD.exam_subject_id OR BINARY NEW.section_label<>BINARY OLD.section_label OR NEW.requested_by<>OLD.requested_by
                    OR NOT (NEW.request_key <=> OLD.request_key) OR NOT (CAST(NEW.template_version AS BINARY) <=> CAST(OLD.template_version AS BINARY))
                    OR NEW.expected_source_revision<>OLD.expected_source_revision OR NEW.expected_configuration_revision<>OLD.expected_configuration_revision
                    OR NEW.expected_roster_revision<>OLD.expected_roster_revision OR NOT (NEW.metadata_snapshot <=> OLD.metadata_snapshot)
                    OR NOT (CAST(NEW.source_name AS BINARY) <=> CAST(OLD.source_name AS BINARY)) OR NOT (NEW.file_checksum <=> OLD.file_checksum)
                    OR NEW.size_bytes<>OLD.size_bytes OR NEW.created_at<>OLD.created_at THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Import source identity and revision metadata are immutable';
                END IF;
                IF OLD.status IN ('Cancelled','Applied') AND NOT (CAST(NEW.status AS BINARY) <=> CAST(OLD.status AS BINARY)) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cancelled and Applied imports are terminal';
                END IF;
                IF NEW.status='Cancelled' AND OLD.status NOT IN ('Uploaded','Validated','Cancelled') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only unapplied Uploaded or Validated imports may be cancelled';
                END IF;
                IF OLD.status='Cancelled' AND (NOT (NEW.cancelled_by <=> OLD.cancelled_by) OR NOT (NEW.cancelled_at <=> OLD.cancelled_at)
                    OR NOT (CAST(NEW.cancel_reason AS BINARY) <=> CAST(OLD.cancel_reason AS BINARY))) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Import cancellation history is immutable';
                END IF;
                IF OLD.applied_at IS NOT NULL AND NOT (NEW.applied_at <=> OLD.applied_at) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Import application history is immutable';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_users_teacher_identity BEFORE UPDATE ON users FOR EACH ROW BEGIN IF OLD.teacher_code IS NOT NULL AND (NOT(NEW.id<=>OLD.id) OR NOT(NEW.teacher_code<=>OLD.teacher_code)
            OR BINARY NEW.role<>BINARY OLD.role)
            THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Teacher identity is immutable'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_users_teacher_no_delete BEFORE DELETE ON users FOR EACH ROW BEGIN IF OLD.teacher_code IS NOT NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Retain Teacher identity; disable account instead'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_classes_identity BEFORE UPDATE ON classes FOR EACH ROW BEGIN IF (NEW.session_id<>OLD.session_id OR NEW.section_mode<>OLD.section_mode OR BINARY NEW.name_normalized<>BINARY OLD.name_normalized) AND (EXISTS(SELECT 1 FROM enrollments WHERE class_id=OLD.id) OR EXISTS(SELECT 1 FROM teacher_assignments WHERE class_id=OLD.id) OR EXISTS(SELECT 1 FROM exam_classes WHERE class_id=OLD.id)) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Used class identity and section mode are immutable'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_classes_revision BEFORE UPDATE ON classes FOR EACH ROW BEGIN IF (NOT(NEW.session_id<=>OLD.session_id) OR NOT(NEW.name<=>OLD.name) OR NOT(NEW.name_normalized<=>OLD.name_normalized) OR NOT(NEW.display_order<=>OLD.display_order) OR NOT(NEW.section_mode<=>OLD.section_mode) OR NOT(NEW.status<=>OLD.status) OR NOT(NEW.is_final_class<=>OLD.is_final_class) OR NOT(NEW.progression_exam_class_id<=>OLD.progression_exam_class_id)) THEN IF NEW.revision<>OLD.revision+1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Class revision increment required'; END IF; ELSEIF NEW.revision<>OLD.revision THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unchanged class revision'; END IF; END
SQL,
    ],
];
