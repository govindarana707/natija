# B01.2 — Database Schema and Relationship Design

**Status:** proposed physical design for B01.3 review; documentation only.
**Application baseline:** `277bf2f`; frontend tag `v0.1.0-frontend` is unchanged.
**Authority:** the owner's B01.2 pasted request, D01–D10, is the current business contract.
No migration/model/application/fixture changes, database connection, schema inspection,
database writes or database tests are authorized or performed by this document.

## 1. Scope, authority and design boundaries

Order of authority: latest explicit owner decisions D01–D10 → applicable AGENTS.md
instructions → accepted frontend scope and [F16 handoff](17-FRONTEND-FREEZE-BACKEND-HANDOFF.md)
→ [B01.1 review](18-DATABASE-REQUIREMENTS-REVIEW.md) → older planning drafts 01–14 →
synthetic fixtures. D01–D10 now resolve many earlier open questions. The proposed
implementation choices/remaining ambiguities below are **not** silently promoted
to additional business approvals.

Preserve the single-school Laravel/MySQL/Blade/Bootstrap portal. No tenancy, ERP,
supplementary-exam, admit-card, invigilator or room-management tables. No independent
student accounts, role-management framework, event bus, generic workflow engine,
per-cell import staging or permanent PDF-file archive. Render reports/exports from
existing authoritative records. Existing frontend IDs, .xls simulations, name-ignoring
import behavior and demonstration status transitions are NOT authoritative backend rules.

The proposed inventory is **46 tables: 38 new plus 8 reused starter tables**.
The size primarily reflects temporal enrollment, immutable marks/results, explicit
rosters and enforced scope constraints; it is not a feature expansion. Separate
tables are used only where independent identity, cardinality, immutable history or
security requires them. Users is counted in the identity domain and in the eight
reused starter tables, not counted twice.

## 2. Approved decision register and traceability

| Decision | Approved contract and design mapping |
| --- | --- |
| D01 | Single school → singleton school_profile. One Active historical session → academic_sessions.active_guard. Reusable classes/sections and sectionless cohorts → classes, sections, class_offerings, cohorts. Global subject codes and session/class curriculum → subjects/subject_offerings. Labels are BS; all DATE data is AD. |
| D02 | Permanent student identity → students. One active student/session and immutable transfers → enrollments as temporal placement segments, predecessor links and audit_events. Individual/bulk admin-confirmed promotion/repeat/graduation/withdrawal → enrollment transactions + correlation IDs, not a new workflow engine. Registration fields are enumerated in the dictionary; optional contacts/email/photo remain nullable. No normal destructive student deletion; corrections are admin-only and audited; roster/result snapshots preserve historical identities. |
| D03 | Internal IDs differ from ST######, TCH#### and globally unique exam codes. Roll scope includes sectionless cohorts; roll_allocations supports manual/automatic allocation. Global per-participation symbol registry and annual YYYY###### sequence → participant_symbols/identifier_sequences. Display identifiers are strings. Never recycle student/teacher codes. Lock counters and enforce uniqueness; no MAX+1. Symbols corrected only by admin before publication with history. XLSX uses Student ID; public lookup uses exam + symbol + DOB. |
| D04 | Only single Admin/Teacher role per users row; multiple admins, no public/student registration. Teachers have nullable unique user link and official read-only profile. Unique normalized usernames/emails plus a shared login_identifiers namespace prevent ambiguous login. Admin provisioning/reset, temporary password + mandatory first change, established Laravel hashing, auth_version/session deletion and last-admin guard are application contracts. Teacher assignments enforce one active responsible teacher per scope; effective history/reasons and original marks authors remain. All reads/writes require server role AND assignment checks. |
| D05 | Admin exam_types; one exam may include many exam_classes. Exam code is global, normalized name unique per session. Class-specific subjects support theory-only/practical-only/both with derived full marks. Exam-wide configuration lock after marking begins; controlled corrections audit/invalidate revisions. Optional curriculum choices and explicit roster/applicability are separate. Admin-confirmed roster precedes symbols; inclusion/exclusion requires reason. Roster survives transfers. Schedules stay in exam range and cannot overlap for any shared participant. Seven approved exam states are independent from submission/publication states. Deferred exam extensions are excluded. |
| D06 | DECIMAL marks with <=2 places; zero/missing/component absence remain distinct. Component pass limits are configurable; every applicable component must pass. Grading policies/bands are versioned. Initial owner-approved eight-band scale is recorded in section 7, without regulatory-compliance claim. Applicable-only percentage and credit-weighted GPA use preserved exact inputs; equal weights yield ordinary mean. Required-component absence/failed required subject yields NG; any applicable NG forbids final GPA. Missing required marks blocks publication; complete verified NG can publish. Display is two-place HALF_UP, classification uses unrounded ratios. Result/policy/input snapshots are reproducible and shared across reports/marksheets. A04/A05 address remaining arithmetic edge cases. |
| D07 | Class-wide all-section merit scope is session/exam/class; merit_cohort separates non-comparable curricula. Only complete passing results qualify; NG/incomplete/invalid/absent-failed are excluded. Compare exact percentage then exact GPA; competition ranks 1,2,2,4,5; Student ID only deterministic display ordering. Later backend must implement actual Merge Sort, no manual rank editing. Corrected class/cohorts are recalculated; incomplete cohorts block final ranking publication; ranks are immutable per run. Admin sees full list, public grants only the student's rank. |
| D08 | marks_batches scope exam/class/cohort/subject and five states; partial drafts allowed, all applicable rows complete before submission. Submitted/Verified lock editing; admin Returned reason mandatory. marks_submissions/submitted_marks preserve correction history; exceptional admin correction audited. Only Verified snapshot rows feed class-wide transactional/idempotent result_runs. Processed-result verification is separate from marks review. Source revision changes invalidate stale unpublished verification. Admin explicitly publishes an entire class atomically. Old publication remains authoritative until replacement/withdrawal; withdrawals require admin reason. Only current immutable revision is public; screens/PDF/published reports use its identity/school/grading/rank snapshots. |
| D09 | XLSX-only; admin or assignment-scoped teacher access. Export authoritative IDs/names and blank applicable marks columns with versioned exam/roster/config/draft metadata. Reject duplicate/unknown/out-of-scope IDs, name mismatch, formulas, invalid marks and inconsistent absence. Blank cells preserve existing values; explicit zero is numeric. Partial rosters warn on missing rows. Preview then confirmation rechecks permission/versions, atomically applies supplied valid rows to drafts only. Idempotent updates; no import to Submitted/Verified. Support marks/student/result/merit/academic-summary exports; published exports pin revision, unpublished exports labeled. marks_imports keeps metadata/checksum/outcome/audit, NOT permanent original files; <=1000 rows, proposed interpretation of 5 MB in A08, reject macros/external links/unsafe workbooks, private artifacts cleaned within 24h. Library compatibility is reviewed later, no dependency chosen here. |
| D10 | MySQL/InnoDB/utf8mb4, normalized operational records, BIGINT UNSIGNED business PKs, UTC timestamps, Asia/Kathmandu local interpretation and AD DATE values. Restrictive academic FKs, explicit UQs/CHECKs/nullability; generated keys handle sectionless/active scopes; cross-table rules use locked transactions. HMAC-SHA256 lookup index with separate server secret/key rotation; B-tree access is not claimed O(1). Generic failures/throttling, 15-minute session-bound grants, current-publication/identity/epoch validation, authenticated PDF access grant checks and 24h grant cleanup. Standard auth/CSRF/escaping/parameterization/private storage/HTTPS/debug-off remain required. Separate dev/test/prod DBs, synthetic test data and MySQL-specific constraint/concurrency tests. Section 12 maps retention/backups/RPO/RTO and query-driven indexes. |

## 3. Storage and constraint conventions

- All proposed ordinary tables have BIGINT UNSIGNED auto-increment `id` PKs.
  school_profile instead has fixed PK 1. Laravel framework keys remain strings
  where required (sessions, password_reset_tokens, cache, cache_locks, job_batches);
  forcing new numeric keys onto framework storage is not proposed.
- Every dictionary row includes type, nullability and default. `—` = **no default**,
  caller must supply a value. `NULL` = nullable default. Generated fields are STORED,
  database-computed and not writable inputs. All ordinary tables explicitly list
  UTC created_at/updated_at; immutable rows set them on creation only.
- Storage engine InnoDB; default character set utf8mb4. Canonical identifiers use
  explicit binary collation; display text can use the selected supported utf8mb4
  collation. A01 fixes normalization rules before migration. Opaque ASCII UUID/key
  versions are binary-comparison identifiers, never user-facing credentials.
- Listed PK/UQ keys create indexes; additionally listed indexes are proposed query
  paths, not a promise of performance. Every FK receives a supporting left-prefix
  index if no listed PK/UQ/index already covers it; avoid duplicate indexes.
- All FK updates are RESTRICT. FK deletes are RESTRICT unless explicitly CASCADE
  for ephemeral sessions/grants. No normal business hard delete; archive/end records.
  Derived result_lookup_keys may be replaced/pruned. Framework cache/job/token rows
  and expired grants are not protected academic history.
- A nullable composite FK is intentionally unenforced while its nullable reference
  is NULL (e.g. draft enrollment awaiting roll, no current publication). Services
  must enforce required readiness before activating/finalizing a scope.
- Generated uniqueness guards do not evaluate NOW(): status transitions/effective
  dates use serialized services. Do not assume MySQL supports partial indexes.
  The deployed MySQL version and generated-column/FK/CHECK support are unverified
  because no database was connected; B01.3 must verify features/collations and CHECK
  enforcement before choosing migration syntax. This is a design contract, not DDL.
- Proposed DECIMAL capacities are technical upper bounds, not new school maxima.
  Reject excess precision/range before SQL conversion; MySQL rounding/truncation is
  not validation. Numerical capacity and strict-mode deployment are A08.
- JSON is limited to versioned policy contracts, immutable historical snapshots,
  input manifests and restricted audit/import metadata. Identity, academic scope,
  assignments, applicability, marks and foreign-key relationships stay relational.

## 4. Domain inventory

| Domain | Tables | Names |
| --- | ---: | --- |
| Identity and accounts | 5 | `school_profile`, `users`, `login_identifiers`, `teachers`, `students` |
| Academic scope | 11 | `academic_sessions`, `classes`, `sections`, `class_offerings`, `cohorts`, `subjects`, `subject_offerings`, `roll_allocations`, `enrollments`, `enrollment_subject_choices`, `teacher_assignments` |
| Identifiers | 1 | `identifier_sequences` |
| Examinations | 8 | `exam_types`, `examinations`, `exam_classes`, `exam_subjects`, `exam_schedules`, `exam_participants`, `participant_symbols`, `participant_subjects` |
| Marks and submissions | 4 | `marks_batches`, `marks_entries`, `marks_submissions`, `submitted_marks` |
| Grading | 2 | `grading_policies`, `grading_bands` |
| Results | 3 | `result_runs`, `student_results`, `subject_results` |
| Publication | 1 | `publications` |
| Public access | 2 | `result_lookup_keys`, `result_access_grants` |
| Imports and audit | 2 | `marks_imports`, `audit_events` |
| Laravel infrastructure | 7 | `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` |

## 5. Complete proposed data dictionary

All Boolean TINYINT(1) columns also require CHECK(value IN (0,1)). Checks written in
plain-language predicate form below are contracts to translate/verify in B01.3, not
executed DDL. Same-row predicates become supported CHECK constraints; cross-row,
parent-dependent, role, completeness and temporal predicates remain transactional
application invariants. Do not claim a CHECK enforces a join or a clock-dependent rule.

### 1. `school_profile` — Identity and accounts

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | 1 | Singleton PK, never auto-allocated |
| `name` | VARCHAR(150) | No | — | Configured school name |
| `address` | VARCHAR(255) | No | — | School address |
| `phone` | VARCHAR(30) | No | — | Contact number |
| `email` | VARCHAR(254) | Yes | NULL | Contact only, not a staff login |
| `principal_name` | VARCHAR(150) | No | — | Print identity |
| `logo_path` | VARCHAR(255) | Yes | NULL | Private/local asset reference |
| `profile_revision` | BIGINT UNSIGNED | No | 1 | Historical configuration revision |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** none beyond PK.
- **Additional indexes:** none beyond PK/UQ and required FK indexes.
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** id = 1; profile_revision >= 1.
- **Contract:** Single school only. This row is also the serialization lock for last-admin and global account-alias changes.

### 2. `users` — Identity and accounts

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `name` | VARCHAR(255) | No | — | Existing Laravel display name |
| `username` | VARCHAR(100) | No | — | Required username display value |
| `username_normalized` | VARCHAR(100) COLLATE utf8mb4_bin | No | — | Canonical username, see A01 |
| `email` | VARCHAR(254) | Yes | NULL | Registered staff login email |
| `email_normalized` | VARCHAR(254) COLLATE utf8mb4_bin | Yes | NULL | Canonical email, see A01 |
| `email_verified_at` | TIMESTAMP | Yes | NULL | Retained Laravel field; no public signup |
| `password` | VARCHAR(255) | No | — | Laravel-supported password hash only |
| `remember_token` | VARCHAR(100) | Yes | NULL | Framework remember token |
| `role` | VARCHAR(10) | No | — | Admin or Teacher, exactly one |
| `status` | VARCHAR(10) | No | 'Active' | Active or Disabled |
| `must_change_password` | TINYINT(1) | No | 1 | Temporary/reset password first-login gate |
| `password_changed_at` | DATETIME(6) | Yes | NULL | UTC successful password update |
| `auth_version` | BIGINT UNSIGNED | No | 1 | Session revocation epoch |
| `disabled_at` | DATETIME(6) | Yes | NULL | Disable timestamp |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (username_normalized); (email_normalized).
- **Additional indexes:** (role,status).
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** role IN ('Admin','Teacher'); status IN ('Active','Disabled'); Email and normalized email are both NULL or both non-NULL; auth_version >= 1.
- **Contract:** Reuse/extend starter users. Normalize optional blank email to NULL. Global cross-username/email namespace is enforced by login_identifiers plus serialized synchronization, not two independent uniqueness checks alone.

### 3. `login_identifiers` — Identity and accounts

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `user_id` | BIGINT UNSIGNED | No | — | Owning staff account |
| `identifier_normalized` | VARCHAR(254) COLLATE utf8mb4_bin | No | — | Shared username/email namespace |
| `is_username` | TINYINT(1) | No | 0 | Alias serves username login |
| `is_email` | TINYINT(1) | No | 0 | Alias serves registered email login |
| `username_owner` | BIGINT UNSIGNED | Yes | GENERATED STORED: IF(is_username=1,user_id,NULL) | Conditional one username alias per account |
| `email_owner` | BIGINT UNSIGNED | Yes | GENERATED STORED: IF(is_email=1,user_id,NULL) | Conditional one email alias per account |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (identifier_normalized); (username_owner); (email_owner).
- **Additional indexes:** (user_id).
- **FK / delete behavior:** `(user_id) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** Boolean flags in (0,1); at least one flag = 1.
- **Contract:** An identical username/email on the same account uses ONE alias row with both flags; another account cannot claim that value. Account creation/change locks school_profile and synchronizes users + aliases atomically.

### 4. `teachers` — Identity and accounts

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `user_id` | BIGINT UNSIGNED | Yes | NULL | At most one linked staff account |
| `teacher_code` | CHAR(7) COLLATE utf8mb4_bin | No | — | TCH plus four digits, immutable |
| `full_name` | VARCHAR(150) | No | — | Official name |
| `gender` | VARCHAR(30) | No | — | Owner-managed permitted vocabulary |
| `dob` | DATE | No | — | AD birth date |
| `phone` | VARCHAR(30) | No | — | Official contact |
| `email` | VARCHAR(254) | Yes | NULL | Profile contact, not automatically a login alias |
| `address` | VARCHAR(255) | No | — | Official address |
| `qualification` | VARCHAR(150) | No | — | Professional qualification |
| `designation` | VARCHAR(100) | No | — | Position |
| `joining_date` | DATE | No | — | AD joining date |
| `photo_path` | VARCHAR(255) | Yes | NULL | Private optional photo reference |
| `employment_status` | VARCHAR(20) | No | 'Active' | Active, OnLeave, Left, Retired (proposed vocabulary) |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (user_id); (teacher_code).
- **Additional indexes:** (employment_status).
- **FK / delete behavior:** `(user_id) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** teacher_code format TCH[0-9]{4}; nonzero sequence; dob <= joining_date.
- **Contract:** Teacher-role linkage is a cross-table service invariant. Provisioning may create an unlinked profile; activation of a Teacher account requires exactly one profile. No credential/profile duplication.

### 5. `students` — Identity and accounts

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `student_code` | CHAR(8) COLLATE utf8mb4_bin | No | — | ST plus six digits, immutable |
| `full_name` | VARCHAR(150) | No | — | Official identity |
| `dob` | DATE | No | — | AD canonical DOB, private lookup input |
| `gender` | VARCHAR(30) | No | — | Permitted vocabulary pending A10 |
| `admission_date` | DATE | No | — | AD admission date |
| `guardian_name` | VARCHAR(150) | No | — | Guardian identity |
| `guardian_contact` | VARCHAR(50) | No | — | Guardian phone/contact |
| `student_contact` | VARCHAR(50) | Yes | NULL | Optional contact |
| `address` | VARCHAR(255) | No | — | Student address |
| `email` | VARCHAR(254) | Yes | NULL | Optional contact, no account |
| `photo_path` | VARCHAR(255) | Yes | NULL | Private optional photo |
| `status` | VARCHAR(20) | No | 'Active' | Active or Archived; enrollment has its own status |
| `identity_revision` | BIGINT UNSIGNED | No | 1 | Bump on relevant identity correction |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (student_code).
- **Additional indexes:** (full_name); (status).
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** student_code format ST[0-9]{6}; nonzero sequence; dob <= admission_date; identity_revision >= 1.
- **Contract:** Do not make name, DOB, guardian or email unique. Preserve permanent codes and audit all admin corrections; no normal hard delete with academic records.

### 6. `academic_sessions` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `label` | VARCHAR(30) COLLATE utf8mb4_bin | No | — | Unique BS session label |
| `starts_on` | DATE | No | — | AD start |
| `ends_on` | DATE | No | — | AD end |
| `status` | VARCHAR(12) | No | 'Planned' | Planned, Active, Completed, Archived |
| `active_guard` | TINYINT UNSIGNED | Yes | GENERATED STORED: IF(status='Active',1,NULL) | At most one Active session |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (label); (active_guard).
- **Additional indexes:** (starts_on,ends_on).
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** status IN ('Planned','Active','Completed','Archived'); ends_on >= starts_on.
- **Contract:** At most one Active, not a promise that a session must exist at installation. Switching Active sessions serializes on school_profile; overlapping date policy is A10.

### 7. `classes` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `name` | VARCHAR(60) | No | — | Reusable class name |
| `name_normalized` | VARCHAR(60) COLLATE utf8mb4_bin | No | — | Canonical master name |
| `display_order` | SMALLINT UNSIGNED | No | 0 | Institutional ordering |
| `is_active` | TINYINT(1) | No | 1 | Master archival flag |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (name_normalized).
- **Additional indexes:** none beyond PK/UQ and required FK indexes.
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** is_active IN (0,1).

### 8. `sections` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `name` | VARCHAR(40) | No | — | Reusable section label, e.g. A |
| `name_normalized` | VARCHAR(40) COLLATE utf8mb4_bin | No | — | Canonical section label |
| `is_active` | TINYINT(1) | No | 1 | Master archival flag |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (name_normalized).
- **Additional indexes:** none beyond PK/UQ and required FK indexes.
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** is_active IN (0,1).
- **Contract:** No fabricated default section. A NULL section in cohorts represents sectionless scope.

### 9. `class_offerings` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `session_id` | BIGINT UNSIGNED | No | — | Academic session |
| `class_id` | BIGINT UNSIGNED | No | — | Reusable class |
| `status` | VARCHAR(12) | No | 'Active' | Active or Closed |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (session_id,class_id); (id,session_id).
- **Additional indexes:** (class_id,session_id).
- **FK / delete behavior:** `(session_id) → academic_sessions(id)` DELETE RESTRICT, UPDATE RESTRICT; `(class_id) → classes(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** status IN ('Active','Closed').

### 10. `cohorts` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `class_offering_id` | BIGINT UNSIGNED | No | — | Session/class scope |
| `section_id` | BIGINT UNSIGNED | Yes | NULL | Section master, NULL means sectionless |
| `section_key` | BIGINT UNSIGNED | No | GENERATED STORED: COALESCE(section_id,0) | Non-NULL uniqueness discriminator |
| `status` | VARCHAR(12) | No | 'Active' | Active or Closed |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (class_offering_id,section_key); (id,class_offering_id).
- **Additional indexes:** (section_id).
- **FK / delete behavior:** `(class_offering_id) → class_offerings(id)` DELETE RESTRICT, UPDATE RESTRICT; `(section_id) → sections(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** status IN ('Active','Closed').
- **Contract:** ID 0 is never a valid master ID. Only the generated key uses 0; NULLs cannot bypass uniqueness. Mixed sectioned/sectionless offerings remain A02.

### 11. `subjects` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `code` | VARCHAR(30) | No | — | Display subject code |
| `code_normalized` | VARCHAR(30) COLLATE utf8mb4_bin | No | — | Globally unique normalized code |
| `name` | VARCHAR(150) | No | — | Subject name |
| `is_active` | TINYINT(1) | No | 1 | Archival flag |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (code_normalized).
- **Additional indexes:** none beyond PK/UQ and required FK indexes.
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** is_active IN (0,1).

### 12. `subject_offerings` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `class_offering_id` | BIGINT UNSIGNED | No | — | Session/class offering |
| `subject_id` | BIGINT UNSIGNED | No | — | Global subject master |
| `requirement_kind` | VARCHAR(12) | No | — | Compulsory or Optional |
| `credit_hours` | DECIMAL(6,2) | No | — | Positive weight, never default silently to 1 |
| `is_active` | TINYINT(1) | No | 1 | Curriculum availability |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (class_offering_id,subject_id); (id,class_offering_id).
- **Additional indexes:** (subject_id).
- **FK / delete behavior:** `(class_offering_id) → class_offerings(id)` DELETE RESTRICT, UPDATE RESTRICT; `(subject_id) → subjects(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** requirement_kind IN ('Compulsory','Optional'); credit_hours > 0; is_active IN (0,1).
- **Contract:** Exam subject configuration snapshots this curriculum metadata; later master edits cannot change published output.

### 13. `roll_allocations` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `cohort_id` | BIGINT UNSIGNED | No | — | Session/class/sectionless-safe scope |
| `student_id` | BIGINT UNSIGNED | No | — | Owner of reserved roll |
| `roll_number` | VARCHAR(30) COLLATE utf8mb4_bin | No | — | String roll under approved canonicalization |
| `allocation_mode` | VARCHAR(10) | No | — | Manual or Automatic |
| `allocated_by` | BIGINT UNSIGNED | No | — | Admin actor |
| `allocated_at` | DATETIME(6) | No | — | UTC allocation |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (cohort_id,roll_number); (id,cohort_id,student_id).
- **Additional indexes:** (student_id,cohort_id).
- **FK / delete behavior:** `(cohort_id) → cohorts(id)` DELETE RESTRICT, UPDATE RESTRICT; `(student_id) → students(id)` DELETE RESTRICT, UPDATE RESTRICT; `(allocated_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** allocation_mode IN ('Manual','Automatic'); CHAR_LENGTH(TRIM(roll_number)) > 0.
- **Contract:** Reservation ledger preserves scope uniqueness across transfer history; the same student can refer to their old reservation on return. Reassignment to another student is not presumed; policy A03 gates this design.

### 14. `enrollments` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `student_id` | BIGINT UNSIGNED | No | — | Permanent identity |
| `session_id` | BIGINT UNSIGNED | No | — | Redundant for guarded session uniqueness |
| `class_offering_id` | BIGINT UNSIGNED | No | — | Class in this session |
| `cohort_id` | BIGINT UNSIGNED | No | — | Section or sectionless scope |
| `roll_allocation_id` | BIGINT UNSIGNED | Yes | NULL | Draft may await allocation |
| `previous_enrollment_id` | BIGINT UNSIGNED | Yes | NULL | Transfer/promotion/repeat lineage |
| `change_kind` | VARCHAR(12) | No | 'Entry' | Entry, Transfer, Promotion, Repeat, Reentry |
| `starts_on` | DATE | No | — | AD placement start |
| `ends_on` | DATE | Yes | NULL | AD end; prior segment stays immutable |
| `status` | VARCHAR(15) | No | 'Pending' | Pending, Active, Transferred, Promoted, Repeated, Graduated, Withdrawn, Completed, Cancelled |
| `active_student_id` | BIGINT UNSIGNED | Yes | GENERATED STORED: IF(status='Active',student_id,NULL) | One active placement per student/session |
| `change_reason` | VARCHAR(500) | No | — | Entry/transition reason |
| `confirmed_by` | BIGINT UNSIGNED | No | — | Admin confirms entry or promotion |
| `confirmed_at` | DATETIME(6) | No | — | UTC confirmation |
| `revision` | BIGINT UNSIGNED | No | 1 | Optimistic concurrency version |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (session_id,active_student_id); (id,class_offering_id); (id,class_offering_id,cohort_id).
- **Additional indexes:** (student_id,session_id); (cohort_id,status); (previous_enrollment_id).
- **FK / delete behavior:** `(student_id) → students(id)` DELETE RESTRICT, UPDATE RESTRICT; `(class_offering_id,session_id) → class_offerings(id,session_id)` DELETE RESTRICT, UPDATE RESTRICT; `(cohort_id,class_offering_id) → cohorts(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(roll_allocation_id,cohort_id,student_id) → roll_allocations(id,cohort_id,student_id)` DELETE RESTRICT, UPDATE RESTRICT; `(previous_enrollment_id) → enrollments(id)` DELETE RESTRICT, UPDATE RESTRICT; `(confirmed_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** ends_on IS NULL OR ends_on >= starts_on; revision >= 1; Active implies ends_on IS NULL; change_kind IN ('Entry','Transfer','Promotion','Repeat','Reentry'); status IN ('Pending','Active','Transferred','Promoted','Repeated','Graduated','Withdrawn','Completed','Cancelled').
- **Contract:** One row is a historical placement segment, not an overwritable session membership. Transfer closes old + creates new in one transaction; maximum one Active enforced even across cohorts. Cross-segment dates/lineage use locked service validation. Promotion/repeat to a new session is recommended; exceptions need A10.

### 15. `enrollment_subject_choices` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `enrollment_id` | BIGINT UNSIGNED | No | — | Chosen optional subject belongs to this placement |
| `class_offering_id` | BIGINT UNSIGNED | No | — | Scope alignment |
| `subject_offering_id` | BIGINT UNSIGNED | No | — | Optional curriculum offering |
| `selected_at` | DATETIME(6) | No | — | UTC selection |
| `ended_at` | DATETIME(6) | Yes | NULL | Retired selection history |
| `active_guard` | TINYINT UNSIGNED | Yes | GENERATED STORED: IF(ended_at IS NULL,1,NULL) | One current choice per subject |
| `selected_by` | BIGINT UNSIGNED | No | — | Admin actor |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (enrollment_id,subject_offering_id,active_guard).
- **Additional indexes:** none beyond PK/UQ and required FK indexes.
- **FK / delete behavior:** `(enrollment_id,class_offering_id) → enrollments(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(subject_offering_id,class_offering_id) → subject_offerings(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(selected_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** ended_at IS NULL OR ended_at >= selected_at.
- **Contract:** Only Optional offerings selectable; compulsory applicability is derived when confirming roster, not copied as redundant choices. Transfer does not move choices silently.

### 16. `teacher_assignments` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `teacher_id` | BIGINT UNSIGNED | No | — | Responsible teacher |
| `class_offering_id` | BIGINT UNSIGNED | No | — | Session/class alignment |
| `cohort_id` | BIGINT UNSIGNED | No | — | Includes sectionless cohort |
| `subject_offering_id` | BIGINT UNSIGNED | No | — | Assigned subject |
| `starts_at` | DATETIME(6) | No | — | UTC effective start |
| `ends_at` | DATETIME(6) | Yes | NULL | UTC effective end |
| `status` | VARCHAR(12) | No | 'Planned' | Planned, Active, Ended, Cancelled |
| `active_guard` | TINYINT UNSIGNED | Yes | GENERATED STORED: IF(status='Active',1,NULL) | One active responsible teacher for a scope |
| `reason` | VARCHAR(500) | No | — | Assignment or reassignment reason |
| `assigned_by` | BIGINT UNSIGNED | No | — | Admin actor |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (cohort_id,subject_offering_id,active_guard).
- **Additional indexes:** (teacher_id,status); (cohort_id,subject_offering_id,starts_at,ends_at).
- **FK / delete behavior:** `(teacher_id) → teachers(id)` DELETE RESTRICT, UPDATE RESTRICT; `(cohort_id,class_offering_id) → cohorts(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(subject_offering_id,class_offering_id) → subject_offerings(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(assigned_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** status IN ('Planned','Active','Ended','Cancelled'); ends_at IS NULL OR ends_at > starts_at.
- **Contract:** Effective-date overlap requires serialized validation; a generated index cannot depend on NOW(). Request authorization checks both Active status and effective interval. Old rows and original marks authors survive reassignment.

### 17. `identifier_sequences` — Identifiers

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `kind` | VARCHAR(15) | No | — | Student, Teacher, Symbol, Roll |
| `scope_key` | VARCHAR(80) COLLATE utf8mb4_bin | No | — | global, BS year, or cohort ID |
| `next_number` | BIGINT UNSIGNED | No | 1 | Next candidate under row lock |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (kind,scope_key).
- **Additional indexes:** none beyond PK/UQ and required FK indexes.
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** kind IN ('Student','Teacher','Symbol','Roll'); next_number >= 1.
- **Contract:** Small allocation counter only. Counters/uniqueness live in one transaction; failed/manual collisions never overwrite records. Student/teacher codes are never recycled. Symbol year definition is A03.

### 18. `exam_types` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `name` | VARCHAR(60) | No | — | Admin-managed type |
| `name_normalized` | VARCHAR(60) COLLATE utf8mb4_bin | No | — | Unique type name |
| `is_active` | TINYINT(1) | No | 1 | Do not delete referenced types |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (name_normalized).
- **Additional indexes:** none beyond PK/UQ and required FK indexes.
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** is_active IN (0,1).

### 19. `examinations` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `session_id` | BIGINT UNSIGNED | No | — | Academic session |
| `exam_type_id` | BIGINT UNSIGNED | No | — | Reusable exam type |
| `code` | VARCHAR(40) | No | — | Globally unique display code |
| `code_normalized` | VARCHAR(40) COLLATE utf8mb4_bin | No | — | Canonical code |
| `name` | VARCHAR(150) | No | — | Exam title |
| `name_normalized` | VARCHAR(150) COLLATE utf8mb4_bin | No | — | Normalized session name |
| `starts_on` | DATE | No | — | AD local start |
| `ends_on` | DATE | No | — | AD local end |
| `symbol_bs_year` | SMALLINT UNSIGNED | No | — | Approved annual counter year, A03 |
| `status` | VARCHAR(15) | No | 'Draft' | Draft, Scheduled, In Progress, Marks Entry, Processing, Completed, Archived |
| `configuration_locked_at` | DATETIME(6) | Yes | NULL | Global lock after any marks entry begins |
| `revision` | BIGINT UNSIGNED | No | 1 | Exam metadata concurrency version |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (code_normalized); (session_id,name_normalized); (id,session_id).
- **Additional indexes:** (session_id,status).
- **FK / delete behavior:** `(session_id) → academic_sessions(id)` DELETE RESTRICT, UPDATE RESTRICT; `(exam_type_id) → exam_types(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** ends_on >= starts_on; symbol_bs_year BETWEEN 1000 AND 9999; revision >= 1; status IN ('Draft','Scheduled','In Progress','Marks Entry','Processing','Completed','Archived').
- **Contract:** Single/multiple classes use exam_classes. Configuration lock is conservatively exam-wide; controlled changes lock exam, invalidate affected source revisions and retain audit evidence.

### 20. `exam_classes` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_id` | BIGINT UNSIGNED | No | — | Examination |
| `session_id` | BIGINT UNSIGNED | No | — | Cross-session FK alignment |
| `class_offering_id` | BIGINT UNSIGNED | No | — | Participating session/class |
| `grading_policy_id` | BIGINT UNSIGNED | No | — | Pinned immutable policy revision |
| `configuration_revision` | BIGINT UNSIGNED | No | 1 | Subject/curriculum configuration revision |
| `roster_revision` | BIGINT UNSIGNED | No | 1 | Confirmed applicability and identity roster revision |
| `source_revision` | BIGINT UNSIGNED | No | 1 | Any result-relevant source change increments |
| `roster_confirmed_by` | BIGINT UNSIGNED | Yes | NULL | Admin confirms included/excluded roster |
| `roster_confirmed_at` | DATETIME(6) | Yes | NULL | Required before symbol allocation |
| `last_run_number` | BIGINT UNSIGNED | No | 0 | Row-locked run sequence |
| `current_publication_id` | BIGINT UNSIGNED | Yes | NULL | Only public authoritative revision |
| `grant_epoch` | BIGINT UNSIGNED | No | 1 | Replacement/withdrawal grant invalidation |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (exam_id,class_offering_id); (id,class_offering_id).
- **Additional indexes:** (class_offering_id); (current_publication_id).
- **FK / delete behavior:** `(exam_id,session_id) → examinations(id,session_id)` DELETE RESTRICT, UPDATE RESTRICT; `(class_offering_id,session_id) → class_offerings(id,session_id)` DELETE RESTRICT, UPDATE RESTRICT; `(grading_policy_id) → grading_policies(id)` DELETE RESTRICT, UPDATE RESTRICT; `(roster_confirmed_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT; `(current_publication_id,id) → publications(id,exam_class_id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** All revisions/epoch >= 1; Confirmation actor/time both NULL or both present.
- **Contract:** Add current-publication FK after publications exists. A nullable pointer supports no publication/withdrawal; changing it never mutates old result content. Source changes alone do NOT clear an existing authoritative publication (D08).

### 21. `exam_subjects` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_class_id` | BIGINT UNSIGNED | No | — | Class-specific exam scope |
| `class_offering_id` | BIGINT UNSIGNED | No | — | Offering alignment |
| `subject_offering_id` | BIGINT UNSIGNED | No | — | Valid curriculum subject |
| `code_snapshot` | VARCHAR(30) | No | — | Locked historical subject code |
| `name_snapshot` | VARCHAR(150) | No | — | Locked subject title |
| `requirement_kind` | VARCHAR(12) | No | — | Compulsory or Optional snapshot |
| `credit_hours` | DECIMAL(6,2) | No | — | Positive class-specific exam weight |
| `theory_max` | DECIMAL(8,2) | Yes | NULL | NULL means not applicable |
| `theory_pass` | DECIMAL(8,2) | Yes | NULL | Required exactly when theory applies |
| `practical_max` | DECIMAL(8,2) | Yes | NULL | NULL means not applicable |
| `practical_pass` | DECIMAL(8,2) | Yes | NULL | Required exactly when practical applies |
| `full_marks` | DECIMAL(9,2) | No | GENERATED STORED: COALESCE(theory_max,0)+COALESCE(practical_max,0) | Never independent editable input |
| `revision` | BIGINT UNSIGNED | No | 1 | Controlled configuration revision |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (exam_class_id,subject_offering_id); (id,exam_class_id,class_offering_id).
- **Additional indexes:** none beyond PK/UQ and required FK indexes.
- **FK / delete behavior:** `(exam_class_id,class_offering_id) → exam_classes(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(subject_offering_id,class_offering_id) → subject_offerings(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** requirement_kind IN ('Compulsory','Optional'); credit_hours > 0; revision >= 1; At least one maximum non-NULL; Each maximum NULL iff its pass value NULL; applicable maximum > 0; pass BETWEEN 0 AND maximum.
- **Contract:** Practical-only is valid. No component represented by maximum zero. Locked configuration corrections retain before/after evidence; result inputs snapshot prior limits. A04 addresses grade band/pass conflicts.

### 22. `exam_schedules` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_subject_id` | BIGINT UNSIGNED | No | — | One class/subject exam slot |
| `scheduled_on` | DATE | No | — | AD date in Asia/Kathmandu |
| `starts_at` | DATETIME(6) | No | — | UTC start instant |
| `ends_at` | DATETIME(6) | No | — | UTC end instant |
| `revision` | BIGINT UNSIGNED | No | 1 | Concurrent rescheduling protection |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (exam_subject_id).
- **Additional indexes:** (starts_at,ends_at).
- **FK / delete behavior:** `(exam_subject_id) → exam_subjects(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** ends_at > starts_at; revision >= 1.
- **Contract:** One interval per class/subject is proposed (A10). Validate local date and exam range; prohibit overlap for any common applicable participant, even across exams. No room, invigilator or admit-card tables.

### 23. `exam_participants` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_class_id` | BIGINT UNSIGNED | No | — | Class/exam roster |
| `class_offering_id` | BIGINT UNSIGNED | No | — | Scope alignment |
| `enrollment_id` | BIGINT UNSIGNED | No | — | Historical placement, never retarget after confirmation |
| `cohort_id` | BIGINT UNSIGNED | No | — | Frozen section/sectionless scope |
| `roster_status` | VARCHAR(10) | No | 'Included' | Included or Excluded |
| `reason` | VARCHAR(500) | No | — | Inclusion/exclusion reason |
| `identity_snapshot` | JSON | No | — | Student code/name/DOB and approved identity fields at roster confirmation |
| `roll_snapshot` | VARCHAR(30) | Yes | NULL | Historical roll, see A03 |
| `roster_revision` | BIGINT UNSIGNED | No | 1 | Version at confirmation |
| `recorded_by` | BIGINT UNSIGNED | No | — | Admin roster actor |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (exam_class_id,enrollment_id); (id,exam_class_id,class_offering_id,cohort_id); (id,exam_class_id).
- **Additional indexes:** (enrollment_id).
- **FK / delete behavior:** `(exam_class_id,class_offering_id) → exam_classes(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(enrollment_id,class_offering_id,cohort_id) → enrollments(id,class_offering_id,cohort_id)` DELETE RESTRICT, UPDATE RESTRICT; `(recorded_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** roster_status IN ('Included','Excluded'); CHAR_LENGTH(TRIM(reason)) > 0; roster_revision >= 1.
- **Contract:** Later enrollment transfers do not move this roster. Do not hard-delete excluded participants or discard reasons. Applicability and roster edits after marking use controlled correction and revision invalidation.

### 24. `participant_symbols` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `participant_id` | BIGINT UNSIGNED | No | — | Owning examination participation |
| `symbol` | VARCHAR(50) COLLATE utf8mb4_bin | No | — | Canonical globally unique display identifier |
| `allocation_mode` | VARCHAR(10) | No | — | Manual or Automatic |
| `allocation_bs_year` | SMALLINT UNSIGNED | Yes | NULL | Annual counter year for automatic mode |
| `is_current` | TINYINT(1) | No | 1 | Current pre-publication association |
| `current_guard` | TINYINT UNSIGNED | Yes | GENERATED STORED: IF(is_current=1,1,NULL) | At most one current symbol per participant |
| `allocated_by` | BIGINT UNSIGNED | No | — | Admin actor |
| `allocated_at` | DATETIME(6) | No | — | UTC allocation |
| `correction_reason` | VARCHAR(500) | Yes | NULL | Mandatory on replacement, audited |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (symbol); (participant_id,current_guard).
- **Additional indexes:** (participant_id).
- **FK / delete behavior:** `(participant_id) → exam_participants(id)` DELETE RESTRICT, UPDATE RESTRICT; `(allocated_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** allocation_mode IN ('Manual','Automatic'); is_current IN (0,1); Automatic mode requires 4-digit BS year and exactly 10 decimal digits in symbol.
- **Contract:** Retain old symbols as retired reservations and audit corrections; never silently reassign an old symbol (A03). Correction is pre-publication only; an ever-published participation cannot be recoded by ordinary workflow.

### 25. `participant_subjects` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `participant_id` | BIGINT UNSIGNED | No | — | Roster participant |
| `exam_class_id` | BIGINT UNSIGNED | No | — | Class/exam consistency |
| `class_offering_id` | BIGINT UNSIGNED | No | — | Curriculum consistency |
| `cohort_id` | BIGINT UNSIGNED | No | — | Frozen section scope |
| `exam_subject_id` | BIGINT UNSIGNED | No | — | Configured exam subject |
| `choice_id` | BIGINT UNSIGNED | Yes | NULL | Optional selection evidence |
| `is_applicable` | TINYINT(1) | No | 1 | Compulsory or selected optional; exclusion is explicit |
| `reason` | VARCHAR(500) | Yes | NULL | Required when applicability overridden/excluded |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (participant_id,exam_subject_id); (id,exam_subject_id,cohort_id); (id,participant_id).
- **Additional indexes:** (exam_subject_id,cohort_id).
- **FK / delete behavior:** `(participant_id,exam_class_id,class_offering_id,cohort_id) → exam_participants(id,exam_class_id,class_offering_id,cohort_id)` DELETE RESTRICT, UPDATE RESTRICT; `(exam_subject_id,exam_class_id,class_offering_id) → exam_subjects(id,exam_class_id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(choice_id) → enrollment_subject_choices(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** is_applicable IN (0,1); Non-applicable row requires nonblank reason.
- **Contract:** Application validates optional choice belongs to the same enrollment/offering and its effective interval. Roster confirmation materializes every applicable compulsory/selected optional subject; excludes unrelated subjects. A05 resolves optional NG treatment.

### 26. `marks_batches` — Marks and submissions

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_subject_id` | BIGINT UNSIGNED | No | — | Configured subject |
| `exam_class_id` | BIGINT UNSIGNED | No | — | Class/exam alignment |
| `class_offering_id` | BIGINT UNSIGNED | No | — | Academic scope |
| `cohort_id` | BIGINT UNSIGNED | No | — | Section or sectionless batch |
| `status` | VARCHAR(12) | No | 'Pending' | Pending, Draft, Submitted, Returned, Verified |
| `draft_revision` | BIGINT UNSIGNED | No | 1 | Increment each real draft change |
| `last_submission_no` | BIGINT UNSIGNED | No | 0 | Row-locked submission sequence |
| `current_submission_id` | BIGINT UNSIGNED | Yes | NULL | Latest submitted/reviewed immutable marks snapshot |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (exam_subject_id,cohort_id); (id,exam_subject_id,cohort_id).
- **Additional indexes:** (exam_class_id,status).
- **FK / delete behavior:** `(exam_subject_id,exam_class_id,class_offering_id) → exam_subjects(id,exam_class_id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(cohort_id,class_offering_id) → cohorts(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(current_submission_id,id) → marks_submissions(id,batch_id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** status IN ('Pending','Draft','Submitted','Returned','Verified'); draft_revision >= 1.
- **Contract:** Current-submission FK is added last. Batch scope is D08 exam/class/section/subject; assignment grants access but is NOT the batch identity. Reassignment does not duplicate the batch.

### 27. `marks_entries` — Marks and submissions

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `batch_id` | BIGINT UNSIGNED | No | — | Current draft batch |
| `participant_subject_id` | BIGINT UNSIGNED | No | — | Applicable roster subject |
| `exam_subject_id` | BIGINT UNSIGNED | No | — | Cross-scope FK alignment |
| `cohort_id` | BIGINT UNSIGNED | No | — | Frozen section alignment |
| `theory_mark` | DECIMAL(8,2) | Yes | NULL | NULL + not absent = missing; numeric 0 is valid |
| `practical_mark` | DECIMAL(8,2) | Yes | NULL | Same distinction |
| `theory_absent` | TINYINT(1) | No | 0 | Explicit absence for applicable theory |
| `practical_absent` | TINYINT(1) | No | 0 | Explicit absence for applicable practical |
| `created_by` | BIGINT UNSIGNED | No | — | Original author, never changed on reassignment |
| `created_assignment_id` | BIGINT UNSIGNED | Yes | NULL | Original teacher assignment; NULL for authorized admin correction |
| `last_modified_by` | BIGINT UNSIGNED | No | — | Most recent actor |
| `revision` | BIGINT UNSIGNED | No | 1 | Optimistic update version |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (participant_subject_id); (id,batch_id); (id,participant_subject_id,batch_id).
- **Additional indexes:** (batch_id).
- **FK / delete behavior:** `(batch_id,exam_subject_id,cohort_id) → marks_batches(id,exam_subject_id,cohort_id)` DELETE RESTRICT, UPDATE RESTRICT; `(participant_subject_id,exam_subject_id,cohort_id) → participant_subjects(id,exam_subject_id,cohort_id)` DELETE RESTRICT, UPDATE RESTRICT; `(created_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT; `(created_assignment_id) → teacher_assignments(id)` DELETE RESTRICT, UPDATE RESTRICT; `(last_modified_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** Marks NULL or >= 0; Absence flags Boolean; absent implies corresponding mark NULL; revision >= 1.
- **Contract:** Maxima/applicability require locked parent validation; CHECK cannot query parent tables. Reject >2-place input before MySQL conversion so DECIMAL does not silently round it. Inapplicable components remain NULL/not-absent. Admin exceptional editing requires reason/audit, not implicit unrestricted permission.

### 28. `marks_submissions` — Marks and submissions

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `batch_id` | BIGINT UNSIGNED | No | — | Submission unit |
| `submission_no` | BIGINT UNSIGNED | No | — | Version within batch |
| `draft_revision` | BIGINT UNSIGNED | No | — | Exact submitted draft revision |
| `status` | VARCHAR(12) | No | 'Submitted' | Submitted, Returned, Verified |
| `submitted_by` | BIGINT UNSIGNED | No | — | Actor |
| `submitted_at` | DATETIME(6) | No | — | UTC submission |
| `reviewed_by` | BIGINT UNSIGNED | Yes | NULL | Admin review actor |
| `reviewed_at` | DATETIME(6) | Yes | NULL | UTC review time |
| `review_reason` | VARCHAR(1000) | Yes | NULL | Mandatory nonblank for Returned |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (batch_id,submission_no); (batch_id,draft_revision); (id,batch_id).
- **Additional indexes:** (batch_id,status).
- **FK / delete behavior:** `(batch_id) → marks_batches(id)` DELETE RESTRICT, UPDATE RESTRICT; `(submitted_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT; `(reviewed_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** status IN ('Submitted','Returned','Verified'); Returned requires nonblank review_reason; Returned/Verified require reviewer/time; Submitted has neither.
- **Contract:** Submitted snapshot values never change. Review metadata transitions once; audit captures each review. Resubmission after Returned creates a new row and new immutable values, never overwrites a former submission.

### 29. `submitted_marks` — Marks and submissions

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `submission_id` | BIGINT UNSIGNED | No | — | Immutable submitted snapshot |
| `batch_id` | BIGINT UNSIGNED | No | — | Batch FK consistency |
| `marks_entry_id` | BIGINT UNSIGNED | No | — | Draft row from which snapshot was taken |
| `participant_subject_id` | BIGINT UNSIGNED | No | — | Stable applicability link |
| `theory_mark` | DECIMAL(8,2) | Yes | NULL | Copied value |
| `practical_mark` | DECIMAL(8,2) | Yes | NULL | Copied value |
| `theory_absent` | TINYINT(1) | No | 0 | Copied component absence |
| `practical_absent` | TINYINT(1) | No | 0 | Copied component absence |
| `author_id` | BIGINT UNSIGNED | No | — | Original marks author copied from entry |
| `last_editor_id` | BIGINT UNSIGNED | No | — | Editor at submission time |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (submission_id,marks_entry_id); (id,participant_subject_id).
- **Additional indexes:** (participant_subject_id).
- **FK / delete behavior:** `(submission_id,batch_id) → marks_submissions(id,batch_id)` DELETE RESTRICT, UPDATE RESTRICT; `(marks_entry_id,participant_subject_id,batch_id) → marks_entries(id,participant_subject_id,batch_id)` DELETE RESTRICT, UPDATE RESTRICT; `(author_id) → users(id)` DELETE RESTRICT, UPDATE RESTRICT; `(last_editor_id) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** Same nonnegative/absence rules as marks_entries; completeness required by service.
- **Contract:** Relational, immutable marks history is essential: result processing references these verified values, never a mutable draft. This avoids a generic event-sourcing layer.

### 30. `grading_policies` — Grading

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `name` | VARCHAR(80) | No | — | Policy family name |
| `version` | INT UNSIGNED | No | — | Immutable revision number |
| `status` | VARCHAR(10) | No | 'Draft' | Draft, Active, Retired |
| `rounding_mode` | VARCHAR(20) | No | 'HALF_UP' | Final display only |
| `display_places` | TINYINT UNSIGNED | No | 2 | Percentage/GPA display scale |
| `policy_contract` | JSON | No | — | Versioned approved component/NG/optional/absence/calculation rules |
| `approved_by` | BIGINT UNSIGNED | Yes | NULL | Admin activation actor |
| `approved_at` | DATETIME(6) | Yes | NULL | Activation date |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (name,version).
- **Additional indexes:** (status).
- **FK / delete behavior:** `(approved_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** status IN ('Draft','Active','Retired'); rounding_mode = 'HALF_UP'; display_places = 2; version >= 1.
- **Contract:** JSON stores bounded policy semantics/version, not executable formulas. Activation requires complete approved A04/A05 decisions and nonoverlapping gap-free bands. Once referenced by an exam, clone a new policy revision rather than editing it.

### 31. `grading_bands` — Grading

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `grading_policy_id` | BIGINT UNSIGNED | No | — | Policy revision |
| `lower_percent` | DECIMAL(5,2) | No | — | Inclusive lower threshold |
| `upper_percent` | DECIMAL(5,2) | No | — | Upper threshold |
| `upper_inclusive` | TINYINT(1) | No | 0 | Only top band includes 100 |
| `grade_code` | VARCHAR(8) | No | — | A+, A, B+, B, C+, C, D, NG initially |
| `grade_point` | DECIMAL(6,2) | Yes | NULL | NULL for NG |
| `is_ng` | TINYINT(1) | No | 0 | NG classification |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (grading_policy_id,lower_percent); (grading_policy_id,grade_code).
- **Additional indexes:** none beyond PK/UQ and required FK indexes.
- **FK / delete behavior:** `(grading_policy_id) → grading_policies(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** 0 <= lower_percent < upper_percent <= 100; Boolean flags; upper_inclusive = 1 iff upper_percent = 100; is_ng = 1 iff grade_point IS NULL; non-NG point >= 0.
- **Contract:** Cross-row overlap/coverage must be validated under a policy lock. The initial D06 bands are recorded below, not seeded in this task.

### 32. `result_runs` — Results

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_class_id` | BIGINT UNSIGNED | No | — | Atomic all-section class processing scope |
| `run_no` | BIGINT UNSIGNED | No | — | Class-local revision number |
| `source_revision` | BIGINT UNSIGNED | No | — | Exact class source version |
| `configuration_revision` | BIGINT UNSIGNED | No | — | Configuration input revision |
| `roster_revision` | BIGINT UNSIGNED | No | — | Roster input revision |
| `grading_policy_id` | BIGINT UNSIGNED | No | — | Pinned policy revision |
| `calculation_version` | VARCHAR(40) | No | — | Implementation version, not mutable code name |
| `request_key` | CHAR(36) COLLATE utf8mb4_bin | No | — | Caller idempotency key |
| `status` | VARCHAR(12) | No | 'Running' | Running, Complete, Failed |
| `school_snapshot` | JSON | No | — | Name/address/logo reference/principal and template data at processing |
| `policy_snapshot` | JSON | No | — | Pinned policy and band content for reproduction |
| `input_manifest` | JSON | No | — | Verified submission IDs/revisions, roster/subject/identity revisions |
| `processed_by` | BIGINT UNSIGNED | No | — | Admin actor |
| `processed_at` | DATETIME(6) | Yes | NULL | UTC completion |
| `rank_ready` | TINYINT(1) | No | 0 | All applicable comparable cohorts complete |
| `verified_by` | BIGINT UNSIGNED | Yes | NULL | PROCESSED result verification, separate from marks review |
| `verified_at` | DATETIME(6) | Yes | NULL | UTC review |
| `verified_source_revision` | BIGINT UNSIGNED | Yes | NULL | Exact reviewed source |
| `failure_code` | VARCHAR(100) | Yes | NULL | Sanitized processing failure, no secrets |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (exam_class_id,run_no); (exam_class_id,source_revision,grading_policy_id,calculation_version); (request_key); (id,exam_class_id).
- **Additional indexes:** (exam_class_id,status).
- **FK / delete behavior:** `(exam_class_id) → exam_classes(id)` DELETE RESTRICT, UPDATE RESTRICT; `(grading_policy_id) → grading_policies(id)` DELETE RESTRICT, UPDATE RESTRICT; `(processed_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT; `(verified_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** status IN ('Running','Complete','Failed'); rank_ready IN (0,1); Verification actor/time/source all NULL or all non-NULL; verification requires Complete.
- **Contract:** Complete inputs/outputs are immutable; verification is audited append-only metadata set once. A changed live source makes prior verification stale by comparison, without rewriting an existing publication. Retry Failed runs using the same idempotency identity; never duplicate Complete runs.

### 33. `student_results` — Results

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `result_run_id` | BIGINT UNSIGNED | No | — | Immutable processing revision |
| `exam_class_id` | BIGINT UNSIGNED | No | — | Participant/run scope alignment |
| `participant_id` | BIGINT UNSIGNED | No | — | Frozen exam participant |
| `identity_snapshot` | JSON | No | — | Student ID/name/symbol/class/section/roll/DOB required for historical marksheet |
| `applicable_max_total` | DECIMAL(14,2) | Yes | NULL | Exact denominator; NULL until processing completes |
| `obtained_total` | DECIMAL(14,2) | Yes | NULL | Exact numerator, absence treatment gated A05 |
| `percentage_display` | DECIMAL(5,2) | Yes | NULL | Half-up 2-place display, NOT ranking input |
| `weighted_grade_sum` | DECIMAL(20,4) | Yes | NULL | Exact sum of grade_point * credit_hours |
| `credit_sum` | DECIMAL(14,2) | Yes | NULL | Applicable credit total |
| `gpa_display` | DECIMAL(6,2) | Yes | NULL | NULL if any applicable subject NG/incomplete |
| `result_status` | VARCHAR(12) | No | 'Incomplete' | Pass, NG, Incomplete, Invalid |
| `merit_cohort` | VARCHAR(100) | Yes | NULL | Approved comparable subgroup within class |
| `rank_number` | INT UNSIGNED | Yes | NULL | Competition rank, service-generated only |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (result_run_id,participant_id); (id,participant_id); (id,result_run_id).
- **Additional indexes:** (result_run_id,merit_cohort,rank_number).
- **FK / delete behavior:** `(result_run_id,exam_class_id) → result_runs(id,exam_class_id)` DELETE RESTRICT, UPDATE RESTRICT; `(participant_id,exam_class_id) → exam_participants(id,exam_class_id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** result_status IN ('Pass','NG','Incomplete','Invalid'); Totals nonnegative; denominator > 0 when present; percentage_display NULL or BETWEEN 0 AND 100; NG/Incomplete/Invalid implies rank_number NULL; NG implies gpa_display NULL; rank_number NULL or >= 1; When both present: obtained_total <= applicable_max_total; weighted_grade_sum >= 0; credit_sum > 0; gpa_display >= 0.
- **Contract:** Exact percentage is the total ratio; exact GPA the weighted-sum ratio. Never sort rounded displays. A05/A06 gate arithmetic/cohort semantics.

### 34. `subject_results` — Results

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `student_result_id` | BIGINT UNSIGNED | No | — | Parent participant result |
| `participant_id` | BIGINT UNSIGNED | No | — | Result/applicability alignment |
| `participant_subject_id` | BIGINT UNSIGNED | No | — | Applicable subject |
| `submitted_mark_id` | BIGINT UNSIGNED | No | — | Verified immutable mark source |
| `configuration_snapshot` | JSON | No | — | Subject code/name/maxima/pass limits/weight at processing |
| `subject_obtained` | DECIMAL(9,2) | Yes | NULL | Exact component aggregate; absence policy A05 |
| `subject_max` | DECIMAL(9,2) | No | — | Applicable maxima denominator |
| `component_passed` | TINYINT(1) | No | 0 | Every applicable component passes |
| `result_status` | VARCHAR(12) | No | 'Incomplete' | Pass, NG, Incomplete, Invalid |
| `threshold_band_id` | BIGINT UNSIGNED | Yes | NULL | Unrounded percent classification before failure override |
| `grade_code` | VARCHAR(8) | Yes | NULL | Final subject grade, possibly NG override |
| `grade_point` | DECIMAL(6,2) | Yes | NULL | No grade point for NG |
| `failure_reason` | VARCHAR(255) | Yes | NULL | Required component failure/absence or invalid input |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (student_result_id,participant_subject_id).
- **Additional indexes:** (submitted_mark_id).
- **FK / delete behavior:** `(student_result_id,participant_id) → student_results(id,participant_id)` DELETE RESTRICT, UPDATE RESTRICT; `(participant_subject_id,participant_id) → participant_subjects(id,participant_id)` DELETE RESTRICT, UPDATE RESTRICT; `(submitted_mark_id,participant_subject_id) → submitted_marks(id,participant_subject_id)` DELETE RESTRICT, UPDATE RESTRICT; `(threshold_band_id) → grading_bands(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** subject_max > 0; component_passed IN (0,1); result_status IN ('Pass','NG','Incomplete','Invalid'); NG implies grade_point NULL; subject_obtained NULL or BETWEEN 0 AND subject_max.
- **Contract:** Parent policy and threshold band must agree; applicable roster source, verified submission and component limits are rechecked in the processing transaction.

### 35. `publications` — Publication

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_class_id` | BIGINT UNSIGNED | No | — | All-section class publication scope |
| `result_run_id` | BIGINT UNSIGNED | No | — | Complete verified immutable result run |
| `supersedes_publication_id` | BIGINT UNSIGNED | Yes | NULL | Previous authoritative publication |
| `published_by` | BIGINT UNSIGNED | No | — | Admin actor |
| `published_at` | DATETIME(6) | No | — | UTC publication |
| `reason` | VARCHAR(1000) | No | — | Initial publication or replacement reason |
| `template_version` | VARCHAR(40) | No | — | Frozen marksheet/document rendering contract |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (result_run_id); (id,exam_class_id).
- **Additional indexes:** (exam_class_id,published_at).
- **FK / delete behavior:** `(result_run_id,exam_class_id) → result_runs(id,exam_class_id)` DELETE RESTRICT, UPDATE RESTRICT; `(supersedes_publication_id,exam_class_id) → publications(id,exam_class_id)` DELETE RESTRICT, UPDATE RESTRICT; `(published_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** CHAR_LENGTH(TRIM(reason)) > 0.
- **Contract:** Immutable publication event and content linkage. Withdrawal/replacement reasons are audit_events, not deletions of result rows. exam_classes.current_publication_id is the sole authority. No second published-results payload table: results + school/policy/identity/config snapshots already provide the immutable document revision.

### 36. `result_lookup_keys` — Public access

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `publication_id` | BIGINT UNSIGNED | No | — | Current class publication |
| `student_result_id` | BIGINT UNSIGNED | No | — | Exact private result |
| `key_version` | VARCHAR(40) COLLATE utf8mb4_bin | No | — | Server key-ring identifier, never a secret |
| `lookup_digest` | BINARY(32) | No | — | Standard HMAC-SHA256 digest of canonical tuple |
| `identity_revision` | BIGINT UNSIGNED | No | — | Identity used for this lookup derivation |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (key_version,lookup_digest); (publication_id,student_result_id,key_version).
- **Additional indexes:** (publication_id); (student_result_id).
- **FK / delete behavior:** `(publication_id) → publications(id)` DELETE RESTRICT, UPDATE RESTRICT; `(student_result_id) → student_results(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** identity_revision >= 1.
- **Contract:** Derived replaceable current-only index, not an immutable academic record. Service verifies result run belongs to publication; current pointer and identity epoch are authoritative. Remove/repoint on withdrawal/replacement; keep old result history private. Key status/secret resides in server configuration/secret manager, not a new database key-vault table.

### 37. `result_access_grants` — Public access

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `session_id` | VARCHAR(255) COLLATE utf8mb4_bin | No | — | Server-side session binding |
| `token_digest` | BINARY(32) | No | — | Hash of random grant token; raw token stays in session |
| `publication_id` | BIGINT UNSIGNED | No | — | Granted current publication |
| `student_result_id` | BIGINT UNSIGNED | No | — | Only this student result |
| `student_id` | BIGINT UNSIGNED | No | — | Live identity revision check |
| `identity_revision` | BIGINT UNSIGNED | No | — | Identity epoch at issue |
| `grant_epoch` | BIGINT UNSIGNED | No | — | Class publication epoch at issue |
| `issued_at` | DATETIME(6) | No | — | UTC issue |
| `expires_at` | DATETIME(6) | No | — | Exactly 15 minutes after issue |
| `revoked_at` | DATETIME(6) | Yes | NULL | Explicit invalidation |
| `revoke_reason` | VARCHAR(100) | Yes | NULL | Sanitized reason |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (token_digest).
- **Additional indexes:** (session_id,expires_at); (expires_at); (publication_id); (student_id,identity_revision).
- **FK / delete behavior:** `(session_id) → sessions(id)` DELETE CASCADE, UPDATE RESTRICT; `(publication_id) → publications(id)` DELETE RESTRICT, UPDATE RESTRICT; `(student_result_id) → student_results(id)` DELETE RESTRICT, UPDATE RESTRICT; `(student_id) → students(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** expires_at > issued_at; service sets issued_at + 15 minutes; identity_revision >= 1; grant_epoch >= 1.
- **Contract:** Grant/result/student/publication joins are revalidated per request. Token and session must BOTH match; do not expose grants in URLs. Expired grants are deleted within 24 hours; this ephemeral cleanup is not academic-history deletion.

### 38. `marks_imports` — Imports and audit

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `batch_id` | BIGINT UNSIGNED | No | — | Target draft batch |
| `requested_by` | BIGINT UNSIGNED | No | — | Authorized admin or assigned teacher |
| `request_key` | CHAR(36) COLLATE utf8mb4_bin | No | — | Idempotent confirmation identity |
| `template_version` | VARCHAR(40) | No | — | Approved XLSX schema |
| `expected_draft_revision` | BIGINT UNSIGNED | No | — | Reject stale draft |
| `expected_configuration_revision` | BIGINT UNSIGNED | No | — | Reject stale limits/curriculum |
| `expected_roster_revision` | BIGINT UNSIGNED | No | — | Reject stale identities/participants |
| `metadata_snapshot` | JSON | No | — | Exam/class/section/subject and identity/template version manifest |
| `source_name` | VARCHAR(255) | No | — | Sanitized original filename, never used as storage path |
| `file_checksum` | BINARY(32) | No | — | Standard SHA-256 content checksum for audit/idempotency |
| `size_bytes` | INT UNSIGNED | No | — | At most 5,000,000 bytes proposed in A08 |
| `row_count` | SMALLINT UNSIGNED | No | 0 | At most 1000 student rows |
| `private_path` | VARCHAR(255) | Yes | NULL | Temporary original upload only |
| `validation_report_path` | VARCHAR(255) | Yes | NULL | Optional private temporary preview artifact |
| `status` | VARCHAR(12) | No | 'Uploaded' | Uploaded, Validated, Rejected, Applied, Expired |
| `outcome` | JSON | Yes | NULL | Counts/warnings/error codes; minimal IDs, no credentials |
| `applied_at` | DATETIME(6) | Yes | NULL | Atomic draft update completion |
| `delete_after` | DATETIME(6) | No | — | No later than uploaded creation + 24 hours |
| `cleaned_at` | DATETIME(6) | Yes | NULL | Original/preview artifacts deleted and paths cleared |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (requested_by,request_key).
- **Additional indexes:** (batch_id,status); (delete_after); (file_checksum).
- **FK / delete behavior:** `(batch_id) → marks_batches(id)` DELETE RESTRICT, UPDATE RESTRICT; `(requested_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** size_bytes > 0 AND size_bytes <= 5000000; row_count <= 1000; status IN ('Uploaded','Validated','Rejected','Applied','Expired').
- **Contract:** Retain protected metadata/checksum/outcome after temporary file cleanup; academic metadata retention still needs policy. No permanent original-file table or per-cell staging tables. Confirmation revalidates roster/config/draft versions, permission, names, IDs and all supplied rows.

### 39. `audit_events` — Imports and audit

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `actor_id` | BIGINT UNSIGNED | Yes | NULL | Staff actor, NULL only for identified system action |
| `actor_kind` | VARCHAR(10) | No | — | Staff or System |
| `action` | VARCHAR(80) | No | — | Stable operation code |
| `entity_type` | VARCHAR(80) | No | — | Controlled entity vocabulary |
| `entity_id` | BIGINT UNSIGNED | Yes | NULL | Logical target; not a polymorphic enforced FK |
| `correlation_id` | CHAR(36) COLLATE utf8mb4_bin | No | — | Group bulk promotion/import/correction changes |
| `reason` | VARCHAR(1000) | Yes | NULL | Mandatory by operation contract |
| `before_data` | JSON | Yes | NULL | Minimal authorized before values |
| `after_data` | JSON | Yes | NULL | Minimal authorized after values |
| `occurred_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC immutable event time |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** none beyond PK.
- **Additional indexes:** (entity_type,entity_id,occurred_at); (actor_id,occurred_at); (correlation_id).
- **FK / delete behavior:** `(actor_id) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Checks:** actor_kind IN ('Staff','System'); Staff requires actor_id.
- **Contract:** Append-only under application permissions. No password/hash/token/lookup tuple/secret or unnecessary DOB in audit. For current-account identity correction, record minimal changed facts under restricted access. Generic application/security logs are separate files/log service with 90-day retention, not this academic ledger.

### 40. `password_reset_tokens` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `email` | VARCHAR(255) | No | — | Framework PK email key |
| `token` | VARCHAR(255) | No | — | Framework reset-token hash, never plaintext password |
| `created_at` | TIMESTAMP | Yes | NULL | Framework issue timestamp |

- **PK:** (email). **UQ:** none beyond PK.
- **Additional indexes:** none beyond PK/UQ and required FK indexes.
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** common type/nullability and Boolean rules; additional business validation in services.
- **Contract:** Retain starter table, PK(email). Admin-controlled reset remains the approved workflow; do not enable public reset/registration just because this table exists. Expire unused tokens via framework cleanup.

### 41. `sessions` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | VARCHAR(255) COLLATE utf8mb4_bin | No | — | Framework session PK, opaque string |
| `user_id` | BIGINT UNSIGNED | Yes | NULL | NULL for public/guest session |
| `ip_address` | VARCHAR(45) | Yes | NULL | Framework request metadata; minimize/retain per privacy policy |
| `user_agent` | TEXT | Yes | NULL | Framework metadata |
| `payload` | LONGTEXT | No | — | Private server-side session data |
| `last_activity` | INT | No | — | Framework epoch seconds |
| `auth_version` | BIGINT UNSIGNED | Yes | NULL | Proposed authenticated-account revocation epoch |

- **PK:** (id). **UQ:** none beyond PK.
- **Additional indexes:** (user_id); (last_activity).
- **FK / delete behavior:** `(user_id) → users(id)` DELETE CASCADE, UPDATE RESTRICT.
- **Checks:** Authenticated staff sessions require auth_version; guest sessions have NULL.
- **Contract:** Reuse Laravel database-session handler; add version support via middleware/session integration later. Match grant FK collation exactly. Disable/reset deletes user sessions and rotates auth_version/remember token atomically.

### 42. `cache` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `key` | VARCHAR(255) | No | — | Framework PK cache key |
| `value` | MEDIUMTEXT | No | — | Serialized private cache value |
| `expiration` | INT | No | — | Framework epoch seconds |

- **PK:** (key). **UQ:** none beyond PK.
- **Additional indexes:** (expiration).
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** common type/nullability and Boolean rules; additional business validation in services.
- **Contract:** Retain starter unchanged; PK(key). Cache must never become authority for marks, publication or access control.

### 43. `cache_locks` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `key` | VARCHAR(255) | No | — | Framework PK lock key |
| `owner` | VARCHAR(255) | No | — | Framework lock owner |
| `expiration` | INT | No | — | Framework expiry |

- **PK:** (key). **UQ:** none beyond PK.
- **Additional indexes:** none beyond PK/UQ and required FK indexes.
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** common type/nullability and Boolean rules; additional business validation in services.
- **Contract:** Retain starter; PK(key). Essential academic correctness uses MySQL transactions/constraints, not only cache locks.

### 44. `jobs` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Framework PK |
| `queue` | VARCHAR(255) | No | — | Queue name |
| `payload` | LONGTEXT | No | — | Private serialized job payload, avoid unnecessary PII |
| `attempts` | TINYINT UNSIGNED | No | — | Framework attempt count |
| `reserved_at` | INT UNSIGNED | Yes | NULL | Epoch seconds |
| `available_at` | INT UNSIGNED | No | — | Epoch seconds |
| `created_at` | INT UNSIGNED | No | — | Framework epoch seconds |

- **PK:** (id). **UQ:** none beyond PK.
- **Additional indexes:** (queue).
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** common type/nullability and Boolean rules; additional business validation in services.
- **Contract:** Retain starter unchanged; jobs are optional execution support, never independent business-state evidence.

### 45. `job_batches` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | VARCHAR(255) | No | — | Framework PK batch key |
| `name` | VARCHAR(255) | No | — | Batch display name |
| `total_jobs` | INT | No | — | Framework count |
| `pending_jobs` | INT | No | — | Framework count |
| `failed_jobs` | INT | No | — | Framework count |
| `failed_job_ids` | LONGTEXT | No | — | Serialized job IDs |
| `options` | MEDIUMTEXT | Yes | NULL | Framework options |
| `cancelled_at` | INT | Yes | NULL | Framework epoch |
| `created_at` | INT | No | — | Framework epoch |
| `finished_at` | INT | Yes | NULL | Framework epoch |

- **PK:** (id). **UQ:** none beyond PK.
- **Additional indexes:** none beyond PK/UQ and required FK indexes.
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** common type/nullability and Boolean rules; additional business validation in services.
- **Contract:** Retain starter unchanged; not an academic promotion or marks-submission batch.

### 46. `failed_jobs` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Framework PK |
| `uuid` | VARCHAR(255) | No | — | Framework unique job UUID |
| `connection` | TEXT | No | — | Queue connection name |
| `queue` | TEXT | No | — | Queue name |
| `payload` | LONGTEXT | No | — | Sensitive private job payload |
| `exception` | LONGTEXT | No | — | Sanitized private error details |
| `failed_at` | TIMESTAMP | No | CURRENT_TIMESTAMP | Framework failure timestamp |

- **PK:** (id). **UQ:** (uuid).
- **Additional indexes:** none beyond PK/UQ and required FK indexes.
- **FK / delete behavior:** none; archive referenced masters/business records, use framework cleanup for ephemeral infrastructure.
- **Checks:** common type/nullability and Boolean rules; additional business validation in services.
- **Contract:** Retain starter unchanged. Failed-job pruning and metadata redaction must align with 90-day security/application log policy; no credential/secret leakage in payloads.


## 6. Relationships, cardinality and normalization

Each FK identifies exactly one existing parent when non-NULL. A parent generally
has 0..many children unless a UQ narrows it. Optionality is explicit in the dictionary:
teachers.user_id, cohorts.section_id, draft roll references, optional choice evidence,
review fields, current submission/publication pointers and ephemeral guest sessions.

- One school profile; many Admin accounts. A Teacher account has exactly one profile
  when activated; a profile has zero or one account during provisioning. An Admin
  has no teacher profile. Alias flags/UQs allow one username and at most one email,
  including the same value on the same user without ambiguity.
- A session offers many classes, and each reusable class appears in many sessions.
  A class offering has one or more cohorts when operational, zero while Draft setup;
  a cohort has zero or one section master. Cohorts and curriculum offerings share
  one class offering. Global subject masters recur via many subject offerings.
- A student has many historical enrollment segments, at most one Active per session.
  A transfer creates another segment, not another student. Roll reservations belong
  to student + cohort and may be referenced by multiple historical segments.
  Optional selections belong to a segment; exam applicability is a separate frozen
  roster record, so changing enrollment does not retrospectively change an exam.
- Assignment is a temporal teacher × cohort × offered-subject relationship.
  There is at most one Active responsible teacher for that scope, not one per teacher.
- One session exam has many exam_classes; each exam_class references exactly one
  session/class offering and policy revision. Each configured subject belongs to
  that class. A participant references one historical enrollment/cohort in the class;
  symbols have many historical allocations but at most one current allocation.
- Participant-subject is the explicit join between roster and configured subject.
  The default compulsory/selected-optional applicability must be validated before
  confirmation. Excluded students/subjects never silently receive marks.
- A marks batch is one exam subject + cohort (hence exam/class/section/subject).
  One applicable participant-subject has one current draft entry and many immutable
  submitted values across submission versions. Each submission belongs to one batch;
  its copied values are the complete applicable roster at that revision.
- A class has many result_runs; each Complete run has exactly the included expected
  participant set and applicable subject results. A run has zero or one publication
  event; class current pointer chooses zero or one authoritative publication.
  Previous publication/events/ranks remain immutable and private.
- A public lookup index row identifies one current student result and key version.
  A session may have many short-lived per-result grants; every download rechecks the
  grant AND the live current-publication/identity epochs.

Operational facts are normalized. Repeated class/session/subject scope IDs exist
only to support composite FKs and are never independently chosen fields.
The alias registry is an enforced login namespace, not a second profile source.
Mutable marks and immutable submitted_marks serve different purposes.
Policy, roster, identity, school/logo, configuration and result snapshots are
intentional historical evidence, not competing editable masters. Retain referenced
private asset versions so old publications do not depend on overwritten logos/photos.
Aggregate reports and exports are query/view outputs; ranking is stored on the
immutable student result, avoiding a redundant merit-list table.

### Domain ERDs

Only actual FK relationships are drawn; service-only role, interval and readiness
rules are described separately. `o|` = optional one; `o{` = zero/many.

```mermaid
erDiagram
    users ||--o{ login_identifiers : claims
    users o|--o| teachers : staff_account
    users o|--o{ audit_events : actor
    academic_sessions ||--o{ class_offerings : offers
    classes ||--o{ class_offerings : reused
    class_offerings ||--o{ cohorts : groups
    sections o|--o{ cohorts : optional_section
    class_offerings ||--o{ subject_offerings : curriculum
    subjects ||--o{ subject_offerings : reused
    students ||--o{ enrollments : history
    cohorts ||--o{ enrollments : placement
    students ||--o{ roll_allocations : reserves
    cohorts ||--o{ roll_allocations : scopes
    roll_allocations o|--o{ enrollments : roll
    enrollments ||--o{ enrollment_subject_choices : selects
    subject_offerings ||--o{ enrollment_subject_choices : optional
    teachers ||--o{ teacher_assignments : responsibility
    cohorts ||--o{ teacher_assignments : scoped
    subject_offerings ||--o{ teacher_assignments : teaches
```

```mermaid
erDiagram
    academic_sessions ||--o{ examinations : contains
    exam_types ||--o{ examinations : categorizes
    examinations ||--o{ exam_classes : includes
    class_offerings ||--o{ exam_classes : matches
    exam_classes ||--o{ exam_subjects : configures
    subject_offerings ||--o{ exam_subjects : scoped
    exam_subjects ||--o| exam_schedules : slot
    exam_classes ||--o{ exam_participants : roster
    enrollments ||--o{ exam_participants : historic
    exam_participants ||--o{ participant_symbols : allocations
    exam_participants ||--o{ participant_subjects : applicability
    exam_subjects ||--o{ participant_subjects : required
    enrollment_subject_choices o|--o{ participant_subjects : evidence
```

```mermaid
erDiagram
    exam_subjects ||--o{ marks_batches : sections
    cohorts ||--o{ marks_batches : scopes
    marks_batches ||--o{ marks_entries : drafts
    participant_subjects ||--o| marks_entries : current
    marks_batches ||--o{ marks_submissions : versions
    marks_submissions ||--o{ submitted_marks : immutable
    marks_entries ||--o{ submitted_marks : copied
    teacher_assignments o|--o{ marks_entries : original_assignment
    users ||--o{ marks_entries : original_author
    marks_batches ||--o{ marks_imports : draft_import
```

```mermaid
erDiagram
    grading_policies ||--o{ grading_bands : bands
    grading_policies ||--o{ exam_classes : pinned
    exam_classes ||--o{ result_runs : processes
    grading_policies ||--o{ result_runs : policy
    result_runs ||--o{ student_results : cohort
    exam_participants ||--o{ student_results : history
    student_results ||--o{ subject_results : outcomes
    participant_subjects ||--o{ subject_results : applies
    submitted_marks ||--o{ subject_results : verified_source
    result_runs ||--o| publications : publishes
    publications o|--o| exam_classes : current_pointer
    publications ||--o{ result_lookup_keys : current_index
    student_results ||--o{ result_lookup_keys : matches
    publications ||--o{ result_access_grants : grants
    student_results ||--o{ result_access_grants : restricted
    sessions ||--o{ result_access_grants : binds
    users o|--o{ sessions : authenticates
```

No persisted algorithm hash-table buckets, report cache, backup vault or import-cell
tables are implied. identifier_sequences and school_profile are singleton/scoped
control records; Laravel cache/jobs/reset-token tables retain framework lifecycles.

## 7. Approved grading contract and exact values

The initial scale is **owner-approved configurable policy**, not verified regulatory
compliance. Populate it only in a later approved implementation/seed task.

| Inclusive lower % | Upper % | Upper inclusive? | Grade | Grade point |
| --- | --- | --- | --- | --- |
| 0 | 35 | No | NG | NULL |
| 35 | 40 | No | D | 1.60 |
| 40 | 50 | No | C | 2.00 |
| 50 | 60 | No | C+ | 2.40 |
| 60 | 70 | No | B | 2.80 |
| 70 | 80 | No | B+ | 3.20 |
| 80 | 90 | No | A | 3.60 |
| 90 | 100 | Yes | A+ | 4.00 |

Input marks have at most two decimal places. Maximums/pass values and credit hours
are exact fixed decimals; no FLOAT/DOUBLE columns. Raw percentage is represented
by obtained_total / applicable_max_total, and raw GPA by weighted_grade_sum /
credit_sum. Preserve these numerators/denominators and each subject grade/weight.
Use exact decimal/rational arithmetic with sufficient range and comparison rules
in the future service: do not truncate to a stored "raw" decimal then claim it is
unrounded. Compare exact ratios (including percentage then GPA for rank) before
HALF_UP display rounding to two decimals. Subtotals/weights must fit proposed types;
overflow fails validation rather than wrapping.

Every applicable component must satisfy its pass threshold. A high total cannot
cancel a failed/absent required component. A band can also classify an otherwise
component-passing low percentage as NG. Recommended precedence is NG-dominant:
component failure/required absence OR an NG percentage band yields NG with NULL
grade point; store threshold_band_id separately from final grade_code. This preserves
both evidence and final outcome. **A04 requires owner confirmation** of this conflict
resolution before activating a policy, rather than silently changing component pass
marks to 35% or ignoring configured thresholds.

No final GPA when any applicable subject is NG. Complete verified NG can publish,
while missing required marks cannot. A05 resolves optional-subject interpretation,
absence's numeric aggregate contribution and any NG display subtleties. Do not
convert absence/missing input into a numeric zero record just to compute totals.

## 8. Lifecycles, revision and publication contracts

### Separate state domains

- Examination: **Draft → Scheduled → In Progress → Marks Entry → Processing →
  Completed → Archived** is the normal proposed path using the approved vocabulary.
  D05 does not approve every reverse/skip transition; exact transition exceptions
  remain A07. No "Published" value is put on examination.status.
- Batch: Pending → Draft → Submitted → Verified, or Submitted → Returned → Draft
  → a **new submission version**. Partial drafts are legal; applicable components
  are complete or explicitly absent before submission. Submitted/Verified values
  are locked. Admin exceptional correction requires audit/reason and controlled
  reopening; never overwrite submitted_marks or original authors.
- Submission history: Submitted → Returned/Verified once, with review actor/time
  and nonblank reason on Returned. Only a batch's current Verified submission feeds
  result processing. "Verified marks" does not mean "verified processed results."
- Result run: Running → Complete/Failed. Only Complete, source-current, separately
  verified, rank-ready class runs can be published. Preserve failed attempts and
  audit safe errors; no public intermediate state.
- Publication: a new immutable publications row plus an atomic current pointer.
  Replaced/Withdrawn are derived from the pointer and audit events, not result edits.
  Review may approve complete NG, but never incomplete/invalid records or a partial
  comparable cohort. Source changes do not silently withdraw the previous publication.
- Status vocabularies for enrollment/employment/assignment/import are physical-design
  proposals subordinate to D01–D10, not invented academic powers; A10 approves them.

### Processing and correction sequence

1. Lock exam/exam_class and affected batches in deterministic ID order. Verify
   included participants, all required applicability and current Verified submissions.
   Snapshot source/roster/config/policy/identity/school revisions and actual input IDs.
2. Use unique source revision + policy revision + calculation version for idempotency;
   a caller request_key prevents duplicate requests. Allocate run_no under the
   exam_class lock. Compute deterministic results and actual Merge Sort in the later
   backend phase; ties are shared competition ranks, ID only orders equal display rows.
3. Store all expected student/subject rows with exact inputs, snapshots, ranks and
   eligibility. A class run is Complete/rank_ready only when every required cohort
   is complete and its members academically comparable. NG is complete but ineligible.
   Do not assign a manual rank or merge non-comparable curricula.
4. A separate admin result verification records exact source revision. Any relevant
   marks/roster/config/identity/school/policy change bumps the affected class source
   revision and makes old unpublished verification stale by comparison.
5. Admin publication locks exam_class again, rechecks readiness/revisions and inserts
   one publication row; switches current_publication_id; rebuilds current HMAC index;
   increments grant_epoch; and audits in **one transaction for the entire class**.
   Reject partial rows, stale sources and unverified marks/results. Repeating the
   same publication request returns the already published run, not another event.
6. After approved correction, reprocess the affected class/ranking into a new run.
   Until replacement succeeds, previous current publication and its snapshots stay
   authoritative. Replacement changes pointer/index/epoch atomically. Explicit
   withdrawal sets pointer NULL, removes current index entries and bumps epoch with
   mandatory admin reason. Old publications/results/ranks are retained, not public.
7. Online result, own rank, PDF and published-report/XLSX export obtain the same
   publication/run ID; do not re-read mutable drafts, current profile text or policies.
   Admin full merit lists are protected; students receive only their own result/rank.

## 9. Identifier allocation and concurrency

- Student: `ST000001`…`ST999999`; teacher: `TCH0001`…`TCH9999`.
  Names/emails never serve as permanent academic identity. Archive rather than
  reuse codes; exhaustion fails closed pending an approved format expansion.
- Exams: normalized code globally unique; normalized name unique within session.
  Code generation format is not specified by D03; admin-supplied unique code is
  proposed, not a fabricated automatic exam-code sequence.
- Automatic symbol: four-digit approved BS year + six-digit **annual global**
  sequence across all exams; not a separate counter per exam. Preserve zeros as
  strings. Manual symbols use the same global registry/duplicate checks. A03 fixes
  which BS year is used and manual normalization/retirement rules.
- Rolls: manual string or automatic positive numeric string proposed in A03.
  Scope is cohort, which already binds session/class/(optional)section. An existing
  reservation can be referenced again by its same student; no unapproved reassignment
  to another student. Historical enrollment segments retain reservation evidence.
- Lock/create sequence row safely under unique(kind,scope_key); read next_number
  with a row lock, advance and insert target reservation **in the same transaction**.
  Skip existing manual values under bounded retry/uniqueness checks; never use an
  unlocked MAX+1, reset a counter or overwrite a duplicate. Concurrent requests and
  deadlocks use deterministic lock order and bounded whole-transaction retries.
- Enrollment transfer locks affected student/session and cohort scopes, ends old
  Active row and inserts new Active segment atomically. Generated Active uniqueness
  prevents concurrent double activation; keep old class/section/optional records.
  Promotion requires admin confirmation and records source/target/correlation IDs.
  Bulk action transaction/partial-failure policy is A07, not silently selected.
- Assignment changes lock subject offering/cohort, validate all overlapping effective
  intervals, close former Active assignment, activate new and audit reason atomically.
  Do not invalidate original marks author simply because responsibility changed.
- Serialize alias changes and last-active-admin operations on school_profile row 1.
  Recount active Admins under lock before disabling/demoting; never disable the last
  active administrator. Role changes are not a multi-role feature; A07 governs whether
  account role replacement is allowed at all.
- Authentication disable/reset increments auth_version, deletes existing staff
  sessions and rotates remember credentials; every protected request checks current
  role/status/version. Provision/reset uses established Laravel hashing and a
  temporary password never stored or logged in plaintext; first-login change is mandatory.

## 10. HMAC lookup, rotation and access grants

Use the standard platform/library HMAC-SHA256 with a **separate server-side secret**,
not a password hash, app key reuse, home-grown primitive or a claim of O(1) database
retrieval. Only key_version identifiers/digests are in result_lookup_keys; secrets
and permitted key-ring states live in protected server configuration/secret storage.

Canonical input contract proposed for A01: domain/version tag plus length-framed
stable examination identity, canonical symbol string and canonical AD DOB
(`YYYY-MM-DD`). The selected exam resolves to its stable internal ID, avoiding
mutable spelling. Framing prevents concatenation ambiguity. Preserve leading zeros;
never look up symbol and DOB independently, echo them in errors or log the tuple.
Index key_version + BINARY(32) digest using MySQL's B-tree. It is application HMAC
indexing with normal database lookup costs, not a custom hash-table demonstration.

Rate-limit and validate before lookup. A hit only selects a candidate: recheck exact
selected exam/current publication, included participant, result/student association,
identity revision and eligibility. No arbitrary first row on an ambiguous association.
A09 chooses current versus historical DOB behavior after identity correction.

Rotation: introduce a new server key version; build new-version rows for all current
publications under revision checks while the old key remains available. Current
lookups can try the small explicit active/retiring key set. Activate the new version
only after coverage/current-pointer verification; switch new writes, retire old
reads, then prune old derived rows and destroy/retire old secrets per operational
plan. During replacement/withdrawal update all currently accepted key-version rows
atomically. Never expose staging/old publication rows, store raw secrets in SQL or
continue serving a stale index as authorization. Key rotation is distinct from
publication replacement and does not itself change academic snapshots.

Issue a cryptographically random session-bound result grant (standard Laravel/PHP
facilities); store only token digest, session/result/publication IDs, student identity
revision, class grant_epoch and 15-minute expiry. Token/IDs are not public predictable
document URLs. On every display/PDF fetch, verify token and session, expiry/revocation,
current pointer, included result, identity epoch and grant_epoch. Withdrawal,
replacement or relevant identity correction invalidates access immediately via these
checks; mark revoked rows opportunistically/with cleanup. Delete expired grants within
24 hours. A disabled staff session must not retain access through stored session data.

All result/PDF handlers remain server-authorized even when reached by a direct URL.
Student public grants are per-result only; admin/teacher staff permissions are not
inferred from possessing a public symbol/DOB. No public student registration.

## 11. XLSX and other export contracts

Future template contains prefilled permanent Student ID/name, blank marks/absence
inputs for applicable components, template version and scope/roster/config/draft
revisions. Reject .xls, formulas (including cached formula cells), macros, external
links, malformed/unsafe/oversized workbooks and invalid metadata. Inspect archive
structure/expansion limits with a reviewed compatible XLSX library; do not trust the
filename, client preview or cell display type.

Match IDs to the exact authorized roster; names are a **validation check**, never
the matching key. Reject duplicate/unknown/out-of-scope IDs and name mismatches
instead of silently accepting frontend fixture behavior. Parse strings/decimals
without losing leading zeros; reject negative/excess-precision/over-maximum marks.
Blank cells preserve existing draft components; explicit zero writes zero. Missing
roster rows are warnings, not whole-import failure. Absence may clear marks only by
the explicit approved absence operation; contradictory absent + supplied mark is
rejected. Clearing a stored numeric mark via a blank cell is NOT approved; see A08.

Preview reports row errors/warnings and changed values privately. At confirmation,
lock target batch/entries and revalidate permission, ownership, every supplied row,
identity/roster/config/draft revisions and current state. If any supplied row is
invalid, apply **nothing**. Valid partial imports update supplied draft fields only,
record per-mark audit history and metadata/outcome, increment revisions once per
atomic change and never submit. Repeated confirmation uses request_key; repeated
file content cannot create duplicate logical marks. Submitted/Verified reject import.

Keep original/preview artifacts private and remove them within 24h; keep only
protected metadata/checksum/outcome/audit under the academic retention policy.
Export marks, students, results, merit and academic summaries from authorized queries.
Published exports pin publication ID; label non-published outputs clearly. No permanent
export-file table is needed; long-running jobs may use existing Laravel infrastructure.
No library is installed or selected in this design task.

## 12. Operations, retention and security mapping

- Set application local interpretation to Asia/Kathmandu, store timestamps/DB session
  UTC and AD DATE values. Backup/restore must retain timezone/collation/SQL-mode settings.
- Use HTTPS, debug off, protected environment secrets, least-privilege MySQL users,
  CSRF/session protections, escaped output, parameterized Eloquent/query-builder SQL
  and private file delivery. Never rely on a disabled button for authorization.
- Security/application logs start at 90-day retention; audit_events and immutable
  academic records are **not** automatically deleted after 90 days. Exact academic
  privacy/retention policy remains A09. Retain only essential PII and redact credentials.
- Scheduled cleanup must delete Excel artifacts and expired grants within 24h even
  after errors/retries; monitor failures. Framework cache/session/token/job pruning
  is separate from academic history.
- Daily encrypted backups, 30-day retention, off-site copies and extra checkpoints
  before major migrations/publication. Use established backup/encryption facilities;
  no custom cryptography and no backup secrets in SQL. Monthly restore drills verify
  initial RPO 24h/RTO 4h, which are targets until actually measured. Backups include
  consistent private historical assets. Recovery procedures are operational deliverables,
  not a new backup database table.
- Separate development/test/production databases. Only synthetic test data. Test all
  generated conditional UQs, composite FKs, CHECKs, locking and concurrency against
  the actual MySQL version; SQLite passing is insufficient.
- Proposed indexes target login, enrollment/assignment scope, roster, batches,
  revision/publication, HMAC and expiry queries. EXPLAIN/realistic load tests in a later
  approved phase determine additions; no unmeasured performance claims.

## 13. Migration dependency order and starter reuse

No migrations are implemented or run here. Existing three starter files declare
eight tables; applied/live state is unknown and must not be assumed empty.

1. Verify MySQL features, backups, test isolation, existing applied migrations and
   data compatibility in a separately authorized phase. Reuse/extend users, sessions
   and password_reset_tokens; retain cache/cache_locks/jobs/job_batches/failed_jobs.
   Do NOT recreate existing tables or reset real data.
2. Create school_profile, user extensions/login_identifiers, teachers/students,
   identifier_sequences and audit_events; roles/aliases need validated backfills
   before making required fields NOT NULL. Do not adopt the generic factory/demo
   seed as staff provisioning. Reuse User's hashed cast/hidden credentials, not its
   current lack of roles/username relationships.
3. Create academic_sessions/classes/sections/subjects masters, class_offerings/cohorts/
   subject_offerings, roll_allocations, enrollments, choices and teacher_assignments.
   Do not recreate the Laravel sessions infrastructure table.
4. Create grading_policies/bands and exam_types/examinations; exam_classes initially
   without current-publication FK; then exam_subjects, schedules, participants,
   symbols and participant_subjects. Self-reference FKs can be added after creation.
5. Create marks_batches without current-submission FK, entries, submissions and
   submitted_marks; add its composite current-submission FK once both tables exist.
6. Create result_runs, student_results, subject_results and publications; add the
   composite exam_classes.current_publication_id FK. Add lookup keys, grants and
   marks_imports after parent/infrastructure tables exist.
7. Backfill/validate approved canonical values and source links, then enforce UQs/
   CHECKs/not-null gates. Reverse dependency order for reviewed rollback; never
   cascade-delete academic history as a rollback shortcut. Future factories remain
   synthetic. No unapproved dependency or destructive migration is implied.

## 14. Preliminary integrity matrix for B01.3

| Invariant | Database mechanism | Locked application / review requirement |
| --- | --- | --- |
| Single school / one Active session | school PK=1 CHECK; session nullable active_guard UQ | Serialize active-session switch; preserve history. |
| Sectionless identity | cohort UQ(offering, COALESCE(section,0)) via STORED key | Positive master IDs only; A02 mixed-mode rule. |
| One Active enrollment/student/session | UQ(session, active_student_id) | Close/open temporal segment atomically; interval/lineage validation. |
| One Active responsible teacher | UQ(cohort, offered subject, active_guard) | Effective overlap/status/time checks, reassignment reason, retain authors. |
| Cross-session/class alignment | Explicit composite FKs/UQ target keys in dictionary | Role, participation eligibility and effective-time checks are not FKs. |
| Global immutable student/teacher IDs | Unique display-code columns; locked sequences | Never recycle; format/exhaustion; no MAX+1. |
| Rolls / global symbols | Scope roll reservation UQ; global symbol UQ and per-participant current guard | Manual conflicts, frozen-roster confirmation, pre-publication correction/audit. |
| Login ambiguity / last Admin | Shared unique alias namespace; users single role | Atomic alias sync, role/profile checks, global last-admin lock/session revocation. |
| Optional applicability | Unique participant/subject; aligned curriculum FKs | Confirm compulsory/selected-optional set, A05 NG policy. |
| Marks valid and unique | Unique participant_subject draft; DECIMAL/nonnegative/absence CHECKs | Reject >2-place values; parent maxima, required components and authorized state. |
| Submission completeness/history | Batch/version UQs and immutable relational snapshot | All applicable rows required; return reason; no overwriting Submitted/Verified. |
| Policy / grading bands | Unique family/version and band keys; range CHECKs | Coverage/overlap lock, owner A04/A05, immutable activated revisions. |
| Exact rank eligibility/ties | Rank stored only in run result; eligible-status CHECK | Exact ratios, actual Merge Sort later, competition rank, comparable/complete cohorts. |
| Idempotent class results | Unique class/source/policy/calculation + request key | Only current Verified submissions; full input manifest; transaction rollback. |
| Publication correctness | Unique run publication; same-class composite current pointer | Complete class/readiness/review/source checks; old current until atomic replacement. |
| Public lookup/grant scope | Digest UQs, result/session FKs, expiry indexes | Mandatory authoritative rechecks, generic errors, throttling, epoch/identity invalidation. |
| Atomic import / stale data | Request UQ; batch FK; version/file/row metadata | Revalidate supplied rows, blank-preserve, partial-roster warnings, all-or-nothing drafts. |
| History / confidentiality | Restrictive academic FKs; snapshots, protected audit | No normal deletes, admin reasons, private assets, A09 retention and restore tests. |

## 15. Remaining approval / technical decisions

These do not reopen D01–D10. They distinguish unspecified details from approved rules.
Recommendations are proposals; record owner decisions before dependent migrations/services.

| ID | Material ambiguity / recommended resolution |
| --- | --- |
| A01 Canonicalization | Approve Unicode/whitespace/case/accent handling for usernames, email, exam names/codes, subject codes and manual identifiers; clarify whether teacher contact email must equal its registered login email. Recommend NFC + explicit case folding, binary canonical storage, no stripping leading zeros; one shared login namespace even for username-as-email. Define canonical HMAC exam/symbol/DOB framing/version before indexing. |
| A02 Sectionless structure | Support NULL section through a real cohort row. Recommend one offering either sectionless or sectioned at a time, not both; owner must approve mixed-mode behavior and conversion/history. |
| A03 Numbering details | Which BS year drives the annual symbol sequence (calendar date versus configured exam year)? Recommend explicit confirmed exam.symbol_bs_year with global annual counter. Approve manual symbol alphabet/length/canonicalization, automatic-roll start/gap policy, historical roll reassignment, retirement of corrected symbols and roll requirement at roster finalization. The reservation design conservatively does not reassign retired identifiers to others; permanent student/teacher reuse is already forbidden. |
| A04 Pass versus band | A component can fail despite an A+ total, or all components pass at a below-35 NG total if configured pass marks are lower. Recommend NG dominates both cases and NULL grade point; do not force configurable pass marks to match grade thresholds. Confirm before policy activation. |
| A05 Optional/absence arithmetic | Confirm whether every selected optional is required for overall Pass; GPA is already prohibited when ANY applicable subject is NG. Specify numerator treatment for absent components (recommended explicit zero aggregate contribution, while retaining absence flags) and whether numeric percentage displays on every complete NG. These arithmetic choices are not inferred from blank fields or fixtures. |
| A06 Comparable cohorts | Define academic equivalence for differing optional subjects/weights/maxima/policies. Recommend a deterministic approved curriculum/policy signature in merit_cohort, not a freely editable rank group. Ranking remains within session/exam/class, never across unrelated classes. |
| A07 Exceptions/lifecycle | Approve reverse/skip exam states, exceptional admin reopen of Verified marks, whether staff role replacement is allowed, first-admin secure bootstrap/temporary-password expiry, and bulk-promotion atomic/partial-failure/retry contract. Normal paths/reasons/locks above do not authorize extra powers. |
| A08 Technical bounds / XLSX cells | Verify actual MySQL version/CHECK/generated-column/FK support and collation before migration; approve proposed VARCHAR/DECIMAL capacities and strict mode. Interpret 5 MB as 5,000,000 bytes unless owner chooses MiB. Define explicit clearing/absence cell representation, filename/name normalization and template identity-correction invalidation. Blank cells MUST preserve existing values. Review XLSX library later. |
| A09 Identity / retention | Recommend public lookup uses current canonical corrected DOB and bumps identity_revision/rekeys all current indexes, while historical marksheet snapshot remains immutable. Confirm school policy for that difference, relevant correction scope and academic/audit/metadata/private-asset retention. Expired grants/Excel <=24h, logs 90 days and backup policy are already approved. |
| A10 Field/operation details | Approve gender/employment/enrollment vocabulary, session overlap validation, schedule interval granularity (one per class/subject proposed) and how Repeat/Reentry map to session changes. Confirm no physical duration/format rule is inferred from sample dates or names. |
| A11 Academic algorithm evidence | D07 explicitly requires later Merge Sort; D10 explicitly chooses HMAC-indexed lookup with normal B-tree costs. Old drafts propose a custom bounded hash table and Binary Search, while AGENTS/proposal name Result Processing as the third algorithm. Confirm academic evidence expectations/third algorithm; do not claim this HMAC index is an O(1) hash table or add algorithm-storage tables merely for a report. |

## 16. Proposed database and integration tests for B01.5

No database tests were executed here. Plan tests on a verified disposable **MySQL**
database, never a development/production target:

- Generated uniqueness: two Active sessions; simultaneous student/session activation;
  duplicate sectionless cohorts/rolls/batches; duplicate active assignments across
  teachers; nullable optional-email uniqueness; concurrent shared-alias collisions.
- Composite FK negatives: wrong session/class offering, enrollment/cohort, optional
  choice, exam subject, participant, marks batch/submitted source and current publication.
  Foreign keys alone cannot prove roles/effective time, so test those services too.
- Number allocation: parallel manual/auto collisions, annual scope across exams,
  rollback/retry/idempotency, zero-prefix preservation, exhaustion and correction
  history. Test last-admin double-disable and disabled-session/remember revocation.
- Enrollment: transfer rollback, historical exam/roll freeze, confirmed individual/
  bulk promotion/repeat/graduation/withdrawal, concurrent enrollment and old authorship.
- Applicability/schedule: compulsory/selected optional/excluded subjects, roster
  confirmation before symbols, controlled roster corrections, cross-exam participant
  overlap and timezone-boundary dates.
- Marks/import: zero/missing/component absence, theory-only/practical-only/combined,
  -1/max/max+0.01/>2-place precision; failed-component/high-total and low-band conflicts;
  returned reasons, Submitted/Verified locks, stale revision and scoped authorization.
  XLSX duplicate/unknown/out-of-scope/name mismatch, formulas/macros/external links/
  oversized/expanded archives, partial-row warnings, blank-preserve/zero semantics,
  atomic rollback, repeated apply and <=24h private-file cleanup.
- Grading/results: every approved boundary with unrounded classification and HALF_UP
  display; unequal/equal credit weights, NG/absence/no-GPA, missing publication block;
  idempotent source/policy/calculation revisions and immutable historical inputs.
  Validate exact ranking ratios, ties 1,2,2,4,5, Student ID display ordering, invalid/
  incomplete/NG exclusion and non-comparable cohort separation.
- Publication: marks versus result verification, stale review, incomplete cohorts,
  same-class pointer, atomic class replacement/withdrawal, no silent old-result edits,
  previous-authoritative behavior during failed reprocessing, shared PDF/report revision.
- Public access: correct/generic-failure exam/symbol/DOB, no partial credential oracle,
  throttling, dual-key rotation coverage, session binding, 15-minute expiry, epoch/
  identity invalidation, direct PDF denial and no superseded/unpublished disclosure.
- Retention/operations: protected audit redaction/access, 24h cleanup, 90-day logs,
  restrictive academic deletes, isolated environments, backup checkpoints and measured
  monthly restore against RPO/RTO. Confirm query plans with bounded representative data.

## 17. Documentation verification and stop boundary

Checks performed for this document: all 46 table definitions (502 columns, 82 FKs) have explicit columns,
types/nullability/defaults/PKs; listed indexes and FK columns resolve; every referenced
composite target is an explicit PK/UQ; FK types/collations agree; domain totals,
D01–D10 traceability, Mermaid identifiers and local document references were checked.
UTF-8 and staged `git diff --check` must pass before commit. These are structural
documentation checks, **not** executable MySQL/DDL or migration validation.

No database connections/tests/writes, migrations, models, controllers, services,
seeders, dependencies, frontend changes, browser automation, screenshots or visual
checks. Proposals need B01.3 review and unresolved owner decisions before implementation.
**Stop after B01.2; B01.3 is not started.**
