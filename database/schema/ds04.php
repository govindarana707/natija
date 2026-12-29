<?php

// DS04 clean development baseline: schema only; no operational records or credentials.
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
        'enrollment_subject_choices' => <<<'SQL'
CREATE TABLE `enrollment_subject_choices` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `enrollment_id` bigint unsigned NOT NULL,
  `class_id` bigint unsigned NOT NULL,
  `subject_id` bigint unsigned NOT NULL,
  `selected_at` datetime(6) NOT NULL,
  `ended_at` datetime(6) DEFAULT NULL,
  `active_guard` tinyint unsigned GENERATED ALWAYS AS (if((`ended_at` is null),1,NULL)) STORED,
  `selected_by` bigint unsigned NOT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_enrollment_subject_choices_1` (`enrollment_id`,`subject_id`,`active_guard`),
  CONSTRAINT `ck_enrollment_subject_choices_dates` CHECK (((`ended_at` is null) or (`ended_at` >= `selected_at`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'enrollments' => <<<'SQL'
CREATE TABLE `enrollments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_id` bigint unsigned NOT NULL,
  `session_id` bigint unsigned NOT NULL,
  `class_id` bigint unsigned NOT NULL,
  `section_label` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  `roll_allocation_id` bigint unsigned DEFAULT NULL,
  `previous_enrollment_id` bigint unsigned DEFAULT NULL,
  `change_kind` varchar(12) NOT NULL DEFAULT 'Entry',
  `starts_on` date NOT NULL,
  `ends_on` date DEFAULT NULL,
  `status` varchar(15) NOT NULL DEFAULT 'Pending',
  `active_student_id` bigint unsigned GENERATED ALWAYS AS (if((`status` = _utf8mb4'Active'),`student_id`,NULL)) STORED,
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
  UNIQUE KEY `uq_enrollments_1` (`session_id`,`active_student_id`),
  KEY `enrollments_student_id_session_id_index` (`student_id`,`session_id`),
  KEY `enrollments_cohort_id_status_index` (`class_id`,`section_label`,`status`),
  KEY `enrollments_previous_enrollment_id_index` (`previous_enrollment_id`),
  CONSTRAINT `ck_enrollments_active_dates` CHECK (((`status` <> _utf8mb4'Active') or (`ends_on` is null))),
  CONSTRAINT `ck_enrollments_change_kind` CHECK ((`change_kind` in (_utf8mb4'Entry',_utf8mb4'Transfer',_utf8mb4'Promotion',_utf8mb4'Repeat',_utf8mb4'Reentry'))),
  CONSTRAINT `ck_enrollments_dates` CHECK (((`ends_on` is null) or (`ends_on` >= `starts_on`))),
  CONSTRAINT `ck_enrollments_reason` CHECK ((char_length(trim(`change_reason`)) > 0)),
  CONSTRAINT `ck_enrollments_revision` CHECK ((`revision` >= 1)),
  CONSTRAINT `ck_enrollments_status` CHECK ((`status` in (_utf8mb4'Pending',_utf8mb4'Active',_utf8mb4'Transferred',_utf8mb4'Promoted',_utf8mb4'Repeated',_utf8mb4'Graduated',_utf8mb4'Withdrawn',_utf8mb4'Completed',_utf8mb4'Cancelled'))),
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
  `grading_policy_id` bigint unsigned NOT NULL,
  `configuration_revision` bigint unsigned NOT NULL DEFAULT '1',
  `roster_revision` bigint unsigned NOT NULL DEFAULT '1',
  `source_revision` bigint unsigned NOT NULL DEFAULT '1',
  `roster_confirmed_by` bigint unsigned DEFAULT NULL,
  `roster_confirmed_at` datetime(6) DEFAULT NULL,
  `last_run_number` bigint unsigned NOT NULL DEFAULT '0',
  `current_publication_id` bigint unsigned DEFAULT NULL,
  `grant_epoch` bigint unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_classes_1` (`exam_id`,`class_id`),
  UNIQUE KEY `uq_exam_classes_2` (`id`,`class_id`),
  UNIQUE KEY `uq_exam_classes_3` (`id`,`exam_id`,`class_id`),
  KEY `exam_classes_class_offering_id_index` (`class_id`),
  KEY `exam_classes_current_publication_id_index` (`current_publication_id`),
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
  `optional_zero_confirmed_by` bigint unsigned DEFAULT NULL,
  `optional_zero_confirmed_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_participants_1` (`exam_id`,`student_id`),
  UNIQUE KEY `uq_exam_participants_2` (`id`,`exam_class_id`,`class_id`,`section_label`),
  UNIQUE KEY `uq_exam_participants_3` (`id`,`exam_class_id`),
  KEY `exam_participants_enrollment_id_index` (`enrollment_id`),
  CONSTRAINT `ck_exam_participants_reason_revision` CHECK (((char_length(trim(`reason`)) > 0) and (`roster_revision` >= 1))),
  CONSTRAINT `ck_exam_participants_roll_snapshot` CHECK (((`roll_snapshot` is null) or regexp_like(`roll_snapshot`,_utf8mb4'^[1-9][0-9]{0,3}$',_utf8mb4'c'))),
  CONSTRAINT `ck_exam_participants_roster_status` CHECK ((`roster_status` in (_utf8mb4'Included',_utf8mb4'Excluded'))),
  CONSTRAINT `ck_participants_optional_zero` CHECK (((`optional_zero_confirmed_by` is null) = (`optional_zero_confirmed_at` is null))),
  CONSTRAINT `ck_exam_participants_section` CHECK (BINARY section_label=BINARY UPPER(TRIM(section_label)) AND NOT REGEXP_LIKE(section_label,'[[:cntrl:]]|  '))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'exam_schedules' => <<<'SQL'
CREATE TABLE `exam_schedules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exam_subject_id` bigint unsigned NOT NULL,
  `starts_at` datetime(6) NOT NULL,
  `ends_at` datetime(6) NOT NULL,
  `revision` bigint unsigned NOT NULL DEFAULT '1',
  `location` varchar(150) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_schedules_1` (`exam_subject_id`),
  KEY `exam_schedules_starts_at_ends_at_index` (`starts_at`,`ends_at`),
  CONSTRAINT `ck_exam_schedules_dates` CHECK (((`ends_at` > `starts_at`) and (`revision` >= 1)))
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
        'exam_types' => <<<'SQL'
CREATE TABLE `exam_types` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(60) NOT NULL,
  `name_normalized` varchar(60) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_exam_types_1` (`name_normalized`),
  CONSTRAINT `ck_exam_types_is_active` CHECK ((`is_active` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'examinations' => <<<'SQL'
CREATE TABLE `examinations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `session_id` bigint unsigned NOT NULL,
  `exam_type_id` bigint unsigned NOT NULL,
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
  UNIQUE KEY `uq_examinations_2` (`session_id`,`name_normalized`),
  UNIQUE KEY `uq_examinations_3` (`id`,`session_id`),
  UNIQUE KEY `uq_examinations_1` (`code`),
  KEY `examinations_session_id_status_index` (`session_id`,`status`),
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
        'grading_bands' => <<<'SQL'
CREATE TABLE `grading_bands` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `grading_policy_id` bigint unsigned NOT NULL,
  `lower_percent` decimal(5,2) NOT NULL,
  `upper_percent` decimal(5,2) NOT NULL,
  `upper_inclusive` tinyint(1) NOT NULL DEFAULT '0',
  `grade_code` varchar(8) NOT NULL,
  `grade_point` decimal(6,2) DEFAULT NULL,
  `is_ng` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_grading_bands_1` (`grading_policy_id`,`lower_percent`),
  UNIQUE KEY `uq_grading_bands_2` (`grading_policy_id`,`grade_code`),
  CONSTRAINT `ck_grading_bands_bounds` CHECK (((`lower_percent` >= 0) and (`lower_percent` < `upper_percent`) and (`upper_percent` <= 100))),
  CONSTRAINT `ck_grading_bands_is_ng` CHECK ((`is_ng` in (0,1))),
  CONSTRAINT `ck_grading_bands_ng_code` CHECK ((`is_ng` = (`grade_code` = _utf8mb4'NG'))),
  CONSTRAINT `ck_grading_bands_points` CHECK ((((`is_ng` = 1) and (`grade_point` is null)) or ((`is_ng` = 0) and (`grade_point` is not null) and (`grade_point` >= 0)))),
  CONSTRAINT `ck_grading_bands_top` CHECK ((((`upper_inclusive` = 1) and (`upper_percent` = 100)) or ((`upper_inclusive` = 0) and (`upper_percent` < 100)))),
  CONSTRAINT `ck_grading_bands_upper_inclusive` CHECK ((`upper_inclusive` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'grading_policies' => <<<'SQL'
CREATE TABLE `grading_policies` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `version` int unsigned NOT NULL,
  `status` varchar(10) NOT NULL DEFAULT 'Draft',
  `rounding_mode` varchar(20) NOT NULL DEFAULT 'HALF_UP',
  `display_places` tinyint unsigned NOT NULL DEFAULT '2',
  `policy_contract` json NOT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `approved_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_grading_policies_1` (`name`,`version`),
  KEY `grading_policies_status_index` (`status`),
  CONSTRAINT `ck_grading_policies_contract` CHECK (((`version` >= 1) and (`rounding_mode` = _utf8mb4'HALF_UP') and (`display_places` = 2))),
  CONSTRAINT `ck_grading_policies_status` CHECK ((`status` in (_utf8mb4'Draft',_utf8mb4'Active',_utf8mb4'Retired')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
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
  CONSTRAINT `ck_identifier_sequences_kind` CHECK ((`kind` in (_utf8mb4'Student',_utf8mb4'Teacher',_utf8mb4'Examination',_utf8mb4'Symbol',_utf8mb4'Roll'))),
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
        'marks_batches' => <<<'SQL'
CREATE TABLE `marks_batches` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exam_subject_id` bigint unsigned NOT NULL,
  `exam_class_id` bigint unsigned NOT NULL,
  `class_id` bigint unsigned NOT NULL,
  `section_label` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  `status` varchar(12) NOT NULL DEFAULT 'Pending',
  `draft_revision` bigint unsigned NOT NULL DEFAULT '1',
  `last_submission_no` bigint unsigned NOT NULL DEFAULT '0',
  `current_submission_id` bigint unsigned DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_marks_batches_1` (`exam_subject_id`,`class_id`,`section_label`),
  UNIQUE KEY `uq_marks_batches_2` (`id`,`exam_subject_id`,`class_id`,`section_label`),
  KEY `marks_batches_exam_class_id_status_index` (`exam_class_id`,`status`),
  CONSTRAINT `ck_marks_batches_revision` CHECK ((`draft_revision` >= 1)),
  CONSTRAINT `ck_marks_batches_status` CHECK ((`status` in (_utf8mb4'Pending',_utf8mb4'Draft',_utf8mb4'Submitted',_utf8mb4'Returned',_utf8mb4'Verified'))),
  CONSTRAINT `ck_marks_batches_section` CHECK (BINARY section_label=BINARY UPPER(TRIM(section_label)) AND NOT REGEXP_LIKE(section_label,'[[:cntrl:]]|  '))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'marks_entries' => <<<'SQL'
CREATE TABLE `marks_entries` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `batch_id` bigint unsigned NOT NULL,
  `participant_subject_id` bigint unsigned NOT NULL,
  `exam_subject_id` bigint unsigned NOT NULL,
  `class_id` bigint unsigned NOT NULL,
  `section_label` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  `theory_mark` decimal(8,2) DEFAULT NULL,
  `practical_mark` decimal(8,2) DEFAULT NULL,
  `theory_absent` tinyint(1) NOT NULL DEFAULT '0',
  `practical_absent` tinyint(1) NOT NULL DEFAULT '0',
  `created_by` bigint unsigned NOT NULL,
  `created_assignment_id` bigint unsigned DEFAULT NULL,
  `last_modified_by` bigint unsigned NOT NULL,
  `revision` bigint unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_marks_entries_2` (`id`,`batch_id`),
  UNIQUE KEY `uq_marks_entries_3` (`id`,`participant_subject_id`,`batch_id`),
  UNIQUE KEY `uq_marks_entries_1` (`participant_subject_id`),
  KEY `marks_entries_batch_id_index` (`batch_id`),
  CONSTRAINT `ck_marks_entries_practical_absence` CHECK (((`practical_absent` = 0) or (`practical_mark` is null))),
  CONSTRAINT `ck_marks_entries_practical_absent` CHECK ((`practical_absent` in (0,1))),
  CONSTRAINT `ck_marks_entries_practical_nonnegative` CHECK (((`practical_mark` is null) or (`practical_mark` >= 0))),
  CONSTRAINT `ck_marks_entries_revision` CHECK ((`revision` >= 1)),
  CONSTRAINT `ck_marks_entries_theory_absence` CHECK (((`theory_absent` = 0) or (`theory_mark` is null))),
  CONSTRAINT `ck_marks_entries_theory_absent` CHECK ((`theory_absent` in (0,1))),
  CONSTRAINT `ck_marks_entries_theory_nonnegative` CHECK (((`theory_mark` is null) or (`theory_mark` >= 0))),
  CONSTRAINT `ck_marks_entries_section` CHECK (BINARY section_label=BINARY UPPER(TRIM(section_label)) AND NOT REGEXP_LIKE(section_label,'[[:cntrl:]]|  '))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'marks_imports' => <<<'SQL'
CREATE TABLE `marks_imports` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `batch_id` bigint unsigned NOT NULL,
  `requested_by` bigint unsigned NOT NULL,
  `request_key` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `template_version` varchar(40) NOT NULL,
  `expected_draft_revision` bigint unsigned NOT NULL,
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
  KEY `marks_imports_batch_id_status_index` (`batch_id`,`status`),
  KEY `marks_imports_file_checksum_index` (`file_checksum`),
  KEY `marks_imports_delete_after_index` (`delete_after`),
  CONSTRAINT `ck_marks_imports_applied` CHECK ((((`status` = _utf8mb4'Applied') and (`applied_at` is not null) and (`cancelled_at` is null)) or ((`status` <> _utf8mb4'Applied') and (`applied_at` is null)))),
  CONSTRAINT `ck_marks_imports_cancel_actor_pair` CHECK (((`cancelled_by` is null) = (`cancelled_at` is null))),
  CONSTRAINT `ck_marks_imports_cancelled` CHECK ((((`status` = _utf8mb4'Cancelled') and (`cancelled_at` is not null) and (`applied_at` is null)) or ((`status` <> _utf8mb4'Cancelled') and (`cancelled_at` is null)))),
  CONSTRAINT `ck_marks_imports_cleanup` CHECK (((`delete_after` <= (`created_at` + interval 24 hour)) and (`delete_after` >= `created_at`))),
  CONSTRAINT `ck_marks_imports_limits` CHECK (((`size_bytes` > 0) and (`size_bytes` <= 5000000) and (`row_count` <= 1000))),
  CONSTRAINT `ck_marks_imports_status` CHECK ((`status` in (_utf8mb4'Uploaded',_utf8mb4'Validated',_utf8mb4'Rejected',_utf8mb4'Applied',_utf8mb4'Expired',_utf8mb4'Cancelled'))),
  CONSTRAINT `ck_marks_imports_versions` CHECK (((`expected_draft_revision` >= 1) and (`expected_configuration_revision` >= 1) and (`expected_roster_revision` >= 1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'marks_submissions' => <<<'SQL'
CREATE TABLE `marks_submissions` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `batch_id` bigint unsigned NOT NULL,
  `submission_no` bigint unsigned NOT NULL,
  `draft_revision` bigint unsigned NOT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'Submitted',
  `submitted_by` bigint unsigned NOT NULL,
  `submitted_at` datetime(6) NOT NULL,
  `reviewed_by` bigint unsigned DEFAULT NULL,
  `reviewed_at` datetime(6) DEFAULT NULL,
  `review_reason` varchar(1000) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_marks_submissions_1` (`batch_id`,`submission_no`),
  UNIQUE KEY `uq_marks_submissions_2` (`batch_id`,`draft_revision`),
  UNIQUE KEY `uq_marks_submissions_3` (`id`,`batch_id`),
  KEY `marks_submissions_batch_id_status_index` (`batch_id`,`status`),
  CONSTRAINT `ck_marks_submissions_review` CHECK (((((`status` = _utf8mb4'Submitted') and (`reviewed_at` is null)) or ((`status` in (_utf8mb4'Returned',_utf8mb4'Verified')) and (`reviewed_at` is not null))) and ((`status` <> _utf8mb4'Returned') or ((`review_reason` is not null) and (char_length(trim(`review_reason`)) > 0))))),
  CONSTRAINT `ck_marks_submissions_review_pair` CHECK (((`reviewed_by` is null) = (`reviewed_at` is null))),
  CONSTRAINT `ck_marks_submissions_status` CHECK ((`status` in (_utf8mb4'Submitted',_utf8mb4'Returned',_utf8mb4'Verified'))),
  CONSTRAINT `ck_marks_submissions_versions` CHECK (((`submission_no` >= 1) and (`draft_revision` >= 1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'participant_subjects' => <<<'SQL'
CREATE TABLE `participant_subjects` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `participant_id` bigint unsigned NOT NULL,
  `exam_class_id` bigint unsigned NOT NULL,
  `class_id` bigint unsigned NOT NULL,
  `section_label` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  `exam_subject_id` bigint unsigned NOT NULL,
  `choice_id` bigint unsigned DEFAULT NULL,
  `is_applicable` tinyint(1) NOT NULL DEFAULT '1',
  `reason` varchar(500) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_participant_subjects_1` (`participant_id`,`exam_subject_id`),
  UNIQUE KEY `uq_participant_subjects_2` (`id`,`exam_subject_id`,`class_id`,`section_label`),
  UNIQUE KEY `uq_participant_subjects_3` (`id`,`participant_id`),
  KEY `participant_subjects_exam_subject_id_cohort_id_index` (`exam_subject_id`,`class_id`,`section_label`),
  CONSTRAINT `ck_participant_subjects_excluded_reason` CHECK (((`is_applicable` = 1) or ((`reason` is not null) and (char_length(trim(`reason`)) > 0)))),
  CONSTRAINT `ck_participant_subjects_is_applicable` CHECK ((`is_applicable` in (0,1))),
  CONSTRAINT `ck_participant_subjects_section` CHECK (BINARY section_label=BINARY UPPER(TRIM(section_label)) AND NOT REGEXP_LIKE(section_label,'[[:cntrl:]]|  '))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'participant_symbols' => <<<'SQL'
CREATE TABLE `participant_symbols` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `participant_id` bigint unsigned NOT NULL,
  `symbol` varchar(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `allocation_mode` varchar(10) NOT NULL,
  `allocation_bs_year` smallint unsigned DEFAULT NULL,
  `is_current` tinyint(1) NOT NULL DEFAULT '1',
  `current_guard` tinyint unsigned GENERATED ALWAYS AS (if((`is_current` = 1),1,NULL)) STORED,
  `allocated_by` bigint unsigned NOT NULL,
  `allocated_at` datetime(6) NOT NULL,
  `correction_reason` varchar(500) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_participant_symbols_1` (`symbol`),
  UNIQUE KEY `uq_participant_symbols_2` (`participant_id`,`current_guard`),
  KEY `participant_symbols_participant_id_index` (`participant_id`),
  CONSTRAINT `ck_participant_symbols_allocation_mode` CHECK ((`allocation_mode` in (_utf8mb4'Manual',_utf8mb4'Automatic'))),
  CONSTRAINT `ck_participant_symbols_automatic` CHECK (((`allocation_mode` <> _utf8mb4'Automatic') or ((`allocation_bs_year` is not null) and (`allocation_bs_year` between 1000 and 9999) and regexp_like(`symbol`,_utf8mb4'^[0-9]{10}$',_utf8mb4'c') and (left(`symbol`,4) = cast(`allocation_bs_year` as char charset utf8mb4)) and (right(`symbol`,6) <> _utf8mb4'000000')))),
  CONSTRAINT `ck_participant_symbols_is_current` CHECK ((`is_current` in (0,1))),
  CONSTRAINT `ck_participant_symbols_symbol_format` CHECK (regexp_like(`symbol`,_utf8mb4'^[A-Z0-9-]{1,30}$',_utf8mb4'c'))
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
        'publications' => <<<'SQL'
CREATE TABLE `publications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exam_class_id` bigint unsigned NOT NULL,
  `result_run_id` bigint unsigned NOT NULL,
  `supersedes_publication_id` bigint unsigned DEFAULT NULL,
  `published_by` bigint unsigned NOT NULL,
  `published_at` datetime(6) NOT NULL,
  `reason` varchar(1000) NOT NULL,
  `template_version` varchar(40) NOT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_publications_2` (`id`,`exam_class_id`),
  UNIQUE KEY `uq_publications_1` (`result_run_id`),
  KEY `publications_exam_class_id_published_at_index` (`exam_class_id`,`published_at`),
  CONSTRAINT `ck_publications_reason` CHECK ((char_length(trim(`reason`)) > 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'result_access_grants' => <<<'SQL'
CREATE TABLE `result_access_grants` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `session_id` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `token_digest` binary(32) NOT NULL,
  `publication_id` bigint unsigned NOT NULL,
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
  KEY `result_access_grants_publication_id_index` (`publication_id`),
  CONSTRAINT `ck_result_access_grants_time` CHECK (((`expires_at` = (`issued_at` + interval 15 minute)) and (`identity_revision` >= 1) and (`grant_epoch` >= 1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'result_lookup_keys' => <<<'SQL'
CREATE TABLE `result_lookup_keys` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `publication_id` bigint unsigned NOT NULL,
  `student_result_id` bigint unsigned NOT NULL,
  `key_version` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `lookup_digest` binary(32) NOT NULL,
  `identity_revision` bigint unsigned NOT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_result_lookup_keys_1` (`key_version`,`lookup_digest`),
  UNIQUE KEY `uq_result_lookup_keys_2` (`publication_id`,`student_result_id`,`key_version`),
  KEY `result_lookup_keys_publication_id_index` (`publication_id`),
  KEY `result_lookup_keys_student_result_id_index` (`student_result_id`),
  CONSTRAINT `ck_result_lookup_keys_revision` CHECK ((`identity_revision` >= 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'result_runs' => <<<'SQL'
CREATE TABLE `result_runs` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `exam_class_id` bigint unsigned NOT NULL,
  `run_no` bigint unsigned NOT NULL,
  `source_revision` bigint unsigned NOT NULL,
  `configuration_revision` bigint unsigned NOT NULL,
  `roster_revision` bigint unsigned NOT NULL,
  `grading_policy_id` bigint unsigned NOT NULL,
  `calculation_version` varchar(40) NOT NULL,
  `request_key` char(36) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'Running',
  `school_snapshot` json NOT NULL,
  `policy_snapshot` json NOT NULL,
  `input_manifest` json NOT NULL,
  `processed_by` bigint unsigned NOT NULL,
  `processed_at` datetime(6) DEFAULT NULL,
  `rank_ready` tinyint(1) NOT NULL DEFAULT '0',
  `verified_by` bigint unsigned DEFAULT NULL,
  `verified_at` datetime(6) DEFAULT NULL,
  `verified_source_revision` bigint unsigned DEFAULT NULL,
  `failure_code` varchar(100) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_result_runs_1` (`exam_class_id`,`run_no`),
  UNIQUE KEY `uq_result_runs_2` (`exam_class_id`,`source_revision`,`grading_policy_id`,`calculation_version`),
  UNIQUE KEY `uq_result_runs_4` (`id`,`exam_class_id`),
  UNIQUE KEY `uq_result_runs_3` (`request_key`),
  KEY `result_runs_exam_class_id_status_index` (`exam_class_id`,`status`),
  CONSTRAINT `ck_result_runs_rank_ready` CHECK ((`rank_ready` in (0,1))),
  CONSTRAINT `ck_result_runs_status` CHECK ((`status` in (_utf8mb4'Running',_utf8mb4'Complete',_utf8mb4'Failed'))),
  CONSTRAINT `ck_result_runs_verification` CHECK ((((`verified_at` is null) and (`verified_source_revision` is null)) or ((`verified_at` is not null) and (`verified_source_revision` is not null) and (`status` = _utf8mb4'Complete')))),
  CONSTRAINT `ck_result_runs_verification_actor` CHECK (((`verified_by` is null) = (`verified_at` is null))),
  CONSTRAINT `ck_result_runs_verified_source` CHECK (((`verified_source_revision` is null) or (`verified_source_revision` = `source_revision`))),
  CONSTRAINT `ck_result_runs_versions` CHECK (((`run_no` >= 1) and (`source_revision` >= 1) and (`configuration_revision` >= 1) and (`roster_revision` >= 1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'roll_allocations' => <<<'SQL'
CREATE TABLE `roll_allocations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `class_id` bigint unsigned NOT NULL,
  `section_label` varchar(40) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '',
  `student_id` bigint unsigned NOT NULL,
  `roll_number` varchar(4) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  `allocation_mode` varchar(10) NOT NULL,
  `allocated_by` bigint unsigned NOT NULL,
  `allocated_at` datetime(6) NOT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roll_allocations_1` (`class_id`,`section_label`,`roll_number`),
  UNIQUE KEY `uq_roll_allocations_2` (`id`,`class_id`,`section_label`,`student_id`),
  KEY `roll_allocations_student_id_cohort_id_index` (`student_id`,`class_id`,`section_label`),
  CONSTRAINT `ck_roll_allocations_allocation_mode` CHECK ((`allocation_mode` in (_utf8mb4'Manual',_utf8mb4'Automatic'))),
  CONSTRAINT `ck_roll_allocations_roll_format` CHECK (regexp_like(`roll_number`,_utf8mb4'^[1-9][0-9]{0,3}$',_utf8mb4'c')),
  CONSTRAINT `ck_roll_allocations_section` CHECK (BINARY section_label=BINARY UPPER(TRIM(section_label)) AND NOT REGEXP_LIKE(section_label,'[[:cntrl:]]|  '))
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
  `result_run_id` bigint unsigned NOT NULL,
  `exam_class_id` bigint unsigned NOT NULL,
  `participant_id` bigint unsigned NOT NULL,
  `identity_snapshot` json NOT NULL,
  `applicable_max_total` decimal(14,2) DEFAULT NULL,
  `obtained_total` decimal(14,2) DEFAULT NULL,
  `percentage_display` decimal(5,2) DEFAULT NULL,
  `weighted_grade_sum` decimal(20,4) DEFAULT NULL,
  `credit_sum` decimal(14,2) DEFAULT NULL,
  `gpa_display` decimal(6,2) DEFAULT NULL,
  `result_status` varchar(12) NOT NULL DEFAULT 'Incomplete',
  `comparability_signature` binary(32) DEFAULT NULL,
  `rank_number` int unsigned DEFAULT NULL,
  `comparability_snapshot` json DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_student_results_1` (`result_run_id`,`participant_id`),
  UNIQUE KEY `uq_student_results_2` (`id`,`participant_id`),
  UNIQUE KEY `uq_student_results_3` (`id`,`result_run_id`),
  KEY `student_results_merit_index` (`result_run_id`,`comparability_signature`,`rank_number`),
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
        'subject_results' => <<<'SQL'
CREATE TABLE `subject_results` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `student_result_id` bigint unsigned NOT NULL,
  `participant_id` bigint unsigned NOT NULL,
  `participant_subject_id` bigint unsigned NOT NULL,
  `submitted_mark_id` bigint unsigned NOT NULL,
  `configuration_snapshot` json NOT NULL,
  `subject_obtained` decimal(9,2) DEFAULT NULL,
  `subject_max` decimal(9,2) NOT NULL,
  `component_passed` tinyint(1) NOT NULL DEFAULT '0',
  `result_status` varchar(12) NOT NULL DEFAULT 'Incomplete',
  `threshold_band_id` bigint unsigned DEFAULT NULL,
  `grade_code` varchar(8) DEFAULT NULL,
  `grade_point` decimal(6,2) DEFAULT NULL,
  `failure_reason` varchar(255) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_subject_results_1` (`student_result_id`,`participant_subject_id`),
  KEY `subject_results_submitted_mark_id_index` (`submitted_mark_id`),
  CONSTRAINT `ck_subject_results_complete_grade` CHECK (((`result_status` not in (_utf8mb4'Pass',_utf8mb4'NG')) or ((`subject_obtained` is not null) and (`grade_code` is not null) and (((`result_status` = _utf8mb4'NG') and (`grade_code` = _utf8mb4'NG') and (`grade_point` is null)) or ((`result_status` = _utf8mb4'Pass') and (`grade_code` <> _utf8mb4'NG') and (`grade_point` is not null) and (`component_passed` = 1)))))),
  CONSTRAINT `ck_subject_results_component_passed` CHECK ((`component_passed` in (0,1))),
  CONSTRAINT `ck_subject_results_ng_points` CHECK (((`result_status` <> _utf8mb4'NG') or (`grade_point` is null))),
  CONSTRAINT `ck_subject_results_result_status` CHECK ((`result_status` in (_utf8mb4'Pass',_utf8mb4'NG',_utf8mb4'Incomplete',_utf8mb4'Invalid'))),
  CONSTRAINT `ck_subject_results_totals` CHECK (((`subject_max` > 0) and ((`subject_obtained` is null) or (`subject_obtained` between 0 and `subject_max`))))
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
        'submitted_marks' => <<<'SQL'
CREATE TABLE `submitted_marks` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `submission_id` bigint unsigned NOT NULL,
  `batch_id` bigint unsigned NOT NULL,
  `marks_entry_id` bigint unsigned NOT NULL,
  `participant_subject_id` bigint unsigned NOT NULL,
  `theory_mark` decimal(8,2) DEFAULT NULL,
  `practical_mark` decimal(8,2) DEFAULT NULL,
  `theory_absent` tinyint(1) NOT NULL DEFAULT '0',
  `practical_absent` tinyint(1) NOT NULL DEFAULT '0',
  `author_id` bigint unsigned NOT NULL,
  `last_editor_id` bigint unsigned NOT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  `updated_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_submitted_marks_1` (`submission_id`,`marks_entry_id`),
  UNIQUE KEY `uq_submitted_marks_2` (`id`,`participant_subject_id`),
  KEY `submitted_marks_participant_subject_id_index` (`participant_subject_id`),
  CONSTRAINT `ck_submitted_marks_practical_absence` CHECK (((`practical_absent` = 0) or (`practical_mark` is null))),
  CONSTRAINT `ck_submitted_marks_practical_absent` CHECK ((`practical_absent` in (0,1))),
  CONSTRAINT `ck_submitted_marks_practical_nonnegative` CHECK (((`practical_mark` is null) or (`practical_mark` >= 0))),
  CONSTRAINT `ck_submitted_marks_theory_absence` CHECK (((`theory_absent` = 0) or (`theory_mark` is null))),
  CONSTRAINT `ck_submitted_marks_theory_absent` CHECK ((`theory_absent` in (0,1))),
  CONSTRAINT `ck_submitted_marks_theory_nonnegative` CHECK (((`theory_mark` is null) or (`theory_mark` >= 0)))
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
        'year_end_plan_exams' => <<<'SQL'
CREATE TABLE `year_end_plan_exams` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `year_end_plan_id` bigint unsigned NOT NULL,
  `class_id` bigint unsigned NOT NULL,
  `exam_class_id` bigint unsigned NOT NULL,
  `is_final` tinyint unsigned NOT NULL,
  `final_plan_id` bigint unsigned GENERATED ALWAYS AS ((case when (`is_final` = 1) then `year_end_plan_id` else NULL end)) STORED,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_year_end_plan_exams_member` (`year_end_plan_id`,`exam_class_id`),
  UNIQUE KEY `uq_year_end_plan_exams_final` (`final_plan_id`),
  KEY `ix_year_end_plan_exams_plan` (`year_end_plan_id`,`class_id`),
  KEY `ix_year_end_plan_exams_scope` (`exam_class_id`,`class_id`),
  CONSTRAINT `ck_year_end_plan_exams_final` CHECK ((`is_final` in (0,1)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
        'year_end_plans' => <<<'SQL'
CREATE TABLE `year_end_plans` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `class_id` bigint unsigned NOT NULL,
  `approved_by` bigint unsigned DEFAULT NULL,
  `approved_at` datetime(6) DEFAULT NULL,
  `created_at` datetime(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_year_end_plans_scope` (`id`,`class_id`),
  KEY `ix_year_end_plans_offering` (`class_id`),
  KEY `ix_year_end_plans_approver` (`approved_by`),
  CONSTRAINT `ck_year_end_plans_approval` CHECK (((`approved_by` is null) = (`approved_at` is null))),
  CONSTRAINT `ck_year_end_plans_time` CHECK (((`approved_at` is null) or (`approved_at` >= `created_at`)))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
SQL,
    ],
    'foreign_keys' => [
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
ALTER TABLE `enrollment_subject_choices` ADD CONSTRAINT `fk_enrollment_subject_choices_1` FOREIGN KEY (`enrollment_id`,`class_id`) REFERENCES `enrollments` (`id`,`class_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `enrollment_subject_choices` ADD CONSTRAINT `fk_enrollment_subject_choices_2` FOREIGN KEY (`subject_id`) REFERENCES `subjects` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `enrollment_subject_choices` ADD CONSTRAINT `fk_enrollment_subject_choices_3` FOREIGN KEY (`selected_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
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
ALTER TABLE `enrollments` ADD CONSTRAINT `fk_enrollments_4` FOREIGN KEY (`roll_allocation_id`,`class_id`,`section_label`,`student_id`) REFERENCES `roll_allocations` (`id`,`class_id`,`section_label`,`student_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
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
ALTER TABLE `exam_classes` ADD CONSTRAINT `fk_exam_classes_3` FOREIGN KEY (`grading_policy_id`) REFERENCES `grading_policies` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `exam_classes` ADD CONSTRAINT `fk_exam_classes_4` FOREIGN KEY (`roster_confirmed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `exam_classes` ADD CONSTRAINT `fk_exam_classes_5` FOREIGN KEY (`current_publication_id`,`id`) REFERENCES `publications` (`id`,`exam_class_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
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
ALTER TABLE `exam_participants` ADD CONSTRAINT `fk_participants_optional_zero` FOREIGN KEY (`optional_zero_confirmed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `exam_schedules` ADD CONSTRAINT `fk_exam_schedules_1` FOREIGN KEY (`exam_subject_id`) REFERENCES `exam_subjects` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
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
ALTER TABLE `examinations` ADD CONSTRAINT `fk_examinations_2` FOREIGN KEY (`exam_type_id`) REFERENCES `exam_types` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `grading_bands` ADD CONSTRAINT `fk_grading_bands_1` FOREIGN KEY (`grading_policy_id`) REFERENCES `grading_policies` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `grading_policies` ADD CONSTRAINT `fk_grading_policies_1` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_batches` ADD CONSTRAINT `fk_marks_batches_1` FOREIGN KEY (`exam_subject_id`,`exam_class_id`,`class_id`) REFERENCES `exam_subjects` (`id`,`exam_class_id`,`class_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_batches` ADD CONSTRAINT `fk_marks_batches_2` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_batches` ADD CONSTRAINT `fk_marks_batches_3` FOREIGN KEY (`current_submission_id`,`id`) REFERENCES `marks_submissions` (`id`,`batch_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_entries` ADD CONSTRAINT `fk_marks_entries_1` FOREIGN KEY (`batch_id`,`exam_subject_id`,`class_id`,`section_label`) REFERENCES `marks_batches` (`id`,`exam_subject_id`,`class_id`,`section_label`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_entries` ADD CONSTRAINT `fk_marks_entries_2` FOREIGN KEY (`participant_subject_id`,`exam_subject_id`,`class_id`,`section_label`) REFERENCES `participant_subjects` (`id`,`exam_subject_id`,`class_id`,`section_label`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_entries` ADD CONSTRAINT `fk_marks_entries_3` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_entries` ADD CONSTRAINT `fk_marks_entries_4` FOREIGN KEY (`created_assignment_id`) REFERENCES `teacher_assignments` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_entries` ADD CONSTRAINT `fk_marks_entries_5` FOREIGN KEY (`last_modified_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE marks_entries ADD CONSTRAINT fk_marks_entries_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_imports` ADD CONSTRAINT `fk_marks_imports_1` FOREIGN KEY (`batch_id`) REFERENCES `marks_batches` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_imports` ADD CONSTRAINT `fk_marks_imports_2` FOREIGN KEY (`requested_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_imports` ADD CONSTRAINT `fk_marks_imports_3` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_submissions` ADD CONSTRAINT `fk_marks_submissions_1` FOREIGN KEY (`batch_id`) REFERENCES `marks_batches` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_submissions` ADD CONSTRAINT `fk_marks_submissions_2` FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `marks_submissions` ADD CONSTRAINT `fk_marks_submissions_3` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `participant_subjects` ADD CONSTRAINT `fk_participant_subjects_1` FOREIGN KEY (`participant_id`,`exam_class_id`,`class_id`,`section_label`) REFERENCES `exam_participants` (`id`,`exam_class_id`,`class_id`,`section_label`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `participant_subjects` ADD CONSTRAINT `fk_participant_subjects_2` FOREIGN KEY (`exam_subject_id`,`exam_class_id`,`class_id`) REFERENCES `exam_subjects` (`id`,`exam_class_id`,`class_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `participant_subjects` ADD CONSTRAINT `fk_participant_subjects_3` FOREIGN KEY (`choice_id`) REFERENCES `enrollment_subject_choices` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `participant_symbols` ADD CONSTRAINT `fk_participant_symbols_1` FOREIGN KEY (`participant_id`) REFERENCES `exam_participants` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `participant_symbols` ADD CONSTRAINT `fk_participant_symbols_2` FOREIGN KEY (`allocated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `publications` ADD CONSTRAINT `fk_publications_1` FOREIGN KEY (`result_run_id`,`exam_class_id`) REFERENCES `result_runs` (`id`,`exam_class_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `publications` ADD CONSTRAINT `fk_publications_2` FOREIGN KEY (`supersedes_publication_id`,`exam_class_id`) REFERENCES `publications` (`id`,`exam_class_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `publications` ADD CONSTRAINT `fk_publications_3` FOREIGN KEY (`published_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `result_access_grants` ADD CONSTRAINT `fk_result_access_grants_1` FOREIGN KEY (`session_id`) REFERENCES `sessions` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `result_access_grants` ADD CONSTRAINT `fk_result_access_grants_2` FOREIGN KEY (`publication_id`) REFERENCES `publications` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `result_access_grants` ADD CONSTRAINT `fk_result_access_grants_3` FOREIGN KEY (`student_result_id`) REFERENCES `student_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `result_access_grants` ADD CONSTRAINT `fk_result_access_grants_4` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `result_lookup_keys` ADD CONSTRAINT `fk_result_lookup_keys_1` FOREIGN KEY (`publication_id`) REFERENCES `publications` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `result_lookup_keys` ADD CONSTRAINT `fk_result_lookup_keys_2` FOREIGN KEY (`student_result_id`) REFERENCES `student_results` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `result_runs` ADD CONSTRAINT `fk_result_runs_1` FOREIGN KEY (`exam_class_id`) REFERENCES `exam_classes` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `result_runs` ADD CONSTRAINT `fk_result_runs_2` FOREIGN KEY (`grading_policy_id`) REFERENCES `grading_policies` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `result_runs` ADD CONSTRAINT `fk_result_runs_3` FOREIGN KEY (`processed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `result_runs` ADD CONSTRAINT `fk_result_runs_4` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `roll_allocations` ADD CONSTRAINT `fk_roll_allocations_1` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `roll_allocations` ADD CONSTRAINT `fk_roll_allocations_2` FOREIGN KEY (`student_id`) REFERENCES `students` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `roll_allocations` ADD CONSTRAINT `fk_roll_allocations_3` FOREIGN KEY (`allocated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE roll_allocations ADD CONSTRAINT fk_roll_allocations_class FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `sessions` ADD CONSTRAINT `fk_sessions_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `student_results` ADD CONSTRAINT `fk_student_results_1` FOREIGN KEY (`result_run_id`,`exam_class_id`) REFERENCES `result_runs` (`id`,`exam_class_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `student_results` ADD CONSTRAINT `fk_student_results_2` FOREIGN KEY (`participant_id`,`exam_class_id`) REFERENCES `exam_participants` (`id`,`exam_class_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `subject_results` ADD CONSTRAINT `fk_subject_results_1` FOREIGN KEY (`student_result_id`,`participant_id`) REFERENCES `student_results` (`id`,`participant_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `subject_results` ADD CONSTRAINT `fk_subject_results_2` FOREIGN KEY (`participant_subject_id`,`participant_id`) REFERENCES `participant_subjects` (`id`,`participant_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `subject_results` ADD CONSTRAINT `fk_subject_results_3` FOREIGN KEY (`submitted_mark_id`,`participant_subject_id`) REFERENCES `submitted_marks` (`id`,`participant_subject_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `subject_results` ADD CONSTRAINT `fk_subject_results_4` FOREIGN KEY (`threshold_band_id`) REFERENCES `grading_bands` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `submitted_marks` ADD CONSTRAINT `fk_submitted_marks_1` FOREIGN KEY (`submission_id`,`batch_id`) REFERENCES `marks_submissions` (`id`,`batch_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `submitted_marks` ADD CONSTRAINT `fk_submitted_marks_2` FOREIGN KEY (`marks_entry_id`,`participant_subject_id`,`batch_id`) REFERENCES `marks_entries` (`id`,`participant_subject_id`,`batch_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `submitted_marks` ADD CONSTRAINT `fk_submitted_marks_3` FOREIGN KEY (`author_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `submitted_marks` ADD CONSTRAINT `fk_submitted_marks_4` FOREIGN KEY (`last_editor_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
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
        <<<'SQL'
ALTER TABLE `year_end_plan_exams` ADD CONSTRAINT `fk_year_end_plan_exams_plan` FOREIGN KEY (`year_end_plan_id`,`class_id`) REFERENCES `year_end_plans` (`id`,`class_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `year_end_plan_exams` ADD CONSTRAINT `fk_year_end_plan_exams_scope` FOREIGN KEY (`exam_class_id`,`class_id`) REFERENCES `exam_classes` (`id`,`class_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `year_end_plans` ADD CONSTRAINT `fk_year_end_plans_approver` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
        <<<'SQL'
ALTER TABLE `year_end_plans` ADD CONSTRAINT `fk_year_end_plans_offering` FOREIGN KEY (`class_id`) REFERENCES `classes` (`id`) ON DELETE RESTRICT ON UPDATE RESTRICT
SQL,
    ],
    'triggers' => [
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
CREATE TRIGGER trg_marks_batches_section_insert BEFORE INSERT ON marks_batches FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_marks_batches_section_update BEFORE UPDATE ON marks_batches FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_marks_entries_section_insert BEFORE INSERT ON marks_entries FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_marks_entries_section_update BEFORE UPDATE ON marks_entries FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_participant_subjects_section_insert BEFORE INSERT ON participant_subjects FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_participant_subjects_section_update BEFORE UPDATE ON participant_subjects FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_roll_allocations_section_insert BEFORE INSERT ON roll_allocations FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_roll_allocations_section_update BEFORE UPDATE ON roll_allocations FOR EACH ROW BEGIN DECLARE mode_value VARCHAR(12); SELECT section_mode INTO mode_value FROM classes WHERE id=NEW.class_id FOR SHARE; IF mode_value IS NULL OR (mode_value='Sectionless' AND NEW.section_label<>'') OR (mode_value='Sectioned' AND NEW.section_label='') THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Section label must match the class mode'; END IF; END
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
CREATE TRIGGER trg_zero_choices_insert AFTER INSERT ON enrollment_subject_choices FOR EACH ROW UPDATE exam_participants p JOIN exam_classes c ON c.id=p.exam_class_id
                SET p.optional_zero_confirmed_by=NULL,p.optional_zero_confirmed_at=NULL
                WHERE (p.enrollment_id=NEW.enrollment_id ) AND c.roster_confirmed_at IS NULL AND p.optional_zero_confirmed_at IS NOT NULL
SQL,
        <<<'SQL'
CREATE TRIGGER trg_zero_choices_update AFTER UPDATE ON enrollment_subject_choices FOR EACH ROW UPDATE exam_participants p JOIN exam_classes c ON c.id=p.exam_class_id
                SET p.optional_zero_confirmed_by=NULL,p.optional_zero_confirmed_at=NULL
                WHERE (p.enrollment_id=NEW.enrollment_id  OR p.enrollment_id=OLD.enrollment_id) AND c.roster_confirmed_at IS NULL AND p.optional_zero_confirmed_at IS NOT NULL
SQL,
        <<<'SQL'
CREATE TRIGGER trg_zero_choices_delete AFTER DELETE ON enrollment_subject_choices FOR EACH ROW UPDATE exam_participants p JOIN exam_classes c ON c.id=p.exam_class_id
                SET p.optional_zero_confirmed_by=NULL,p.optional_zero_confirmed_at=NULL
                WHERE (p.enrollment_id=OLD.enrollment_id ) AND c.roster_confirmed_at IS NULL AND p.optional_zero_confirmed_at IS NOT NULL
SQL,
        <<<'SQL'
CREATE TRIGGER trg_zero_enrollment AFTER UPDATE ON enrollments FOR EACH ROW UPDATE exam_participants p JOIN exam_classes c ON c.id=p.exam_class_id
            SET p.optional_zero_confirmed_by=NULL,p.optional_zero_confirmed_at=NULL
            WHERE p.enrollment_id=NEW.id AND c.roster_confirmed_at IS NULL AND p.optional_zero_confirmed_at IS NOT NULL
SQL,
        <<<'SQL'
CREATE TRIGGER trg_optional_zero_frozen BEFORE UPDATE ON exam_participants FOR EACH ROW BEGIN
                IF (NOT (NEW.optional_zero_confirmed_by <=> OLD.optional_zero_confirmed_by) OR NOT (NEW.optional_zero_confirmed_at <=> OLD.optional_zero_confirmed_at))
                    AND EXISTS (SELECT 1 FROM exam_classes WHERE id=OLD.exam_class_id AND roster_confirmed_at IS NOT NULL) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Finalized optional confirmation is immutable';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_zero_subjects_insert AFTER INSERT ON exam_subjects FOR EACH ROW UPDATE exam_participants p JOIN exam_classes c ON c.id=p.exam_class_id
                SET p.optional_zero_confirmed_by=NULL,p.optional_zero_confirmed_at=NULL
                WHERE (p.exam_class_id=NEW.exam_class_id ) AND c.roster_confirmed_at IS NULL AND p.optional_zero_confirmed_at IS NOT NULL
SQL,
        <<<'SQL'
CREATE TRIGGER trg_zero_subjects_update AFTER UPDATE ON exam_subjects FOR EACH ROW UPDATE exam_participants p JOIN exam_classes c ON c.id=p.exam_class_id
                SET p.optional_zero_confirmed_by=NULL,p.optional_zero_confirmed_at=NULL
                WHERE (p.exam_class_id=NEW.exam_class_id  OR p.exam_class_id=OLD.exam_class_id) AND c.roster_confirmed_at IS NULL AND p.optional_zero_confirmed_at IS NOT NULL
SQL,
        <<<'SQL'
CREATE TRIGGER trg_zero_subjects_delete AFTER DELETE ON exam_subjects FOR EACH ROW UPDATE exam_participants p JOIN exam_classes c ON c.id=p.exam_class_id
                SET p.optional_zero_confirmed_by=NULL,p.optional_zero_confirmed_at=NULL
                WHERE (p.exam_class_id=OLD.exam_class_id ) AND c.roster_confirmed_at IS NULL AND p.optional_zero_confirmed_at IS NOT NULL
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
CREATE TRIGGER trg_zero_reference AFTER UPDATE ON examinations FOR EACH ROW BEGIN IF NOT (NEW.starts_on <=> OLD.starts_on) THEN
                UPDATE exam_participants p JOIN exam_classes c ON c.id=p.exam_class_id
                SET p.optional_zero_confirmed_by=NULL,p.optional_zero_confirmed_at=NULL
                WHERE p.exam_id=NEW.id AND c.roster_confirmed_at IS NULL AND p.optional_zero_confirmed_at IS NOT NULL;
            END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_grading_bands_insert BEFORE INSERT ON grading_bands FOR EACH ROW BEGIN
                IF EXISTS (SELECT 1 FROM exam_classes WHERE grading_policy_id=NEW.grading_policy_id) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Referenced grading bands are immutable';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_grading_bands_update BEFORE UPDATE ON grading_bands FOR EACH ROW BEGIN
                IF EXISTS (SELECT 1 FROM exam_classes WHERE grading_policy_id IN (OLD.grading_policy_id,NEW.grading_policy_id)) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Referenced grading bands are immutable';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_grading_bands_delete BEFORE DELETE ON grading_bands FOR EACH ROW BEGIN
                IF EXISTS (SELECT 1 FROM exam_classes WHERE grading_policy_id=OLD.grading_policy_id) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Referenced grading bands are immutable';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_grading_policies_referenced BEFORE UPDATE ON grading_policies FOR EACH ROW BEGIN
                IF EXISTS (SELECT 1 FROM exam_classes WHERE grading_policy_id=OLD.id) AND
                    (NOT (NEW.id <=> OLD.id) OR NOT (CAST(NEW.name AS BINARY) <=> CAST(OLD.name AS BINARY)) OR NEW.version <> OLD.version
                    OR NOT (NEW.policy_contract <=> OLD.policy_contract) OR NOT (CAST(NEW.rounding_mode AS BINARY) <=> CAST(OLD.rounding_mode AS BINARY))
                    OR NEW.display_places <> OLD.display_places OR NOT (NEW.approved_by <=> OLD.approved_by)
                    OR NOT (NEW.approved_at <=> OLD.approved_at)) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Referenced grading policy content is immutable';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_marks_entries_authorship BEFORE UPDATE ON marks_entries FOR EACH ROW BEGIN
                IF NEW.class_id<>OLD.class_id OR NEW.id <> OLD.id OR NEW.batch_id <> OLD.batch_id OR NEW.participant_subject_id <> OLD.participant_subject_id
                    OR NEW.exam_subject_id <> OLD.exam_subject_id OR NEW.section_label <> OLD.section_label
                    OR NEW.created_by <> OLD.created_by OR NOT (NEW.created_assignment_id <=> OLD.created_assignment_id)
                    OR NEW.created_at <> OLD.created_at THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Marks entry identity and original authorship are immutable';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_marks_imports_history BEFORE UPDATE ON marks_imports FOR EACH ROW BEGIN
                IF NEW.id<>OLD.id OR NEW.batch_id<>OLD.batch_id OR NEW.requested_by<>OLD.requested_by
                    OR NOT (NEW.request_key <=> OLD.request_key) OR NOT (CAST(NEW.template_version AS BINARY) <=> CAST(OLD.template_version AS BINARY))
                    OR NEW.expected_draft_revision<>OLD.expected_draft_revision OR NEW.expected_configuration_revision<>OLD.expected_configuration_revision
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
CREATE TRIGGER trg_marks_submissions_history BEFORE UPDATE ON marks_submissions FOR EACH ROW BEGIN
                IF NEW.id <> OLD.id OR NEW.batch_id <> OLD.batch_id OR NEW.submission_no <> OLD.submission_no
                    OR NEW.draft_revision <> OLD.draft_revision OR NEW.submitted_by <> OLD.submitted_by
                    OR NEW.submitted_at <> OLD.submitted_at OR NEW.created_at <> OLD.created_at THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Submission identity and source revision are immutable';
                END IF;
                IF NOT (CAST(NEW.status AS BINARY) <=> CAST(OLD.status AS BINARY))
                    OR NOT (NEW.reviewed_by <=> OLD.reviewed_by) OR NOT (NEW.reviewed_at <=> OLD.reviewed_at)
                    OR NOT (CAST(NEW.review_reason AS BINARY) <=> CAST(OLD.review_reason AS BINARY)) THEN
                    IF NOT (OLD.status='Submitted' AND NEW.status IN ('Returned','Verified')) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Submission review may transition only once';
                    END IF;
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_marks_submissions_no_delete BEFORE DELETE ON marks_submissions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Submission history cannot be deleted'
SQL,
        <<<'SQL'
CREATE TRIGGER trg_participant_symbols_history BEFORE UPDATE ON participant_symbols FOR EACH ROW BEGIN
                IF NOT (NEW.id <=> OLD.id) OR NEW.participant_id <> OLD.participant_id OR NOT (NEW.symbol <=> OLD.symbol)
                    OR NOT (CAST(NEW.allocation_mode AS BINARY) <=> CAST(OLD.allocation_mode AS BINARY)) OR NOT (NEW.allocation_bs_year <=> OLD.allocation_bs_year)
                    OR NEW.allocated_by <> OLD.allocated_by OR NEW.allocated_at <> OLD.allocated_at THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Symbol identity and allocation are immutable';
                END IF;
                IF OLD.is_current=0 AND (NEW.is_current<>0 OR NOT (CAST(NEW.correction_reason AS BINARY) <=> CAST(OLD.correction_reason AS BINARY))) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Retired symbol history cannot change or reactivate';
                END IF;
                IF OLD.is_current=1 AND NEW.is_current=0 AND (NEW.correction_reason IS NULL OR CHAR_LENGTH(TRIM(NEW.correction_reason))=0) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Symbol retirement requires a correction reason';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_participant_symbols_no_delete BEFORE DELETE ON participant_symbols FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Symbol reservations cannot be deleted'
SQL,
        <<<'SQL'
CREATE TRIGGER trg_publications_reference BEFORE INSERT ON publications FOR EACH ROW BEGIN
                IF NOT EXISTS (SELECT 1 FROM result_runs WHERE id=NEW.result_run_id AND status='Complete'
                    AND verified_by IS NOT NULL AND verified_at IS NOT NULL AND verified_source_revision IS NOT NULL AND rank_ready=1) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Publication requires stored Complete verified rank-ready run flags';
                END IF;
                IF NEW.supersedes_publication_id IS NOT NULL AND NOT EXISTS
                    (SELECT 1 FROM publications WHERE id=NEW.supersedes_publication_id) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Superseded publication must already exist';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_publications_no_update BEFORE UPDATE ON publications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Publication history is immutable'
SQL,
        <<<'SQL'
CREATE TRIGGER trg_publications_no_delete BEFORE DELETE ON publications FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Publication history is immutable'
SQL,
        <<<'SQL'
CREATE TRIGGER trg_result_runs_history BEFORE UPDATE ON result_runs FOR EACH ROW BEGIN
                IF NEW.id <> OLD.id OR NEW.exam_class_id <> OLD.exam_class_id OR NEW.run_no <> OLD.run_no
                    OR NEW.source_revision <> OLD.source_revision OR NEW.configuration_revision <> OLD.configuration_revision
                    OR NEW.roster_revision <> OLD.roster_revision OR NEW.grading_policy_id <> OLD.grading_policy_id
                    OR NOT (CAST(NEW.calculation_version AS BINARY) <=> CAST(OLD.calculation_version AS BINARY))
                    OR NOT (NEW.request_key <=> OLD.request_key) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Result run revision identity is immutable';
                END IF;
                IF OLD.status='Complete' AND (NOT (CAST(NEW.status AS BINARY) <=> CAST(OLD.status AS BINARY))
                    OR NOT (NEW.school_snapshot <=> OLD.school_snapshot) OR NOT (NEW.policy_snapshot <=> OLD.policy_snapshot)
                    OR NOT (NEW.input_manifest <=> OLD.input_manifest) OR NEW.processed_by <> OLD.processed_by
                    OR NOT (NEW.processed_at <=> OLD.processed_at) OR NEW.rank_ready <> OLD.rank_ready
                    OR NOT (CAST(NEW.failure_code AS BINARY) <=> CAST(OLD.failure_code AS BINARY)) OR NEW.created_at <> OLD.created_at) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Complete result run content is immutable';
                END IF;
                IF OLD.verified_at IS NOT NULL AND (NOT (NEW.verified_by <=> OLD.verified_by)
                    OR NOT (NEW.verified_at <=> OLD.verified_at) OR NOT (NEW.verified_source_revision <=> OLD.verified_source_revision)) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Result verification can only be recorded once';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_result_runs_no_delete BEFORE DELETE ON result_runs FOR EACH ROW BEGIN
                IF OLD.status='Complete' OR OLD.verified_at IS NOT NULL THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Sealed result runs cannot be deleted';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_roll_allocations_identity BEFORE UPDATE ON roll_allocations FOR EACH ROW BEGIN
                IF NEW.class_id<>OLD.class_id OR NOT (NEW.id <=> OLD.id) OR NOT (NEW.section_label <=> OLD.section_label)
                    OR NOT (NEW.student_id <=> OLD.student_id) OR NOT (NEW.roll_number <=> OLD.roll_number) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Roll reservation identity is immutable';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_roll_allocations_no_delete BEFORE DELETE ON roll_allocations FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Roll reservations cannot be deleted'
SQL,
        <<<'SQL'
CREATE TRIGGER trg_student_results_insert BEFORE INSERT ON student_results FOR EACH ROW BEGIN
                IF EXISTS (SELECT 1 FROM result_runs WHERE id=NEW.result_run_id AND status<>'Running') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Student results require an unsealed Running run';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_student_results_update BEFORE UPDATE ON student_results FOR EACH ROW BEGIN
                IF EXISTS (SELECT 1 FROM result_runs WHERE id IN (OLD.result_run_id,NEW.result_run_id) AND status<>'Running') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Student result revision is sealed';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_student_results_delete BEFORE DELETE ON student_results FOR EACH ROW BEGIN
                IF EXISTS (SELECT 1 FROM result_runs WHERE id=OLD.result_run_id AND status='Complete') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Student result revision is sealed';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_subject_results_insert BEFORE INSERT ON subject_results FOR EACH ROW BEGIN
                IF EXISTS (SELECT 1 FROM student_results s JOIN result_runs r ON r.id=s.result_run_id WHERE s.id=NEW.student_result_id AND r.status<>'Running') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Subject results require an unsealed Running run';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_subject_results_update BEFORE UPDATE ON subject_results FOR EACH ROW BEGIN
                IF EXISTS (SELECT 1 FROM student_results s JOIN result_runs r ON r.id=s.result_run_id WHERE s.id IN (OLD.student_result_id,NEW.student_result_id) AND r.status<>'Running') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Subject result revision is sealed';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_subject_results_delete BEFORE DELETE ON subject_results FOR EACH ROW BEGIN
                IF EXISTS (SELECT 1 FROM student_results s JOIN result_runs r ON r.id=s.result_run_id WHERE s.id=OLD.student_result_id AND r.status='Complete') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Subject result revision is sealed';
                END IF;
            END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_submitted_marks_no_update BEFORE UPDATE ON submitted_marks FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Submitted marks snapshots are immutable'
SQL,
        <<<'SQL'
CREATE TRIGGER trg_submitted_marks_no_delete BEFORE DELETE ON submitted_marks FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Submitted marks snapshots are immutable'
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
CREATE TRIGGER trg_year_end_plan_exams_insert BEFORE INSERT ON year_end_plan_exams FOR EACH ROW BEGIN DECLARE sealed DATETIME(6); SELECT approved_at INTO sealed FROM year_end_plans WHERE id=NEW.year_end_plan_id FOR UPDATE; IF sealed IS NOT NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Approved configuration membership is immutable'; END IF;  END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_year_end_plan_exams_update BEFORE UPDATE ON year_end_plan_exams FOR EACH ROW BEGIN DECLARE sealed DATETIME(6); SELECT approved_at INTO sealed FROM year_end_plans WHERE id=NEW.year_end_plan_id FOR UPDATE; IF sealed IS NOT NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Approved configuration membership is immutable'; END IF; IF NEW.year_end_plan_id<>OLD.year_end_plan_id THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Configuration parent is immutable'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_year_end_plan_exams_delete BEFORE DELETE ON year_end_plan_exams FOR EACH ROW BEGIN DECLARE sealed DATETIME(6); SELECT approved_at INTO sealed FROM year_end_plans WHERE id=OLD.year_end_plan_id FOR UPDATE; IF sealed IS NOT NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Approved configuration membership is immutable'; END IF;  END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_year_end_plans_insert BEFORE INSERT ON year_end_plans FOR EACH ROW BEGIN IF NEW.approved_by IS NOT NULL OR NEW.approved_at IS NOT NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Construct configuration before sealing'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_year_end_plans_seal BEFORE UPDATE ON year_end_plans FOR EACH ROW BEGIN IF OLD.approved_at IS NOT NULL OR NEW.approved_at IS NULL OR NEW.approved_by IS NULL OR NEW.id<>OLD.id OR NEW.created_at<>OLD.created_at OR NEW.class_id<>OLD.class_id THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Configuration version is immutable'; END IF; IF (SELECT COALESCE(SUM(is_final),0) FROM year_end_plan_exams WHERE year_end_plan_id=OLD.id)<>1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Exactly one final examination is required'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_year_end_plans_no_delete BEFORE DELETE ON year_end_plans FOR EACH ROW BEGIN IF OLD.approved_at IS NOT NULL THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Approved configuration is permanent'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_classes_identity BEFORE UPDATE ON classes FOR EACH ROW BEGIN IF (NEW.session_id<>OLD.session_id OR NEW.section_mode<>OLD.section_mode OR BINARY NEW.name_normalized<>BINARY OLD.name_normalized) AND (EXISTS(SELECT 1 FROM enrollments WHERE class_id=OLD.id) OR EXISTS(SELECT 1 FROM teacher_assignments WHERE class_id=OLD.id) OR EXISTS(SELECT 1 FROM exam_classes WHERE class_id=OLD.id) OR EXISTS(SELECT 1 FROM roll_allocations WHERE class_id=OLD.id)) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Used class identity and section mode are immutable'; END IF; END
SQL,
        <<<'SQL'
CREATE TRIGGER trg_optional_choices_disabled BEFORE INSERT ON enrollment_subject_choices FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Only compulsory subjects are supported'
SQL,
        <<<'SQL'
CREATE TRIGGER trg_classes_revision BEFORE UPDATE ON classes FOR EACH ROW BEGIN IF (NOT(NEW.session_id<=>OLD.session_id) OR NOT(NEW.name<=>OLD.name) OR NOT(NEW.name_normalized<=>OLD.name_normalized) OR NOT(NEW.display_order<=>OLD.display_order) OR NOT(NEW.section_mode<=>OLD.section_mode) OR NOT(NEW.status<=>OLD.status) OR NOT(NEW.is_final_class<=>OLD.is_final_class) OR NOT(NEW.progression_exam_class_id<=>OLD.progression_exam_class_id)) THEN IF NEW.revision<>OLD.revision+1 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Class revision increment required'; END IF; ELSEIF NEW.revision<>OLD.revision THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Unchanged class revision'; END IF; END
SQL,
    ],
];
