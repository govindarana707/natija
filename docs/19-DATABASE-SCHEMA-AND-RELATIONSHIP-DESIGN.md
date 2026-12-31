# B01.2 — Final Approved Database Schema and Relationship Design

**Status:** Historical B01.2 baseline. The [DS10 dictionary and relationships](DS10-DATABASE-DICTIONARY.md) describe the implemented schema.
**Authority:** owner approval of D01–D10 and A01–A11 plus the latest finalization clarifications.
**Source baseline:** `ba73f68`; frontend tag `v0.1.0-frontend` stays unchanged.
Physical constraints/transactions are elaborated in the separately committed B01.3 document
`20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md`. The original B01.2 task implemented no migrations/models/services.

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

## B01.5 implementation/evidence alignment

The no-implementation/no-write statements in this document describe its original
B01.2 authoring boundary, not the current repository. B01.4.1-B01.4.6 implemented
the approved 45 tables and 499 columns. B01.5 verifies that implementation in owned
isolated MySQL only; see [database completion](21-DATABASE-FOUNDATION-COMPLETION.md).
No development migration or service implementation is implied by this evidence.

The retained starter failed_jobs UUID UQ and ten same-row dictionary couplings are
aligned explicitly in document 20. They change neither table/column inventory nor
approved academic policy. Operational/TX/business-policy gates below remain open.

## B02.2 approved temporary-password amendment

Owner approval adds nullable UTC `users.temporary_password_expires_at` and its same-row CHECK.
Current inventory is **45 tables / 500 columns / 125 CHECKs**; PK/UQ/FK counts are unchanged.
B01.5's 499-column/124-CHECK figures remain historical evidence. Issue/reset expiry is exactly
24 hours after issuance; expiry at or before now, or NULL on a temporary account, fails closed.
Permanent passwords require NULL expiry. No automatic account/expiry backfill is authorized.

## B03 approved Teacher student-data contract

Owner approval at B03 foundation reconciliation permits only an authorized assigned
roster projection: permanent Student ID, full name, roll number, class and section.
A symbol number is allowed only within an authorized examination context. Subject
applicability and marks information are limited to the assigned scope.

Teacher student-data responses must exclude DOB, address, guardian details, personal
phone, email and private photo paths. No unrestricted student search, historical
enrollment browsing or student identity/enrollment mutations are permitted. Apply
the same row scope and field restrictions to Excel, including hidden columns/sheets;
revalidate permissions server-side on every request. Do not turn a roster permission
into general Student/Enrollment master access or a cross-subject marks grant.

Use the approved roster/applicability rules for the functional context; confirmed exam
participation is not replaced by current enrollment after a transfer. Student-field
restrictions do not change approved Admin rights or a Teacher's own official profile
rights. Public result/PDF grants remain separate contracts. This is requirements
approval only: implementation stays fail-closed until scoped roster endpoints/exports
are authorized and tested. See [closure and module exit plan](33-B03-FOUNDATION-CLOSURE-AND-B04-PLAN.md).
No schema, dictionary column, constraint or algorithm requirement changes.

## 1. Scope and source-of-truth hierarchy

Latest explicit owner clarifications → approved D01–D10/A01–A11 → applicable AGENTS.md
→ [F16 handoff](17-FRONTEND-FREEZE-BACKEND-HANDOFF.md) → [B01.1 review](18-DATABASE-REQUIREMENTS-REVIEW.md)
→ earlier draft documents/fixtures. The former open decisions are no longer treated
as blanket blockers. This file supersedes conflicting sectionless, numbering,
grading, import and algorithm assumptions in older planning drafts and mock data.

Single school, Laravel/MySQL/InnoDB/utf8mb4, reusable academic masters, normalized
operational records and justified immutable history. No tenancy/ERP, supplementary
exam, admit-card, invigilator, room-management, algorithm-storage or generic workflow
tables. Optional schedule location is text, not a room-management module.

**45 tables = 37 new + 8 reused Laravel starter tables.** The former login_identifiers
table is removed: canonical ASCII usernames cannot contain @, while valid registered
emails must contain @. Login can unambiguously select a single namespace and use
separate unique username/email indexes. No cross-column alias registry is needed.
Redundant username/email/subject/exam-code normalization copies and schedule date
are also removed; store canonical identifiers once, preserve display/normalized
exam or master names only where display spelling differs.

## 2. Consolidated approved decisions

| Decision | Final mapping / contract |
| --- | --- |
| D01 | Singleton school_profile. One Active academic_sessions row through nullable generated UQ. Reusable classes/sections with session/class and subject offerings. Explicit sectionless cohorts. A class offering cannot simultaneously have Active sectioned and sectionless cohorts; conditional mode FK enforces it. BS session labels; AD DATE data. Historical cohorts survive controlled conversion. |
| D02 | Permanent globally unique students, separate temporal enrollment segments and one Active student/session. Admin-confirmed individual/bulk promotion, repeat, graduation, withdrawal and transfers preserve predecessor/history. Official registration fields and snapshots are explicit. Identity corrections are admin-only/audited; no normal academic hard delete. Master student status is Active/Archived; academic outcomes belong to enrollments, not a duplicated student lifecycle. |
| D03 | BIGINT internal keys distinct from ST######, TCH#### and EXM###### display codes. All permanent sequences are global/forward-only. Rolls are canonical numeric strings 1–9999, scope session/class/(optional)section, manual/automatic forward-only allocation and no reassignment of retired rolls to another student. Symbol registry is globally unique per participation; automatic YYYY###### uses confirmed BS exam year and global annual sequence; manual symbols are uppercase ASCII [A-Z0-9-], 1–30 chars. Lock BS year after first symbol allocation, even manual. Permanently retire corrected symbols. One participation per examination + permanent student, despite transfers. No MAX+1 or permanent-code reuse. XLSX matches Student ID; public lookup uses exam/symbol/current corrected DOB. |
| D04 | Only one Admin or Teacher role per staff account; no student/public/multi-role registration. Multiple Admins; admin provisioning/reset, one account max per teacher, temporary hashed password with mandatory first change, session revocation on disabling and last-active-admin protection. Username is canonical lowercase printable ASCII, 3–50, no spaces/control/@; optional registered email canonicalized/unique and containing @. Separate teacher profile remains official/read-only. One Active responsible teacher per cohort/subject with effective dates/reason/history. Reassignment never changes original marks authors. Authorization is server role + assignment, not UI state. |
| D05 | Admin exam types; one exam may include multiple classes. EXM code global; normalized name unique within session. Class-wise component configurations, full marks derived, no configuration changes after marking except controlled audited correction. Compulsory/optional offerings, per-enrollment choices, explicit roster/applicability, reasoned inclusion/exclusion and admin roster confirmation before symbols. Freeze roster despite transfers. One class/subject schedule interval inside exam dates, optional location, no participant overlap across exams. Seven exam lifecycle states remain separate from submissions/publication. |
| D06 | DECIMAL inputs with <=2 decimal places; reject negative/out-of-range values, retain zero/missing/component absence distinctly. Versioned configurable policy and approved initial eight-band scale, not regulatory certification. Every applicable component and selected optional subject must pass. Any component failure/absence OR NG-band percentage yields NG; no compensating high total. Absent components contribute zero only to aggregates while flags remain explicit. Percentage denominator includes applicable subjects only. Credit-weighted GPA; any applicable NG forbids final GPA. Complete NG can display percentage and publish when verified; missing required marks blocks publication. Exact classification/ranking before two-place HALF_UP display. Preserve inputs/policy/school/identity revisions for all output. |
| D07 | Class-wide all-section ranking within session/exam/class; deterministic academic comparability signature separates different applicable subject sets/maxima/pass/credit/policy contracts. Only complete passing results qualify; no NG/incomplete/invalid/absent-failed ranks. Exact percentage descending then exact GPA; competition ranks 1,2,2,4,5; Student ID only deterministic display order. Actual Merge Sort later, no manual rank edit. Recalculate affected class/cohorts after corrections, block final ranking publication for incomplete cohorts; immutable stored ranks, admin full lists/public own rank only. |
| D08 | Batch = exam/class/cohort/subject; Pending/Draft/Submitted/Returned/Verified. Partial drafts allowed, complete applicable values required to submit; Submitted/Verified locked. Admin return requires reason; preserve immutable submissions and correction audit. Only Verified marks enter class-wide transactional/idempotent processing. Processed-result verification is separate, exact-source based and invalidated by source changes. Explicit atomic class publication; old publication remains authoritative until replacement/withdrawal. Withdrawal is admin/reasoned. Only current revision public; PDF/report/export reuse exact immutable result/school/identity/policy content. |
| D09 | XLSX only; admin or assigned teacher, prefilled ID/name and applicable component columns, metadata binds scope/roster/config/draft versions. Match exact permanent ID and reject name mismatch/duplicate/unknown/out-of-scope/formula/unsafe content/invalid marks. Blank cells preserve; explicit zero writes zero. Missing roster rows warn. Preview + confirmation revalidates permissions/versions and atomically applies supplied valid rows to drafts, never submission; reject Submitted/Verified. Request idempotency and marks UQs prevent duplication. Published exports pin revision; unpublished labels; marks/student/result/merit/summary export queries need no new permanent export tables. Limits 5,000,000 bytes/1000 student rows, private cleanup <=24h, metadata/checksum/outcome/audit retained but no permanent original. Cancel Uploaded/Validated to terminal Cancelled without changing marks; never cancel Applied as an undo. |
| D10 | InnoDB/utf8mb4, BIGINT UNSIGNED business keys, UTC instants with Asia/Kathmandu interpretation and AD dates. Explicit FK/UQ/CHECK/nullability, generated conditional keys and locked cross-row invariants. HMAC-SHA256 indexed public tuple lookup with independent server key and rotation, no B-tree O(1) claim. Generic errors/throttling, session-bound 15-minute grants, withdrawal/replacement/identity invalidation, direct PDF guards. Private storage, secure Laravel auth/CSRF/escaping/parameterization/secrets, HTTPS/debug-off. Restrictive academic deletion, 24h artifact/grant cleanup, 90-day application/security logs. Daily encrypted backups, 30-day/off-site retention, pre-migration/publication checkpoints, monthly restore drills and RPO24h/RTO4h targets. Separate DBs and synthetic MySQL constraint/concurrency tests later. |

### Approved A01–A11 resolution ledger

| Former item | Resolution |
| --- | --- |
| A01 | NFC/trim/case canonicalization; collapse internal whitespace in normalized human names, retain display names. Canonical code fields use uppercase; usernames/email lowercase. Do not strip symbol zeros. Registration rejects username whitespace/control/@; login may trim outer form whitespace. Email syntax validated server-side. Disjoint formats remove alias-table need. |
| A02 | One current Sectionless/Sectioned mode per offering, conditional generated FK on Active cohorts; controlled atomic conversions preserve closed cohorts and all historical references. |
| A03 | Confirm exam.symbol_bs_year explicitly; lock on first allocation. Global annual symbols; EXM global sequence. Rolls forward-only 1–9999, reserve permanently per cohort/student; own prior reservation can be referenced on return, not reallocated. Retired corrected symbols never reused. |
| A04 | NG dominates component failure/required absence and NG percentage band, even if the other criterion passes. Preserve threshold-band evidence separately from final NG override. |
| A05 | Every selected applicable optional must pass; absent numeric aggregate contribution = 0 with original absence flag retained. Complete NG percentage is allowed, final GPA is NULL. |
| A06 | Deterministic comparability signature and preserved canonical manifest: sorted applicable global subject IDs/codes, maxima, component passes, credit hours, grading-policy/band contract and calculation-contract version. Exclude student/section/marks/display rank. Equal signature is checked against manifest equality. |
| A07 | Normal forward exam/submission paths and audited controlled corrections, deterministic locks, confirmed promotion/repeat to new session. Do not infer unspecified reverse/skip powers or a bulk partial-success rule; narrow remaining service gates are recorded in section 15. |
| A08 | Local 8.4.3 compatibility review; exact DECIMAL/VARCHAR limits below, strict input precision checks, decimal MB limit, XLSX native Boolean absence cells and blank-preserve semantics. Existing numeric values are cleared only by explicit absence, not an empty cell. Library review remains later. |
| A09 | Public lookup uses current corrected DOB/identity revision; historical result snapshots never change. Relevant correction rekeys all current indices and revokes old grants atomically. Fixed cleanup/log/backup periods apply; final academic retention duration still lacks a numeric recommendation. |
| A10 | Adopt documented employment/enrollment vocabularies, Active/Archived student master, one schedule interval per class/subject, new-session promotion/repeat; local AD date derives from UTC schedule instants. No new gender enumeration or non-active-session overlap rule invented. |
| A11 | Preserve actual Merge Sort, HMAC-based lookup and Result Processing algorithm requirements. No Binary Search requirement or custom hash-table storage is added; old conflicting drafts are superseded. Record actual later call paths, tests, complexity and limitations without claiming the B-tree is O(1). |

## 3. Storage and dictionary conventions

All ordinary PKs are BIGINT UNSIGNED auto-increment id except school_profile fixed
id=1. Preserve Laravel's required opaque string PKs for sessions/reset tokens/cache/
job batches. InnoDB, utf8mb4; canonical identifiers use utf8mb4_bin. All flags have
CHECK IN (0,1). “—” means no default; NULL means nullable default; GENERATED STORED
fields are computed, never writable inputs. UTC creation/update timestamps are
explicit; immutable rows set them only on creation.

PK/UQ create indexes. Listed additional indexes are query-driven; add the necessary
left-prefix index for every FK only when no PK/UQ/index already covers it. All FK
updates/deletes are RESTRICT except explicit ephemeral session/grant CASCADE.
Cross-table role, lifecycle, overlap and readiness invariants remain locked
application checks; a MySQL CHECK cannot query another table. Plain-language
same-row predicates below are normalized into the B01.3 CHECK matrix.

String/decimal capacities are approved technical limits, not new school maxima.
Reject excess precision before SQL conversion; no silent rounding/truncation.
Temporal intervals are start-inclusive/end-exclusive; archived segments remain.
No normal academic hard delete. Derived lookup rows and expired framework/artifact
records are disposable under approved cleanup; immutable academic evidence is not.

Local client/server 8.4.3, InnoDB and utf8mb4 were observed read-only; actual DDL,
generated-column/FK/CHECK enforcement tests remain unexecuted. See B01.3 for the
capability evidence and required MySQL acceptance tests. No schema was inspected or changed.

## 4. Final table inventory

| Domain | Count | Tables |
| --- | ---: | --- |
| Identity and accounts | 4 | `school_profile`, `users`, `teachers`, `students` |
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

## 5. Final data dictionary

Defaults, keys, delete behavior and purposes below are the approved documentation
contract. Same-row and service predicates are separated in B01.3; no DDL is executed.

### 1. `school_profile` — Identity and accounts

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | 1 | Singleton PK, never auto-allocated |
| `name` | VARCHAR(150) | No | � | Configured school name |
| `address` | VARCHAR(255) | No | � | School address |
| `phone` | VARCHAR(30) | No | � | Contact number |
| `email` | VARCHAR(254) | Yes | NULL | Contact only, not a staff login |
| `principal_name` | VARCHAR(150) | No | � | Print identity |
| `logo_path` | VARCHAR(255) | Yes | NULL | Private/local asset reference |
| `profile_revision` | BIGINT UNSIGNED | No | 1 | Historical configuration revision |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** none beyond PK.
- **Additional indexes:** none beyond PK/UQ and supporting FK indexes.
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** id = 1; profile_revision >= 1.
- **Contract:** One single-school row; also the serialization lock for last-active-admin checks. No tenant identifiers.

### 2. `users` — Identity and accounts

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `name` | VARCHAR(255) | No | � | Existing Laravel display name |
| `username` | VARCHAR(50) COLLATE utf8mb4_bin | No | � | Canonical lowercase printable ASCII username; 3–50 characters; no whitespace/control/@ |
| `email` | VARCHAR(254) COLLATE utf8mb4_bin | Yes | NULL | Canonical registered login email; nullable, must contain @ |
| `email_verified_at` | TIMESTAMP | Yes | NULL | Retained Laravel field; no public signup |
| `password` | VARCHAR(255) | No | � | Laravel-supported password hash only |
| `remember_token` | VARCHAR(100) | Yes | NULL | Framework remember token |
| `role` | VARCHAR(10) | No | � | Admin or Teacher, exactly one |
| `status` | VARCHAR(10) | No | 'Active' | Active or Disabled |
| `must_change_password` | TINYINT(1) | No | 1 | Temporary/reset password first-login gate |
| `temporary_password_expires_at` | DATETIME(6) | Yes | NULL | UTC temporary credential expiry; 24 hours after issuance/reset, NULL for permanent passwords |
| `password_changed_at` | DATETIME(6) | Yes | NULL | UTC successful password update |
| `auth_version` | BIGINT UNSIGNED | No | 1 | Session revocation epoch |
| `disabled_at` | DATETIME(6) | Yes | NULL | Disable timestamp |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (username); (email).
- **Additional indexes:** (role,status).
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** role IN ('Admin','Teacher'); status IN ('Active','Disabled'); auth_version >= 1; username matches ^[!-?A-~]{3,50}$ and equals LOWER(username) under binary comparison; email is NULL or contains @, has no outer whitespace and equals its canonical lowercase form.
- **Contract:** Reuse/extend Laravel users. Normalize empty email to NULL. Login containing @ resolves only registered email; other input resolves only username. Disjoint formats plus separate unique indexes are sufficient: no alias registry. Proper email syntax uses server validation; username registration rejects spaces/controls rather than removing them. No student/public registration or multi-role accounts.

### 3. `teachers` — Identity and accounts

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `user_id` | BIGINT UNSIGNED | Yes | NULL | At most one linked staff account |
| `teacher_code` | CHAR(7) COLLATE utf8mb4_bin | No | � | TCH plus four digits, immutable |
| `full_name` | VARCHAR(150) | No | � | Official name |
| `gender` | VARCHAR(30) | No | � | Owner-managed permitted vocabulary |
| `dob` | DATE | No | � | AD birth date |
| `phone` | VARCHAR(30) | No | � | Official contact |
| `email` | VARCHAR(254) | Yes | NULL | Profile contact, not automatically a login alias |
| `address` | VARCHAR(255) | No | � | Official address |
| `qualification` | VARCHAR(150) | No | � | Professional qualification |
| `designation` | VARCHAR(100) | No | � | Position |
| `joining_date` | DATE | No | � | AD joining date |
| `photo_path` | VARCHAR(255) | Yes | NULL | Private optional photo reference |
| `employment_status` | VARCHAR(20) | No | 'Active' | Active, OnLeave, Left, Retired |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (user_id); (teacher_code).
- **Additional indexes:** (employment_status).
- **FK / delete behavior:** `(user_id) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** teacher_code format TCH[0-9]{4}; nonzero sequence; dob <= joining_date; employment_status IN ('Active','OnLeave','Left','Retired').
- **Contract:** Teacher-role linkage is a cross-table service invariant. Provisioning may create an unlinked profile; activation of a Teacher account requires exactly one profile. No credential/profile duplication.

### 4. `students` — Identity and accounts

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `student_code` | CHAR(8) COLLATE utf8mb4_bin | No | � | ST plus six digits, immutable |
| `full_name` | VARCHAR(150) | No | � | Official identity |
| `dob` | DATE | No | � | AD canonical DOB, private lookup input |
| `gender` | VARCHAR(30) | No | � | Gender label; no unapproved fixed vocabulary |
| `admission_date` | DATE | No | � | AD admission date |
| `guardian_name` | VARCHAR(150) | No | � | Guardian identity |
| `guardian_contact` | VARCHAR(50) | No | � | Guardian phone/contact |
| `student_contact` | VARCHAR(50) | Yes | NULL | Optional contact |
| `address` | VARCHAR(255) | No | � | Student address |
| `email` | VARCHAR(254) | Yes | NULL | Optional contact, no account |
| `photo_path` | VARCHAR(255) | Yes | NULL | Private optional photo |
| `status` | VARCHAR(20) | No | 'Active' | Active or Archived; enrollment has its own status |
| `identity_revision` | BIGINT UNSIGNED | No | 1 | Bump on relevant identity correction |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (student_code).
- **Additional indexes:** (full_name); (status).
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** student_code format ST[0-9]{6}; nonzero sequence; dob <= admission_date; identity_revision >= 1; status IN ('Active','Archived').
- **Contract:** Student master status is Active/Archived only. Graduation, withdrawal, repeat, transfer and completion are enrollment outcomes, not separate master statuses. Do not map an old synthetic enrollment Inactive value to a new master status automatically. Identity corrections remain admin-only and audited; no normal academic-record deletion.

### 5. `academic_sessions` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `label` | VARCHAR(30) COLLATE utf8mb4_bin | No | � | Unique BS session label |
| `starts_on` | DATE | No | � | AD start |
| `ends_on` | DATE | No | � | AD end |
| `status` | VARCHAR(12) | No | 'Planned' | Planned, Active, Completed, Archived |
| `active_guard` | TINYINT UNSIGNED | Yes | GENERATED STORED: IF(status='Active',1,NULL) | At most one Active session |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (label); (active_guard).
- **Additional indexes:** (starts_on,ends_on).
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** status IN ('Planned','Active','Completed','Archived'); ends_on >= starts_on.
- **Contract:** At most one Active session, not mandatory before initial setup. Serialize switches on school_profile. Validate each AD range; no new blanket overlap prohibition for non-active sessions is inferred.

### 6. `classes` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `name` | VARCHAR(60) | No | � | Reusable class name |
| `name_normalized` | VARCHAR(60) COLLATE utf8mb4_bin | No | � | Canonical master name |
| `display_order` | SMALLINT UNSIGNED | No | 0 | Institutional ordering |
| `is_active` | TINYINT(1) | No | 1 | Master archival flag |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (name_normalized).
- **Additional indexes:** none beyond PK/UQ and supporting FK indexes.
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** is_active IN (0,1).

### 7. `sections` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `name` | VARCHAR(40) | No | � | Reusable section label, e.g. A |
| `name_normalized` | VARCHAR(40) COLLATE utf8mb4_bin | No | � | Canonical section label |
| `is_active` | TINYINT(1) | No | 1 | Master archival flag |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (name_normalized).
- **Additional indexes:** none beyond PK/UQ and supporting FK indexes.
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** is_active IN (0,1).
- **Contract:** No fabricated default section. A NULL section in cohorts represents sectionless scope.

### 8. `class_offerings` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `session_id` | BIGINT UNSIGNED | No | � | Academic session |
| `class_id` | BIGINT UNSIGNED | No | � | Reusable class |
| `status` | VARCHAR(12) | No | 'Active' | Active or Closed |
| `section_mode` | VARCHAR(12) COLLATE utf8mb4_bin | No | 'Sectionless' | Current allowed active cohort mode: Sectionless or Sectioned |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (session_id,class_id); (id,session_id); (id,section_mode).
- **Additional indexes:** (class_id,session_id).
- **FK / delete behavior:** `(session_id) → academic_sessions(id)` DELETE RESTRICT, UPDATE RESTRICT; `(class_id) → classes(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** status IN ('Active','Closed'); section_mode IN ('Sectionless','Sectioned').
- **Contract:** One current active-cohort mode per offering. Controlled conversion closes old active cohorts before changing mode; preserve cohort IDs and historical enrollment/exam references.

### 9. `cohorts` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `class_offering_id` | BIGINT UNSIGNED | No | � | Session/class scope |
| `section_id` | BIGINT UNSIGNED | Yes | NULL | Section master, NULL means sectionless |
| `section_key` | BIGINT UNSIGNED | No | GENERATED STORED: COALESCE(section_id,0) | Non-NULL uniqueness discriminator |
| `status` | VARCHAR(12) | No | 'Active' | Active or Closed |
| `active_offering_id` | BIGINT UNSIGNED | Yes | GENERATED STORED: IF(status='Active',class_offering_id,NULL) | NULL for historical closed cohort |
| `active_mode` | VARCHAR(12) COLLATE utf8mb4_bin | Yes | GENERATED STORED: IF(status='Active',IF(section_id IS NULL,'Sectionless','Sectioned'),NULL) | Conditional mode FK prevents simultaneous active mixed modes |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (class_offering_id,section_key); (id,class_offering_id).
- **Additional indexes:** (section_id).
- **FK / delete behavior:** `(class_offering_id) → class_offerings(id)` DELETE RESTRICT, UPDATE RESTRICT; `(section_id) → sections(id)` DELETE RESTRICT, UPDATE RESTRICT; `(active_offering_id,active_mode) → class_offerings(id,section_mode)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** status IN ('Active','Closed').
- **Contract:** No section ID 0. The existing generated section_key UQ handles sectionless identity; the conditional STORED composite FK enforces active mode. Closed historical cohorts have NULL active FK columns, permitting controlled mode conversion without rewriting history.

### 10. `subjects` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `code` | VARCHAR(30) COLLATE utf8mb4_bin | No | � | Globally unique canonical NFC/uppercase trimmed subject code |
| `name` | VARCHAR(150) | No | � | Subject name |
| `is_active` | TINYINT(1) | No | 1 | Archival flag |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (code).
- **Additional indexes:** none beyond PK/UQ and supporting FK indexes.
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** is_active IN (0,1).

### 11. `subject_offerings` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `class_offering_id` | BIGINT UNSIGNED | No | � | Session/class offering |
| `subject_id` | BIGINT UNSIGNED | No | � | Global subject master |
| `requirement_kind` | VARCHAR(12) | No | � | Compulsory or Optional |
| `credit_hours` | DECIMAL(6,2) | No | � | Positive weight, never default silently to 1 |
| `is_active` | TINYINT(1) | No | 1 | Curriculum availability |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (class_offering_id,subject_id); (id,class_offering_id).
- **Additional indexes:** (subject_id).
- **FK / delete behavior:** `(class_offering_id) → class_offerings(id)` DELETE RESTRICT, UPDATE RESTRICT; `(subject_id) → subjects(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** requirement_kind IN ('Compulsory','Optional'); credit_hours > 0; is_active IN (0,1).
- **Contract:** Exam subject configuration snapshots this curriculum metadata; later master edits cannot change published output.

### 12. `roll_allocations` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `cohort_id` | BIGINT UNSIGNED | No | � | Session/class/sectionless-safe scope |
| `student_id` | BIGINT UNSIGNED | No | � | Owner of reserved roll |
| `roll_number` | VARCHAR(4) COLLATE utf8mb4_bin | No | � | Canonical numeric string 1–9999; no leading zeros |
| `allocation_mode` | VARCHAR(10) | No | � | Manual or Automatic |
| `allocated_by` | BIGINT UNSIGNED | No | � | Admin actor |
| `allocated_at` | DATETIME(6) | No | � | UTC allocation |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (cohort_id,roll_number); (id,cohort_id,student_id).
- **Additional indexes:** (student_id,cohort_id).
- **FK / delete behavior:** `(cohort_id) → cohorts(id)` DELETE RESTRICT, UPDATE RESTRICT; `(student_id) → students(id)` DELETE RESTRICT, UPDATE RESTRICT; `(allocated_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** allocation_mode IN ('Manual','Automatic'); roll_number matches ^[1-9][0-9]{0,3}$.
- **Contract:** Forward-only reservations for manual and automatic NEW allocation. Lock sequence; reject a new manual value below next_number; advance to allocated value+1. Never reassign a retired number to another student in the cohort. Reusing the SAME student’s existing reservation on return is a reference, not a new allocation. Exhaust at 9999; no wrap/gap filling.

### 13. `enrollments` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `student_id` | BIGINT UNSIGNED | No | � | Permanent identity |
| `session_id` | BIGINT UNSIGNED | No | � | Redundant for guarded session uniqueness |
| `class_offering_id` | BIGINT UNSIGNED | No | � | Class in this session |
| `cohort_id` | BIGINT UNSIGNED | No | � | Section or sectionless scope |
| `roll_allocation_id` | BIGINT UNSIGNED | Yes | NULL | Draft may await allocation |
| `previous_enrollment_id` | BIGINT UNSIGNED | Yes | NULL | Transfer/promotion/repeat lineage |
| `change_kind` | VARCHAR(12) | No | 'Entry' | Entry, Transfer, Promotion, Repeat, Reentry |
| `starts_on` | DATE | No | � | AD placement start |
| `ends_on` | DATE | Yes | NULL | AD end; prior segment stays immutable |
| `status` | VARCHAR(15) | No | 'Pending' | Pending, Active, Transferred, Promoted, Repeated, Graduated, Withdrawn, Completed, Cancelled |
| `active_student_id` | BIGINT UNSIGNED | Yes | GENERATED STORED: IF(status='Active',student_id,NULL) | One active placement per student/session |
| `change_reason` | VARCHAR(500) | No | � | Entry/transition reason |
| `confirmed_by` | BIGINT UNSIGNED | No | � | Admin confirms entry or promotion |
| `confirmed_at` | DATETIME(6) | No | � | UTC confirmation |
| `revision` | BIGINT UNSIGNED | No | 1 | Optimistic concurrency version |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (session_id,active_student_id); (id,class_offering_id); (id,class_offering_id,cohort_id); (id,student_id,class_offering_id,cohort_id).
- **Additional indexes:** (student_id,session_id); (cohort_id,status); (previous_enrollment_id).
- **FK / delete behavior:** `(student_id) → students(id)` DELETE RESTRICT, UPDATE RESTRICT; `(class_offering_id,session_id) → class_offerings(id,session_id)` DELETE RESTRICT, UPDATE RESTRICT; `(cohort_id,class_offering_id) → cohorts(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(roll_allocation_id,cohort_id,student_id) → roll_allocations(id,cohort_id,student_id)` DELETE RESTRICT, UPDATE RESTRICT; `(previous_enrollment_id) → enrollments(id)` DELETE RESTRICT, UPDATE RESTRICT; `(confirmed_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** ends_on IS NULL OR ends_on >= starts_on; revision >= 1; Active implies ends_on IS NULL; change_kind IN ('Entry','Transfer','Promotion','Repeat','Reentry'); status IN ('Pending','Active','Transferred','Promoted','Repeated','Graduated','Withdrawn','Completed','Cancelled'); terminal status requires ends_on; Active still requires ends_on NULL.
- **Contract:** Historical placement segments. Transfer ends old segment and creates a new one in one transaction; one Active student/session enforced. Promotion/repeat target a new session and require admin confirmation. Prior cohorts, roll reservations, optional choices and exam roster references are not retargeted. Pending roll nullability does not decide the still-unspecified roster-roll readiness rule.

### 14. `enrollment_subject_choices` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `enrollment_id` | BIGINT UNSIGNED | No | � | Chosen optional subject belongs to this placement |
| `class_offering_id` | BIGINT UNSIGNED | No | � | Scope alignment |
| `subject_offering_id` | BIGINT UNSIGNED | No | � | Optional curriculum offering |
| `selected_at` | DATETIME(6) | No | � | UTC selection |
| `ended_at` | DATETIME(6) | Yes | NULL | Retired selection history |
| `active_guard` | TINYINT UNSIGNED | Yes | GENERATED STORED: IF(ended_at IS NULL,1,NULL) | One current choice per subject |
| `selected_by` | BIGINT UNSIGNED | No | � | Admin actor |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (enrollment_id,subject_offering_id,active_guard).
- **Additional indexes:** none beyond PK/UQ and supporting FK indexes.
- **FK / delete behavior:** `(enrollment_id,class_offering_id) → enrollments(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(subject_offering_id,class_offering_id) → subject_offerings(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(selected_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** ended_at IS NULL OR ended_at >= selected_at.
- **Contract:** Only Optional offerings selectable; compulsory applicability is derived when confirming roster, not copied as redundant choices. Transfer does not move choices silently.

### 15. `teacher_assignments` — Academic scope

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `teacher_id` | BIGINT UNSIGNED | No | � | Responsible teacher |
| `class_offering_id` | BIGINT UNSIGNED | No | � | Session/class alignment |
| `cohort_id` | BIGINT UNSIGNED | No | � | Includes sectionless cohort |
| `subject_offering_id` | BIGINT UNSIGNED | No | � | Assigned subject |
| `starts_at` | DATETIME(6) | No | � | UTC effective start |
| `ends_at` | DATETIME(6) | Yes | NULL | UTC effective end |
| `status` | VARCHAR(12) | No | 'Planned' | Planned, Active, Ended, Cancelled |
| `active_guard` | TINYINT UNSIGNED | Yes | GENERATED STORED: IF(status='Active',1,NULL) | One active responsible teacher for a scope |
| `reason` | VARCHAR(500) | No | � | Assignment or reassignment reason |
| `assigned_by` | BIGINT UNSIGNED | No | � | Admin actor |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (cohort_id,subject_offering_id,active_guard).
- **Additional indexes:** (teacher_id,status); (cohort_id,subject_offering_id,starts_at,ends_at).
- **FK / delete behavior:** `(teacher_id) → teachers(id)` DELETE RESTRICT, UPDATE RESTRICT; `(cohort_id,class_offering_id) → cohorts(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(subject_offering_id,class_offering_id) → subject_offerings(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(assigned_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** status IN ('Planned','Active','Ended','Cancelled'); ends_at IS NULL OR ends_at > starts_at.
- **Contract:** Effective-date overlap requires serialized validation; a generated index cannot depend on NOW(). Request authorization checks both Active status and effective interval. Old rows and original marks authors survive reassignment.

### 16. `identifier_sequences` — Identifiers

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `kind` | VARCHAR(15) | No | � | Student, Teacher, Examination, Symbol, Roll |
| `scope_key` | VARCHAR(80) COLLATE utf8mb4_bin | No | � | global, BS year, or cohort ID |
| `next_number` | BIGINT UNSIGNED | No | 1 | Next candidate under row lock |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (kind,scope_key).
- **Additional indexes:** none beyond PK/UQ and supporting FK indexes.
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** kind IN ('Student','Teacher','Examination','Symbol','Roll'); next_number >= 1.
- **Contract:** Global permanent Student/Teacher/Examination sequences; annual global Symbol sequence by confirmed BS year; forward-only Roll sequence by cohort. All allocated transactionally with target uniqueness; exhaustion fails closed, no MAX+1.

### 17. `exam_types` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `name` | VARCHAR(60) | No | � | Admin-managed type |
| `name_normalized` | VARCHAR(60) COLLATE utf8mb4_bin | No | � | Unique type name |
| `is_active` | TINYINT(1) | No | 1 | Do not delete referenced types |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (name_normalized).
- **Additional indexes:** none beyond PK/UQ and supporting FK indexes.
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** is_active IN (0,1).

### 18. `examinations` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `session_id` | BIGINT UNSIGNED | No | � | Academic session |
| `exam_type_id` | BIGINT UNSIGNED | No | � | Reusable exam type |
| `code` | CHAR(9) COLLATE utf8mb4_bin | No | � | EXM plus six digits; globally unique canonical code |
| `name` | VARCHAR(150) | No | � | Exam title |
| `name_normalized` | VARCHAR(150) COLLATE utf8mb4_bin | No | � | Normalized session name |
| `starts_on` | DATE | No | � | AD local start |
| `ends_on` | DATE | No | � | AD local end |
| `symbol_bs_year` | SMALLINT UNSIGNED | No | � | Explicit confirmed four-digit BS examination year |
| `status` | VARCHAR(15) | No | 'Draft' | Draft, Scheduled, In Progress, Marks Entry, Processing, Completed, Archived |
| `configuration_locked_at` | DATETIME(6) | Yes | NULL | Global lock after any marks entry begins |
| `revision` | BIGINT UNSIGNED | No | 1 | Exam metadata concurrency version |
| `symbol_year_locked_at` | DATETIME(6) | Yes | NULL | Set irrevocably on first manual or automatic symbol allocation |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (code); (session_id,name_normalized); (id,session_id).
- **Additional indexes:** (session_id,status).
- **FK / delete behavior:** `(session_id) → academic_sessions(id)` DELETE RESTRICT, UPDATE RESTRICT; `(exam_type_id) → exam_types(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** ends_on >= starts_on; symbol_bs_year BETWEEN 1000 AND 9999; revision >= 1; status IN ('Draft','Scheduled','In Progress','Marks Entry','Processing','Completed','Archived'); code matches ^EXM[0-9]{6}$ with nonzero sequence.
- **Contract:** Codes are allocated EXM000001…EXM999999 through the global Examination counter, not arbitrary manual codes. BS symbol year is explicitly admin-confirmed, not inferred from a session label; lock it after first symbol allocation of either mode. Configuration remains exam-wide locked after marking begins.

### 19. `exam_classes` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_id` | BIGINT UNSIGNED | No | � | Examination |
| `session_id` | BIGINT UNSIGNED | No | � | Cross-session FK alignment |
| `class_offering_id` | BIGINT UNSIGNED | No | � | Participating session/class |
| `grading_policy_id` | BIGINT UNSIGNED | No | � | Pinned immutable policy revision |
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

- **PK:** (id). **UQ:** (exam_id,class_offering_id); (id,class_offering_id); (id,exam_id,class_offering_id).
- **Additional indexes:** (class_offering_id); (current_publication_id).
- **FK / delete behavior:** `(exam_id,session_id) → examinations(id,session_id)` DELETE RESTRICT, UPDATE RESTRICT; `(class_offering_id,session_id) → class_offerings(id,session_id)` DELETE RESTRICT, UPDATE RESTRICT; `(grading_policy_id) → grading_policies(id)` DELETE RESTRICT, UPDATE RESTRICT; `(roster_confirmed_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT; `(current_publication_id,id) → publications(id,exam_class_id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** All revisions/epoch >= 1; Confirmation actor/time both NULL or both present.
- **Contract:** Add current-publication FK after publications exists. A nullable pointer supports no publication/withdrawal; changing it never mutates old result content. Source changes alone do NOT clear an existing authoritative publication (D08).

### 20. `exam_subjects` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_class_id` | BIGINT UNSIGNED | No | � | Class-specific exam scope |
| `class_offering_id` | BIGINT UNSIGNED | No | � | Offering alignment |
| `subject_offering_id` | BIGINT UNSIGNED | No | � | Valid curriculum subject |
| `code_snapshot` | VARCHAR(30) | No | � | Locked historical subject code |
| `name_snapshot` | VARCHAR(150) | No | � | Locked subject title |
| `requirement_kind` | VARCHAR(12) | No | � | Compulsory or Optional snapshot |
| `credit_hours` | DECIMAL(6,2) | No | � | Positive class-specific exam weight |
| `theory_max` | DECIMAL(8,2) | Yes | NULL | NULL means not applicable |
| `theory_pass` | DECIMAL(8,2) | Yes | NULL | Required exactly when theory applies |
| `practical_max` | DECIMAL(8,2) | Yes | NULL | NULL means not applicable |
| `practical_pass` | DECIMAL(8,2) | Yes | NULL | Required exactly when practical applies |
| `full_marks` | DECIMAL(9,2) | No | GENERATED STORED: COALESCE(theory_max,0)+COALESCE(practical_max,0) | Never independent editable input |
| `revision` | BIGINT UNSIGNED | No | 1 | Controlled configuration revision |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (exam_class_id,subject_offering_id); (id,exam_class_id,class_offering_id).
- **Additional indexes:** none beyond PK/UQ and supporting FK indexes.
- **FK / delete behavior:** `(exam_class_id,class_offering_id) → exam_classes(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(subject_offering_id,class_offering_id) → subject_offerings(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** requirement_kind IN ('Compulsory','Optional'); credit_hours > 0; revision >= 1; At least one maximum non-NULL; Each maximum NULL iff its pass value NULL; applicable maximum > 0; pass BETWEEN 0 AND maximum.
- **Contract:** Theory-only, practical-only or combined; NULL maxima mean inapplicable, not zero maxima. Derived full marks cannot be edited. All applicable components must pass; NG band or any component failure/absence yields NG. Selected applicable optional subjects are required to pass too.

### 21. `exam_schedules` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_subject_id` | BIGINT UNSIGNED | No | � | One class/subject exam slot |
| `starts_at` | DATETIME(6) | No | � | UTC start instant |
| `ends_at` | DATETIME(6) | No | � | UTC end instant |
| `revision` | BIGINT UNSIGNED | No | 1 | Concurrent rescheduling protection |
| `location` | VARCHAR(150) | Yes | NULL | Optional plain-text schedule location; not room management |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (exam_subject_id).
- **Additional indexes:** (starts_at,ends_at).
- **FK / delete behavior:** `(exam_subject_id) → exam_subjects(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** ends_at > starts_at; revision >= 1.
- **Contract:** One interval per exam class/subject. Derive local AD schedule date from UTC starts_at using Asia/Kathmandu; do not store a duplicate scheduled_on date. Validate both local endpoints within exam dates and disallow participant overlap across exams. Location is optional text, no room/invigilator entities.

### 22. `exam_participants` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_class_id` | BIGINT UNSIGNED | No | � | Class/exam roster |
| `class_offering_id` | BIGINT UNSIGNED | No | � | Scope alignment |
| `enrollment_id` | BIGINT UNSIGNED | No | � | Historical placement, never retarget after confirmation |
| `cohort_id` | BIGINT UNSIGNED | No | � | Frozen section/sectionless scope |
| `roster_status` | VARCHAR(10) | No | 'Included' | Included or Excluded |
| `reason` | VARCHAR(500) | No | � | Inclusion/exclusion reason |
| `identity_snapshot` | JSON | No | � | Student code/name/DOB and approved identity fields at roster confirmation |
| `roll_snapshot` | VARCHAR(4) | Yes | NULL | Historical canonical roll, nullable if not allocated |
| `roster_revision` | BIGINT UNSIGNED | No | 1 | Version at confirmation |
| `recorded_by` | BIGINT UNSIGNED | No | � | Admin roster actor |
| `exam_id` | BIGINT UNSIGNED | No | — | Same exam as exam_class; examination-wide participation uniqueness |
| `student_id` | BIGINT UNSIGNED | No | — | Permanent identity from historical enrollment, not mutable placement identity |
| `optional_zero_confirmed_by` | BIGINT UNSIGNED | Yes | NULL | Explicit Admin zero optional-choice confirmation; RESTRICT users FK |
| `optional_zero_confirmed_at` | DATETIME(6) | Yes | NULL | UTC confirmation, paired NULL with actor |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (exam_id,student_id); (id,exam_class_id,class_offering_id,cohort_id); (id,exam_class_id).
- **Additional indexes:** (enrollment_id).
- **FK / delete behavior:** `(recorded_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT; `(exam_class_id,exam_id,class_offering_id) → exam_classes(id,exam_id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(enrollment_id,student_id,class_offering_id,cohort_id) → enrollments(id,student_id,class_offering_id,cohort_id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** roster_status IN ('Included','Excluded'); CHAR_LENGTH(TRIM(reason)) > 0; roster_revision >= 1.
- **Contract:** One participation per examination and permanent student, across ALL classes/sections and historical transfers, even if excluded. A transfer cannot create a second participant. Final roster retains its original enrollment/cohort and identity snapshot; only controlled, audited roster corrections can change it.

### 23. `participant_symbols` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `participant_id` | BIGINT UNSIGNED | No | � | Owning examination participation |
| `symbol` | VARCHAR(30) COLLATE utf8mb4_bin | No | � | Uppercase ASCII A–Z/0–9/hyphen, length 1–30; unique forever |
| `allocation_mode` | VARCHAR(10) | No | � | Manual or Automatic |
| `allocation_bs_year` | SMALLINT UNSIGNED | Yes | NULL | Annual counter year for automatic mode |
| `is_current` | TINYINT(1) | No | 1 | Current pre-publication association |
| `current_guard` | TINYINT UNSIGNED | Yes | GENERATED STORED: IF(is_current=1,1,NULL) | At most one current symbol per participant |
| `allocated_by` | BIGINT UNSIGNED | No | � | Admin actor |
| `allocated_at` | DATETIME(6) | No | � | UTC allocation |
| `correction_reason` | VARCHAR(500) | Yes | NULL | Mandatory on replacement, audited |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (symbol); (participant_id,current_guard).
- **Additional indexes:** (participant_id).
- **FK / delete behavior:** `(participant_id) → exam_participants(id)` DELETE RESTRICT, UPDATE RESTRICT; `(allocated_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** allocation_mode IN ('Manual','Automatic'); is_current IN (0,1); symbol matches ^[A-Z0-9-]{1,30}$; Automatic requires nonzero six-digit sequence after exact 4-digit allocation_bs_year.
- **Contract:** Corrected symbols are permanently retired: keep rows and global UQ, set is_current=0, insert replacement and audit. Never edit/reassign an existing symbol string. Only admin before any publication; roster must be confirmed. First allocation locks the exam’s confirmed BS year, including manual allocation.

### 24. `participant_subjects` — Examinations

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `participant_id` | BIGINT UNSIGNED | No | � | Roster participant |
| `exam_class_id` | BIGINT UNSIGNED | No | � | Class/exam consistency |
| `class_offering_id` | BIGINT UNSIGNED | No | � | Curriculum consistency |
| `cohort_id` | BIGINT UNSIGNED | No | � | Frozen section scope |
| `exam_subject_id` | BIGINT UNSIGNED | No | � | Configured exam subject |
| `choice_id` | BIGINT UNSIGNED | Yes | NULL | Optional selection evidence |
| `is_applicable` | TINYINT(1) | No | 1 | Compulsory or selected optional; exclusion is explicit |
| `reason` | VARCHAR(500) | Yes | NULL | Required when applicability overridden/excluded |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (participant_id,exam_subject_id); (id,exam_subject_id,cohort_id); (id,participant_id).
- **Additional indexes:** (exam_subject_id,cohort_id).
- **FK / delete behavior:** `(participant_id,exam_class_id,class_offering_id,cohort_id) → exam_participants(id,exam_class_id,class_offering_id,cohort_id)` DELETE RESTRICT, UPDATE RESTRICT; `(exam_subject_id,exam_class_id,class_offering_id) → exam_subjects(id,exam_class_id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(choice_id) → enrollment_subject_choices(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** is_applicable IN (0,1); Non-applicable row requires nonblank reason.
- **Contract:** Application validates optional choice belongs to the same enrollment/offering and its effective interval. Roster confirmation materializes every applicable compulsory/selected optional subject; excludes unrelated subjects. Every selected applicable optional subject must pass; only it and compulsory subjects apply.

### 25. `marks_batches` — Marks and submissions

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_subject_id` | BIGINT UNSIGNED | No | � | Configured subject |
| `exam_class_id` | BIGINT UNSIGNED | No | � | Class/exam alignment |
| `class_offering_id` | BIGINT UNSIGNED | No | � | Academic scope |
| `cohort_id` | BIGINT UNSIGNED | No | � | Section or sectionless batch |
| `status` | VARCHAR(12) | No | 'Pending' | Pending, Draft, Submitted, Returned, Verified |
| `draft_revision` | BIGINT UNSIGNED | No | 1 | Increment each real draft change |
| `last_submission_no` | BIGINT UNSIGNED | No | 0 | Row-locked submission sequence |
| `current_submission_id` | BIGINT UNSIGNED | Yes | NULL | Latest submitted/reviewed immutable marks snapshot |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (exam_subject_id,cohort_id); (id,exam_subject_id,cohort_id).
- **Additional indexes:** (exam_class_id,status).
- **FK / delete behavior:** `(exam_subject_id,exam_class_id,class_offering_id) → exam_subjects(id,exam_class_id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(cohort_id,class_offering_id) → cohorts(id,class_offering_id)` DELETE RESTRICT, UPDATE RESTRICT; `(current_submission_id,id) → marks_submissions(id,batch_id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** status IN ('Pending','Draft','Submitted','Returned','Verified'); draft_revision >= 1.
- **Contract:** Current-submission FK is added last. Batch scope is D08 exam/class/section/subject; assignment grants access but is NOT the batch identity. Reassignment does not duplicate the batch.

### 26. `marks_entries` — Marks and submissions

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `batch_id` | BIGINT UNSIGNED | No | � | Current draft batch |
| `participant_subject_id` | BIGINT UNSIGNED | No | � | Applicable roster subject |
| `exam_subject_id` | BIGINT UNSIGNED | No | � | Cross-scope FK alignment |
| `cohort_id` | BIGINT UNSIGNED | No | � | Frozen section alignment |
| `theory_mark` | DECIMAL(8,2) | Yes | NULL | NULL + not absent = missing; numeric 0 is valid |
| `practical_mark` | DECIMAL(8,2) | Yes | NULL | Same distinction |
| `theory_absent` | TINYINT(1) | No | 0 | Explicit absence for applicable theory |
| `practical_absent` | TINYINT(1) | No | 0 | Explicit absence for applicable practical |
| `created_by` | BIGINT UNSIGNED | No | � | Original author, never changed on reassignment |
| `created_assignment_id` | BIGINT UNSIGNED | Yes | NULL | Original teacher assignment; NULL for authorized admin correction |
| `last_modified_by` | BIGINT UNSIGNED | No | � | Most recent actor |
| `revision` | BIGINT UNSIGNED | No | 1 | Optimistic update version |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (participant_subject_id); (id,batch_id); (id,participant_subject_id,batch_id).
- **Additional indexes:** (batch_id).
- **FK / delete behavior:** `(batch_id,exam_subject_id,cohort_id) → marks_batches(id,exam_subject_id,cohort_id)` DELETE RESTRICT, UPDATE RESTRICT; `(participant_subject_id,exam_subject_id,cohort_id) → participant_subjects(id,exam_subject_id,cohort_id)` DELETE RESTRICT, UPDATE RESTRICT; `(created_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT; `(created_assignment_id) → teacher_assignments(id)` DELETE RESTRICT, UPDATE RESTRICT; `(last_modified_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** Marks NULL or >= 0; Absence flags Boolean; absent implies corresponding mark NULL; revision >= 1.
- **Contract:** Maxima/applicability require locked parent validation; CHECK cannot query parent tables. Reject >2-place input before MySQL conversion so DECIMAL does not silently round it. Inapplicable components remain NULL/not-absent. Admin exceptional editing requires reason/audit, not implicit unrestricted permission.

### 27. `marks_submissions` — Marks and submissions

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `batch_id` | BIGINT UNSIGNED | No | � | Submission unit |
| `submission_no` | BIGINT UNSIGNED | No | � | Version within batch |
| `draft_revision` | BIGINT UNSIGNED | No | � | Exact submitted draft revision |
| `status` | VARCHAR(12) | No | 'Submitted' | Submitted, Returned, Verified |
| `submitted_by` | BIGINT UNSIGNED | No | � | Actor |
| `submitted_at` | DATETIME(6) | No | � | UTC submission |
| `reviewed_by` | BIGINT UNSIGNED | Yes | NULL | Admin review actor |
| `reviewed_at` | DATETIME(6) | Yes | NULL | UTC review time |
| `review_reason` | VARCHAR(1000) | Yes | NULL | Mandatory nonblank for Returned |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (batch_id,submission_no); (batch_id,draft_revision); (id,batch_id).
- **Additional indexes:** (batch_id,status).
- **FK / delete behavior:** `(batch_id) → marks_batches(id)` DELETE RESTRICT, UPDATE RESTRICT; `(submitted_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT; `(reviewed_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** status IN ('Submitted','Returned','Verified'); Returned requires nonblank review_reason; Returned/Verified require reviewer/time; Submitted has neither.
- **Contract:** Submitted snapshot values never change. Review metadata transitions once; audit captures each review. Resubmission after Returned creates a new row and new immutable values, never overwrites a former submission.

### 28. `submitted_marks` — Marks and submissions

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `submission_id` | BIGINT UNSIGNED | No | � | Immutable submitted snapshot |
| `batch_id` | BIGINT UNSIGNED | No | � | Batch FK consistency |
| `marks_entry_id` | BIGINT UNSIGNED | No | � | Draft row from which snapshot was taken |
| `participant_subject_id` | BIGINT UNSIGNED | No | � | Stable applicability link |
| `theory_mark` | DECIMAL(8,2) | Yes | NULL | Copied value |
| `practical_mark` | DECIMAL(8,2) | Yes | NULL | Copied value |
| `theory_absent` | TINYINT(1) | No | 0 | Copied component absence |
| `practical_absent` | TINYINT(1) | No | 0 | Copied component absence |
| `author_id` | BIGINT UNSIGNED | No | � | Original marks author copied from entry |
| `last_editor_id` | BIGINT UNSIGNED | No | � | Editor at submission time |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (submission_id,marks_entry_id); (id,participant_subject_id).
- **Additional indexes:** (participant_subject_id).
- **FK / delete behavior:** `(submission_id,batch_id) → marks_submissions(id,batch_id)` DELETE RESTRICT, UPDATE RESTRICT; `(marks_entry_id,participant_subject_id,batch_id) → marks_entries(id,participant_subject_id,batch_id)` DELETE RESTRICT, UPDATE RESTRICT; `(author_id) → users(id)` DELETE RESTRICT, UPDATE RESTRICT; `(last_editor_id) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** Same nonnegative/absence rules as marks_entries; completeness required by service.
- **Contract:** Relational, immutable marks history is essential: result processing references these verified values, never a mutable draft. This avoids a generic event-sourcing layer.

### 29. `grading_policies` — Grading

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `name` | VARCHAR(80) | No | � | Policy family name |
| `version` | INT UNSIGNED | No | � | Immutable revision number |
| `status` | VARCHAR(10) | No | 'Draft' | Draft, Active, Retired |
| `rounding_mode` | VARCHAR(20) | No | 'HALF_UP' | Final display only |
| `display_places` | TINYINT UNSIGNED | No | 2 | Percentage/GPA display scale |
| `policy_contract` | JSON | No | � | Versioned approved component/NG/optional/absence/calculation rules |
| `approved_by` | BIGINT UNSIGNED | Yes | NULL | Admin activation actor |
| `approved_at` | DATETIME(6) | Yes | NULL | Activation date |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (name,version).
- **Additional indexes:** (status).
- **FK / delete behavior:** `(approved_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** status IN ('Draft','Active','Retired'); rounding_mode = 'HALF_UP'; display_places = 2; version >= 1.
- **Contract:** Approved configurable policy contract includes NG dominance, required selected optionals, zero aggregate contribution for absence, applicable-only totals, weighted GPA, exact classification and HALF_UP display. Referenced policies/bands are immutable; clone revisions, never edit the approved initial scale in place. No regulatory-compliance claim.

### 30. `grading_bands` — Grading

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `grading_policy_id` | BIGINT UNSIGNED | No | � | Policy revision |
| `lower_percent` | DECIMAL(5,2) | No | � | Inclusive lower threshold |
| `upper_percent` | DECIMAL(5,2) | No | � | Upper threshold |
| `upper_inclusive` | TINYINT(1) | No | 0 | Only top band includes 100 |
| `grade_code` | VARCHAR(8) | No | � | A+, A, B+, B, C+, C, D, NG initially |
| `grade_point` | DECIMAL(6,2) | Yes | NULL | NULL for NG |
| `is_ng` | TINYINT(1) | No | 0 | NG classification |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (grading_policy_id,lower_percent); (grading_policy_id,grade_code).
- **Additional indexes:** none beyond PK/UQ and supporting FK indexes.
- **FK / delete behavior:** `(grading_policy_id) → grading_policies(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** 0 <= lower_percent < upper_percent <= 100; Boolean flags; upper_inclusive = 1 iff upper_percent = 100; is_ng = 1 iff grade_point IS NULL; non-NG point >= 0.
- **Contract:** Cross-row overlap/coverage must be validated under a policy lock. The initial D06 bands are recorded below, not seeded in this task.

### 31. `result_runs` — Results

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_class_id` | BIGINT UNSIGNED | No | � | Atomic all-section class processing scope |
| `run_no` | BIGINT UNSIGNED | No | � | Class-local revision number |
| `source_revision` | BIGINT UNSIGNED | No | � | Exact class source version |
| `configuration_revision` | BIGINT UNSIGNED | No | � | Configuration input revision |
| `roster_revision` | BIGINT UNSIGNED | No | � | Roster input revision |
| `grading_policy_id` | BIGINT UNSIGNED | No | � | Pinned policy revision |
| `calculation_version` | VARCHAR(40) | No | � | Implementation version, not mutable code name |
| `request_key` | CHAR(36) COLLATE utf8mb4_bin | No | � | Caller idempotency key |
| `status` | VARCHAR(12) | No | 'Running' | Running, Complete, Failed |
| `school_snapshot` | JSON | No | � | Name/address/logo reference/principal and template data at processing |
| `policy_snapshot` | JSON | No | � | Pinned policy and band content for reproduction |
| `input_manifest` | JSON | No | � | Verified submission IDs/revisions, roster/subject/identity revisions |
| `processed_by` | BIGINT UNSIGNED | No | � | Admin actor |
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
- **Predicates / invariants:** status IN ('Running','Complete','Failed'); rank_ready IN (0,1); Verification actor/time/source all NULL or all non-NULL; verification requires Complete.
- **Contract:** Complete inputs/outputs are immutable; verification is audited append-only metadata set once. A changed live source makes prior verification stale by comparison, without rewriting an existing publication. Retry Failed runs using the same idempotency identity; never duplicate Complete runs.

### 32. `student_results` — Results

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `result_run_id` | BIGINT UNSIGNED | No | � | Immutable processing revision |
| `exam_class_id` | BIGINT UNSIGNED | No | � | Participant/run scope alignment |
| `participant_id` | BIGINT UNSIGNED | No | � | Frozen exam participant |
| `identity_snapshot` | JSON | No | � | Student ID/name/symbol/class/section/roll/DOB required for historical marksheet |
| `applicable_max_total` | DECIMAL(14,2) | Yes | NULL | Exact denominator; NULL until processing completes |
| `obtained_total` | DECIMAL(14,2) | Yes | NULL | Exact numerator; absent applicable components contribute zero |
| `percentage_display` | DECIMAL(5,2) | Yes | NULL | Half-up 2-place display, NOT ranking input |
| `weighted_grade_sum` | DECIMAL(20,4) | Yes | NULL | Exact sum of grade_point * credit_hours |
| `credit_sum` | DECIMAL(14,2) | Yes | NULL | Applicable credit total |
| `gpa_display` | DECIMAL(6,2) | Yes | NULL | NULL if any applicable subject NG/incomplete |
| `result_status` | VARCHAR(12) | No | 'Incomplete' | Pass, NG, Incomplete, Invalid |
| `comparability_signature` | BINARY(32) | Yes | NULL | Deterministic digest of versioned canonical academic comparability snapshot, not editable cohort label |
| `rank_number` | INT UNSIGNED | Yes | NULL | Competition rank, service-generated only |
| `comparability_snapshot` | JSON | Yes | NULL | Canonical applicable subject/weight/max/pass/policy/calculation descriptor |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (result_run_id,participant_id); (id,participant_id); (id,result_run_id).
- **Additional indexes:** (result_run_id,comparability_signature,rank_number).
- **FK / delete behavior:** `(result_run_id,exam_class_id) → result_runs(id,exam_class_id)` DELETE RESTRICT, UPDATE RESTRICT; `(participant_id,exam_class_id) → exam_participants(id,exam_class_id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** result_status IN ('Pass','NG','Incomplete','Invalid'); Totals nonnegative; denominator > 0 when present; percentage_display NULL or BETWEEN 0 AND 100; NG/Incomplete/Invalid implies rank_number NULL; NG implies gpa_display NULL; rank_number NULL or >= 1; When both present: obtained_total <= applicable_max_total; weighted_grade_sum >= 0; credit_sum > 0; gpa_display >= 0; Complete Pass/NG has totals, positive denominator and percentage; NG has no final GPA; rank requires Pass and non-NULL comparability_signature.
- **Contract:** Absence contributes zero to aggregate numerator while remaining explicit absence in marks; include all applicable maxima in denominator. Complete NG displays percentage, never final GPA. Exact ratios drive ranking; comparability signature excludes section/student/marks, with canonical snapshot equality checked before grouping.

### 33. `subject_results` — Results

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `student_result_id` | BIGINT UNSIGNED | No | � | Parent participant result |
| `participant_id` | BIGINT UNSIGNED | No | � | Result/applicability alignment |
| `participant_subject_id` | BIGINT UNSIGNED | No | � | Applicable subject |
| `submitted_mark_id` | BIGINT UNSIGNED | No | � | Verified immutable mark source |
| `configuration_snapshot` | JSON | No | � | Subject code/name/maxima/pass limits/weight at processing |
| `subject_obtained` | DECIMAL(9,2) | Yes | NULL | Exact component aggregate; absent applicable components contribute zero |
| `subject_max` | DECIMAL(9,2) | No | � | Applicable maxima denominator |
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
- **Predicates / invariants:** subject_max > 0; component_passed IN (0,1); result_status IN ('Pass','NG','Incomplete','Invalid'); NG implies grade_point NULL; subject_obtained NULL or BETWEEN 0 AND subject_max.
- **Contract:** NG dominates if ANY applicable component fails/is absent OR the exact subject percentage is in NG band. Selected applicable optional subjects are required. Preserve raw threshold band separately for evidence; final grade NG has NULL grade_point. Absence contributes zero only to aggregates, not a stored numeric mark.

### 34. `publications` — Publication

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `exam_class_id` | BIGINT UNSIGNED | No | � | All-section class publication scope |
| `result_run_id` | BIGINT UNSIGNED | No | � | Complete verified immutable result run |
| `supersedes_publication_id` | BIGINT UNSIGNED | Yes | NULL | Previous authoritative publication |
| `published_by` | BIGINT UNSIGNED | No | � | Admin actor |
| `published_at` | DATETIME(6) | No | � | UTC publication |
| `reason` | VARCHAR(1000) | No | � | Initial publication or replacement reason |
| `template_version` | VARCHAR(40) | No | � | Frozen marksheet/document rendering contract |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (result_run_id); (id,exam_class_id).
- **Additional indexes:** (exam_class_id,published_at).
- **FK / delete behavior:** `(result_run_id,exam_class_id) → result_runs(id,exam_class_id)` DELETE RESTRICT, UPDATE RESTRICT; `(supersedes_publication_id,exam_class_id) → publications(id,exam_class_id)` DELETE RESTRICT, UPDATE RESTRICT; `(published_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** CHAR_LENGTH(TRIM(reason)) > 0.
- **Contract:** Immutable publication event and content linkage. Withdrawal/replacement reasons are audit_events, not deletions of result rows. exam_classes.current_publication_id is the sole authority. No second published-results payload table: results + school/policy/identity/config snapshots already provide the immutable document revision.

### 35. `result_lookup_keys` — Public access

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `publication_id` | BIGINT UNSIGNED | No | � | Current class publication |
| `student_result_id` | BIGINT UNSIGNED | No | � | Exact private result |
| `key_version` | VARCHAR(40) COLLATE utf8mb4_bin | No | � | Server key-ring identifier, never a secret |
| `lookup_digest` | BINARY(32) | No | � | Standard HMAC-SHA256 digest of canonical tuple |
| `identity_revision` | BIGINT UNSIGNED | No | � | Identity used for this lookup derivation |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (key_version,lookup_digest); (publication_id,student_result_id,key_version).
- **Additional indexes:** (publication_id); (student_result_id).
- **FK / delete behavior:** `(publication_id) → publications(id)` DELETE RESTRICT, UPDATE RESTRICT; `(student_result_id) → student_results(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** identity_revision >= 1.
- **Contract:** Derived replaceable current-only index, not an immutable academic record. Service verifies result run belongs to publication; current pointer and identity epoch are authoritative. Remove/repoint on withdrawal/replacement; keep old result history private. Key status/secret resides in server configuration/secret manager, not a new database key-vault table.

### 36. `result_access_grants` — Public access

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `session_id` | VARCHAR(255) COLLATE utf8mb4_bin | No | � | Server-side session binding |
| `token_digest` | BINARY(32) | No | � | Hash of random grant token; raw token stays in session |
| `publication_id` | BIGINT UNSIGNED | No | � | Granted current publication |
| `student_result_id` | BIGINT UNSIGNED | No | � | Only this student result |
| `student_id` | BIGINT UNSIGNED | No | � | Live identity revision check |
| `identity_revision` | BIGINT UNSIGNED | No | � | Identity epoch at issue |
| `grant_epoch` | BIGINT UNSIGNED | No | � | Class publication epoch at issue |
| `issued_at` | DATETIME(6) | No | � | UTC issue |
| `expires_at` | DATETIME(6) | No | � | Exactly 15 minutes after issue |
| `revoked_at` | DATETIME(6) | Yes | NULL | Explicit invalidation |
| `revoke_reason` | VARCHAR(100) | Yes | NULL | Sanitized reason |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (token_digest).
- **Additional indexes:** (session_id,expires_at); (expires_at); (publication_id); (student_id,identity_revision).
- **FK / delete behavior:** `(session_id) → sessions(id)` DELETE CASCADE, UPDATE RESTRICT; `(publication_id) → publications(id)` DELETE RESTRICT, UPDATE RESTRICT; `(student_result_id) → student_results(id)` DELETE RESTRICT, UPDATE RESTRICT; `(student_id) → students(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** expires_at > issued_at; service sets issued_at + 15 minutes; identity_revision >= 1; grant_epoch >= 1.
- **Contract:** Grant/result/student/publication joins are revalidated per request. Token and session must BOTH match; do not expose grants in URLs. Expired grants are deleted within 24 hours; this ephemeral cleanup is not academic-history deletion.

### 37. `marks_imports` — Imports and audit

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `batch_id` | BIGINT UNSIGNED | No | � | Target draft batch |
| `requested_by` | BIGINT UNSIGNED | No | � | Authorized admin or assigned teacher |
| `request_key` | CHAR(36) COLLATE utf8mb4_bin | No | � | Idempotent confirmation identity |
| `template_version` | VARCHAR(40) | No | � | Approved XLSX schema |
| `expected_draft_revision` | BIGINT UNSIGNED | No | � | Reject stale draft |
| `expected_configuration_revision` | BIGINT UNSIGNED | No | � | Reject stale limits/curriculum |
| `expected_roster_revision` | BIGINT UNSIGNED | No | � | Reject stale identities/participants |
| `metadata_snapshot` | JSON | No | � | Exam/class/section/subject and identity/template version manifest |
| `source_name` | VARCHAR(255) | No | � | Sanitized original filename, never used as storage path |
| `file_checksum` | BINARY(32) | No | � | Standard SHA-256 content checksum for audit/idempotency |
| `size_bytes` | INT UNSIGNED | No | � | At most 5,000,000 bytes (decimal MB) |
| `row_count` | SMALLINT UNSIGNED | No | 0 | At most 1000 student rows |
| `private_path` | VARCHAR(255) | Yes | NULL | Temporary original upload only |
| `validation_report_path` | VARCHAR(255) | Yes | NULL | Optional private temporary preview artifact |
| `status` | VARCHAR(12) | No | 'Uploaded' | Uploaded, Validated, Rejected, Applied, Expired, Cancelled |
| `outcome` | JSON | Yes | NULL | Counts/warnings/error codes; minimal IDs, no credentials |
| `applied_at` | DATETIME(6) | Yes | NULL | Atomic draft update completion |
| `delete_after` | DATETIME(6) | No | � | No later than uploaded creation + 24 hours |
| `cleaned_at` | DATETIME(6) | Yes | NULL | Original/preview artifacts deleted and paths cleared |
| `cancelled_by` | BIGINT UNSIGNED | Yes | NULL | Actor cancelling an un-applied import |
| `cancelled_at` | DATETIME(6) | Yes | NULL | UTC cancellation |
| `cancel_reason` | VARCHAR(500) | Yes | NULL | Optional cancellation explanation |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** (requested_by,request_key).
- **Additional indexes:** (batch_id,status); (delete_after); (file_checksum).
- **FK / delete behavior:** `(batch_id) → marks_batches(id)` DELETE RESTRICT, UPDATE RESTRICT; `(requested_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT; `(cancelled_by) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** size_bytes > 0 AND size_bytes <= 5000000; row_count <= 1000; status IN ('Uploaded','Validated','Rejected','Applied','Expired','Cancelled'); Cancelled requires cancelled_by and cancelled_at; cancellation cannot have applied_at.
- **Contract:** Cancel Uploaded/Validated only; Cancelled is terminal and never changes marks. Applied cannot be cancelled/undone by this workflow. Audit cancellation and clean private files no later than 24 hours. Metadata/checksum/outcome stay protected; no permanent original upload.

### 38. `audit_events` — Imports and audit

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Internal PK |
| `actor_id` | BIGINT UNSIGNED | Yes | NULL | Staff actor, NULL only for identified system action |
| `actor_kind` | VARCHAR(10) | No | � | Staff or System |
| `action` | VARCHAR(80) | No | � | Stable operation code |
| `entity_type` | VARCHAR(80) | No | � | Controlled entity vocabulary |
| `entity_id` | BIGINT UNSIGNED | Yes | NULL | Logical target; not a polymorphic enforced FK |
| `correlation_id` | CHAR(36) COLLATE utf8mb4_bin | No | � | Group bulk promotion/import/correction changes |
| `reason` | VARCHAR(1000) | Yes | NULL | Mandatory by operation contract |
| `before_data` | JSON | Yes | NULL | Minimal authorized before values |
| `after_data` | JSON | Yes | NULL | Minimal authorized after values |
| `occurred_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC immutable event time |
| `created_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC creation time |
| `updated_at` | DATETIME(6) | No | CURRENT_TIMESTAMP(6) | UTC last change; application updates |

- **PK:** (id). **UQ:** none beyond PK.
- **Additional indexes:** (entity_type,entity_id,occurred_at); (actor_id,occurred_at); (correlation_id).
- **FK / delete behavior:** `(actor_id) → users(id)` DELETE RESTRICT, UPDATE RESTRICT.
- **Predicates / invariants:** actor_kind IN ('Staff','System'); Staff requires actor_id.
- **Contract:** Append-only under application permissions. No password/hash/token/lookup tuple/secret or unnecessary DOB in audit. For current-account identity correction, record minimal changed facts under restricted access. Generic application/security logs are separate files/log service with 90-day retention, not this academic ledger.

### 39. `password_reset_tokens` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `email` | VARCHAR(255) | No | � | Framework PK email key |
| `token` | VARCHAR(255) | No | � | Framework reset-token hash, never plaintext password |
| `created_at` | TIMESTAMP | Yes | NULL | Framework issue timestamp |

- **PK:** (email). **UQ:** none beyond PK.
- **Additional indexes:** none beyond PK/UQ and supporting FK indexes.
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** common type/nullability and Boolean rules; additional business validation in services.
- **Contract:** Retain starter table, PK(email). Admin-controlled reset remains the approved workflow; do not enable public reset/registration just because this table exists. Expire unused tokens via framework cleanup.

### 40. `sessions` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | VARCHAR(255) COLLATE utf8mb4_bin | No | � | Framework session PK, opaque string |
| `user_id` | BIGINT UNSIGNED | Yes | NULL | NULL for public/guest session |
| `ip_address` | VARCHAR(45) | Yes | NULL | Framework request metadata; minimize/retain per privacy policy |
| `user_agent` | TEXT | Yes | NULL | Framework metadata |
| `payload` | LONGTEXT | No | � | Private server-side session data |
| `last_activity` | INT | No | � | Framework epoch seconds |
| `auth_version` | BIGINT UNSIGNED | Yes | NULL | Proposed authenticated-account revocation epoch |

- **PK:** (id). **UQ:** none beyond PK.
- **Additional indexes:** (user_id); (last_activity).
- **FK / delete behavior:** `(user_id) → users(id)` DELETE CASCADE, UPDATE RESTRICT.
- **Predicates / invariants:** Authenticated staff sessions require auth_version; guest sessions have NULL.
- **Contract:** Reuse Laravel database-session handler; add version support via middleware/session integration later. Match grant FK collation exactly. Disable/reset deletes user sessions and rotates auth_version/remember token atomically.

### 41. `cache` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `key` | VARCHAR(255) | No | � | Framework PK cache key |
| `value` | MEDIUMTEXT | No | � | Serialized private cache value |
| `expiration` | INT | No | � | Framework epoch seconds |

- **PK:** (key). **UQ:** none beyond PK.
- **Additional indexes:** (expiration).
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** common type/nullability and Boolean rules; additional business validation in services.
- **Contract:** Retain starter unchanged; PK(key). Cache must never become authority for marks, publication or access control.

### 42. `cache_locks` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `key` | VARCHAR(255) | No | � | Framework PK lock key |
| `owner` | VARCHAR(255) | No | � | Framework lock owner |
| `expiration` | INT | No | � | Framework expiry |

- **PK:** (key). **UQ:** none beyond PK.
- **Additional indexes:** none beyond PK/UQ and supporting FK indexes.
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** common type/nullability and Boolean rules; additional business validation in services.
- **Contract:** Retain starter; PK(key). Essential academic correctness uses MySQL transactions/constraints, not only cache locks.

### 43. `jobs` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Framework PK |
| `queue` | VARCHAR(255) | No | � | Queue name |
| `payload` | LONGTEXT | No | � | Private serialized job payload, avoid unnecessary PII |
| `attempts` | TINYINT UNSIGNED | No | � | Framework attempt count |
| `reserved_at` | INT UNSIGNED | Yes | NULL | Epoch seconds |
| `available_at` | INT UNSIGNED | No | � | Epoch seconds |
| `created_at` | INT UNSIGNED | No | � | Framework epoch seconds |

- **PK:** (id). **UQ:** none beyond PK.
- **Additional indexes:** (queue).
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** common type/nullability and Boolean rules; additional business validation in services.
- **Contract:** Retain starter unchanged; jobs are optional execution support, never independent business-state evidence.

### 44. `job_batches` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | VARCHAR(255) | No | � | Framework PK batch key |
| `name` | VARCHAR(255) | No | � | Batch display name |
| `total_jobs` | INT | No | � | Framework count |
| `pending_jobs` | INT | No | � | Framework count |
| `failed_jobs` | INT | No | � | Framework count |
| `failed_job_ids` | LONGTEXT | No | � | Serialized job IDs |
| `options` | MEDIUMTEXT | Yes | NULL | Framework options |
| `cancelled_at` | INT | Yes | NULL | Framework epoch |
| `created_at` | INT | No | � | Framework epoch |
| `finished_at` | INT | Yes | NULL | Framework epoch |

- **PK:** (id). **UQ:** none beyond PK.
- **Additional indexes:** none beyond PK/UQ and supporting FK indexes.
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** common type/nullability and Boolean rules; additional business validation in services.
- **Contract:** Retain starter unchanged; not an academic promotion or marks-submission batch.

### 45. `failed_jobs` — Laravel infrastructure

| Column | MySQL type | NULL? | Default / expression | Purpose |
| --- | --- | --- | --- | --- |
| `id` | BIGINT UNSIGNED | No | AUTO_INCREMENT | Framework PK |
| `uuid` | VARCHAR(255) | No | � | Framework unique job UUID |
| `connection` | TEXT | No | � | Queue connection name |
| `queue` | TEXT | No | � | Queue name |
| `payload` | LONGTEXT | No | � | Sensitive private job payload |
| `exception` | LONGTEXT | No | � | Sanitized private error details |
| `failed_at` | TIMESTAMP | No | CURRENT_TIMESTAMP | Framework failure timestamp |

- **PK:** (id). **UQ:** (uuid).
- **Additional indexes:** none beyond PK/UQ and supporting FK indexes.
- **FK / delete behavior:** none; archive academic masters, framework cleanup only for infrastructure.
- **Predicates / invariants:** common type/nullability and Boolean rules; additional business validation in services.
- **Contract:** Retain starter unchanged. Failed-job pruning and metadata redaction must align with 90-day security/application log policy; no credential/secret leakage in payloads.


## 6. Cardinalities, history and ERDs

A student has many immutable enrollment placement segments, at most one Active in a
session. Promotion/repeat target a new session; transfer closes the old segment and
creates a new one. Reusable class/section/subject masters recur via session offerings.
A class offering has one active cohort mode; closed cohorts and all old references
survive conversion. A teacher has many temporal assignments, one Active teacher per
cohort/subject. One staff account links at most one teacher; an activated Teacher
account must link exactly one profile.

An exam contains many class scopes, each with configured subjects and explicit
participants. A permanent student participates at most once per exam, not once per
enrollment segment. Participant-subject rows freeze applicable compulsory/selected
optional subjects. A subject/cohort has one marks batch, one draft entry per applicable
participant-subject, and many submission versions with immutable copied values.

A class scope has many result runs, each containing student and subject results.
One run has zero/one publication event; the class pointer selects zero/one authoritative
publication. Historical runs and snapshots are never overwritten. Public lookup rows
are replaceable derived indexes; session grants are short-lived, not academic records.

```mermaid
erDiagram
    users o|--o| teachers : account
    users o|--o{ audit_events : actor
    academic_sessions ||--o{ class_offerings : offers
    classes ||--o{ class_offerings : reused
    class_offerings ||--o{ cohorts : mode_guard
    sections o|--o{ cohorts : optional
    class_offerings ||--o{ subject_offerings : curriculum
    subjects ||--o{ subject_offerings : reused
    students ||--o{ enrollments : segments
    cohorts ||--o{ enrollments : scope
    students ||--o{ roll_allocations : owns
    cohorts ||--o{ roll_allocations : reserves
    roll_allocations o|--o{ enrollments : historical_roll
    enrollments ||--o{ enrollment_subject_choices : optional
    subject_offerings ||--o{ enrollment_subject_choices : selects
    teachers ||--o{ teacher_assignments : responsible
    cohorts ||--o{ teacher_assignments : scope
    subject_offerings ||--o{ teacher_assignments : subject
```

```mermaid
erDiagram
    academic_sessions ||--o{ examinations : session
    exam_types ||--o{ examinations : type
    examinations ||--o{ exam_classes : classes
    class_offerings ||--o{ exam_classes : aligns
    exam_classes ||--o{ exam_subjects : configures
    subject_offerings ||--o{ exam_subjects : curriculum
    exam_subjects ||--o| exam_schedules : interval
    exam_classes ||--o{ exam_participants : roster
    enrollments ||--o{ exam_participants : frozen
    exam_participants ||--o{ participant_symbols : history
    exam_participants ||--o{ participant_subjects : applicable
    exam_subjects ||--o{ participant_subjects : configured
    enrollment_subject_choices o|--o{ participant_subjects : evidence
```

```mermaid
erDiagram
    exam_subjects ||--o{ marks_batches : subject
    cohorts ||--o{ marks_batches : section_scope
    marks_batches ||--o{ marks_entries : drafts
    participant_subjects ||--o| marks_entries : one_current
    marks_batches ||--o{ marks_submissions : versions
    marks_submissions ||--o{ submitted_marks : immutable
    marks_entries ||--o{ submitted_marks : copied
    users ||--o{ marks_entries : author
    teacher_assignments o|--o{ marks_entries : original_assignment
    marks_batches ||--o{ marks_imports : imports
```

```mermaid
erDiagram
    grading_policies ||--o{ grading_bands : versioned
    grading_policies ||--o{ exam_classes : pins
    exam_classes ||--o{ result_runs : class_runs
    grading_policies ||--o{ result_runs : inputs
    result_runs ||--o{ student_results : results
    exam_participants ||--o{ student_results : history
    student_results ||--o{ subject_results : outcomes
    participant_subjects ||--o{ subject_results : applies
    submitted_marks ||--o{ subject_results : verified_source
    result_runs ||--o| publications : publishes
    publications o|--o| exam_classes : current
    publications ||--o{ result_lookup_keys : index
    student_results ||--o{ result_lookup_keys : candidate
    publications ||--o{ result_access_grants : binds
    student_results ||--o{ result_access_grants : own_result
    sessions ||--o{ result_access_grants : session
    users o|--o{ sessions : account
```

Redundant scope IDs exist only for composite FK alignment and are not independently
editable inputs. Username/email/code normalization duplicates and the alias table
are unnecessary and removed. School, roster identity, policy, subject configuration,
verified marks and result snapshots are justified historical evidence. Keep referenced
historical private asset versions; current profile/logo edits must not change old PDFs.
Reports/rank lists/exports need no duplicate result tables. Framework job batches are
not academic batches, and no algorithm-storage or room tables are introduced.

## 7. Grading and exact calculation contract

Initial owner-approved configurable scale (not a regulatory-compliance claim):

| Lower inclusive % | Upper % | Upper inclusive | Grade | Point |
| --- | --- | --- | --- | --- |
| 0 | 35 | No | NG | NULL |
| 35 | 40 | No | D | 1.60 |
| 40 | 50 | No | C | 2.00 |
| 50 | 60 | No | C+ | 2.40 |
| 60 | 70 | No | B | 2.80 |
| 70 | 80 | No | B+ | 3.20 |
| 80 | 90 | No | A | 3.60 |
| 90 | 100 | Yes | A+ | 4.00 |

Every applicable component must pass, including every selected applicable optional.
NG takes precedence if any component fails/is absent or the exact subject percentage
falls in the NG band. A high total cannot compensate. Keep raw threshold-band evidence
separate from the final NG override. NG has no grade point; any applicable NG means
no final GPA. Complete verified NG may publish and display percentage.

Absence contributes zero to aggregate numerator without converting the original
absence flag into a stored numeric mark. Missing remains distinct and blocks required
submission/publication. Percentage uses all applicable maxima, excludes inapplicable
subjects, and uses exact obtained/max ratios. GPA uses exact grade-point*credit sums
over applicable credit sums; equal weights yield the simple mean. Preserve exact
numerators/denominators and immutable input values. No floating-point classification
or comparison; round only final display HALF_UP to two places.

Comparability snapshot is a versioned, deterministically ordered descriptor of the
applicable global subject set, component maxima/pass marks, weights, grading-policy/
band semantics and calculation-contract version. Canonical JSON uses sorted subject
IDs and fixed-format decimal strings; preserve bytes alongside SHA-256 signature.
Do not include section, student identity, scores, rank or unrelated presentation
metadata. Compare descriptor equality before grouping matching signatures. Different
descriptors are separate comparable cohorts within the same session/exam/class.

Only complete Pass results rank; NG/incomplete/invalid/absent-failed never rank.
Actual Merge Sort later orders exact percentage descending, then exact GPA; ties
share competition ranks, e.g. 1,2,2,4,5. Canonical permanent Student ID orders equal
display rows only. No manual rank editing or Binary Search requirement is added.
Result Processing and HMAC-based lookup remain required and must be documented
honestly; ordinary B-tree access is not a custom O(1) hash-table implementation.

## 8. Separate lifecycle and immutable revision design

Exam normal path: Draft → Scheduled → In Progress → Marks Entry → Processing →
Completed → Archived. Batch: Pending → Draft → Submitted → Verified, or Submitted
→ Returned → Draft → a NEW submission. Submitted and Verified are locked. Admin
return requires reason. For exceptional correction of a Verified batch, preserve
the old verified submission/review as history; a controlled audited reopening creates
new draft/submission versions and invalidates affected current source verification.
No normal workflow edits immutable submitted values or a Complete result's content.

A class run is Running → Complete/Failed. Its separately recorded result verification
attests exact source/policy/config/roster revisions, not merely a prior marks review.
Only current Verified submission snapshots feed processing; perform whole-class
idempotent processing and ranking with a manifest of input IDs/revisions. Source
changes make unpublished verification stale by comparison. Keep prior evidence.

Publication is a new immutable event for a Complete, fully verified, source-current,
rank-ready class run. Under a class transaction recheck every included participant/
applicable subject/cohort, insert publication, atomically switch the current pointer,
rebuild accepted-key lookup entries, increment grant_epoch and audit. Complete NG is
publishable; missing/invalid/cohort-incomplete is not. No automatic publication.

Previous publication remains authoritative until explicit atomic replacement or
admin withdrawal with reason. A failed correction/reprocessing attempt never silently
unpublishes it. Withdraw sets current pointer NULL, removes current lookup entries,
bumps epoch and retains immutable old results/ranks/school/identity/policy snapshots.
Only current publication is public. Online/PDF/published reports/exports all pin its
same run/revision; student grants reveal only the student's result/rank.

## 9. Numbering, conversion and concurrency

Student ST000001…ST999999, Teacher TCH0001…TCH9999 and Examination
EXM000001…EXM999999 have distinct global counters. No resets/reuse; exhaustion fails
closed for a future owner-approved format expansion. Automatic symbols use the
exam's explicitly confirmed four-digit BS year and a six-digit annual GLOBAL sequence
across exams. First manual OR automatic allocation irrevocably locks that exam year.
Manual symbol normalization is uppercase ASCII letters/digits/hyphens, 1–30 chars;
all corrected symbols stay globally reserved forever.

Rolls are canonical positive numeric strings 1–9999, without zeros in front. Manual
new allocations below next_number are rejected; higher manual values permanently
skip intervening values and advance the counter. Automatic allocation never fills
old gaps. Reserve ownership per cohort/student; a returning owner may reference
their existing reservation, not perform a new lower allocation. No other student
can receive a retired roll in that cohort.

Lock/create unique sequence row safely, lock parent scope, increment and reserve
target identifier in one transaction. No MAX+1, overwrite, wrap or lost increments.
Unique target guards handle collisions with existing manual symbols; retry a bounded
whole transaction without weakening uniqueness. Use global kind/scope keys:
Student/Teacher/Examination='global'; Symbol='bs:YYYY'; Roll='cohort:ID'.

Mode conversion locks class offering/cohorts and affected active enrollments. Close
old active cohorts (conditional mode FK becomes NULL), switch section_mode, activate
new-mode cohorts and create controlled enrollment transfer segments atomically.
Never rewrite old cohorts, roll reservations or confirmed exam roster memberships.
No committed Active enrollment may point to a newly closed cohort. Historical exam
responsibility is not silently retargeted; assignment changes are explicit, audited
operations. Teacher interval overlap checks run under cohort/subject locks.

Protect last active Admin under the school singleton lock. Disable/reset rotates
auth_version/remember credentials and deletes staff sessions; middleware checks
live account status/version. Temporary passwords use established Laravel hashing,
mandatory first change, no plaintext storage/logging or public provisioning.

## 10. HMAC lookup and grant invalidation

Use standard HMAC-SHA256 with a separate server-side lookup secret, never a password
hash or unscoped app-key reuse. Only key version and digest are stored in the derived
index; key material/status stays in private server configuration. Canonical framed
input contains domain/version tag, stable selected examination ID, canonical symbol
and current corrected AD DOB. Preserve zeros; no independent symbol/DOB existence
responses or raw credential tuples in URLs/logs. HMAC index uses normal B-tree costs.

Recheck exact exam, included participant, current publication/result relationship,
live identity revision and grant epoch on every access. Identity correction increments
students.identity_revision, rekeys ALL current result indices for that student and
revokes prior grants in the same controlled transaction. Lookup uses corrected DOB;
historical published identity/DOB snapshot remains immutable, not compared as the
live credential. Withdrawal/replacement also invalidate grants immediately.

Rotate via versioned server key ring: stage new-key current-publication entries with
revision checks, retain old accepted version during coverage verification, activate
new reads/writes, then retire old version and prune old derived rows. Publication
changes maintain every accepted version atomically. Fail closed on stale/mismatched
scope; no secret stored in SQL.

A cryptographically random grant token is session-bound; persist only its digest,
session/result/publication/student IDs, identity_revision, grant_epoch and exactly
15-minute expiry. Recheck all guards at every result/PDF authorization. Clean expired
grants within 24 hours. No predictable public PDFs or superseded/unpublished access.

## 11. XLSX apply, cancellation and exports

Use XLSX only, 5,000,000 bytes and 1000 student rows. Reject formulas, cached-formula
cells, macros, external links, unsafe archive expansion/content, stale metadata,
duplicate/unknown/out-of-scope Student IDs and normalized name mismatch. IDs match
identity; names only validate it. Template metadata binds exam/class/cohort/subject,
roster/identity, config and draft revisions. Library choice remains future reviewed work.

Blank component cells preserve existing values; explicit zero updates zero. Blank
absence cells preserve current flags; native Boolean TRUE explicitly marks absent
and clears applicable stored marks, FALSE clears absence and leaves blank numeric
cells preserved/missing. Numeric values supplied with TRUE are inconsistent and
rejected. Missing roster rows warn, not reject. Partial valid input remains a draft;
only submission requires all applicable required components complete.

Preview privately, then confirmation locks/rechecks current permissions, state,
metadata and every supplied row. Apply all supplied valid changes or none; no automatic
submission or duplicate marks. Submitted/Verified batches reject import. Request
idempotency, metadata/checksum/outcome and per-marks audit persist; originals and
private preview artifacts are removed within 24h, not permanently retained.

Uploaded → Validated → Applied, or Rejected/Expired. Uploaded/Validated may become
Cancelled by their authorized actor/admin, recording actor/time and optional reason;
Cancelled is terminal and never changes marks. Applied cannot be cancelled as an
undo; later corrections use the normal audited draft workflow. Cleanup remains
required for every terminal/error/cancel state. Cancelled is not a new academic status.

Authorized marks/student/result/merit/academic-summary exports read existing normalized
data. Pin immutable publication revision for published exports and label unpublished
outputs. No separate export or original-file tables are necessary.

## 12. Retention and operational security

Use parameterized queries, Laravel auth/policies/CSRF/session protections, escaped
output, HTTPS, production debug off, least-privilege DB accounts and private artifacts.
Store UTC instants; interpret local input using Asia/Kathmandu and AD DATE values.
The observed local server session is SYSTEM/Nepal Standard Time; future application
connections must explicitly use UTC without changing the server globally in this task.

Excel/grant cleanup <=24h; application/security logs initially 90 days. Academic
audit/result/identity/asset retention is NOT automatically 90 days; no destructive
academic cleanup until its duration/legal policy is approved. Daily encrypted backups,
30-day/off-site retention, checkpoints before major migration/publication and monthly
restoration drills are required; RPO24h/RTO4h remain targets to measure, not proven recovery.

Dev/test/prod are separate. Synthetic tests only. Actual generated keys/CHECKs/FKs/
locks and concurrency must be tested on disposable MySQL, not inferred from SQLite
or read-only scalar probes. Targeted indexes need later EXPLAIN/workload verification.

## 13. Migration dependency order (no implementation)

1. Inspect applied schema/data in a separately authorized migration phase; do not
   recreate starter tables or reset records. Extend users (canonical username/email,
   role/revocation fields) and sessions safely with validated backfills; retain reset
   tokens/cache/jobs infrastructure. No login_identifiers migration.
2. school_profile, users extensions, teachers/students, sequences, audit; academic
   sessions/classes/sections/subjects, class_offerings/cohorts/subject_offerings,
   roll reservations, enrollments/choices/assignments. Create class_offering mode UQ
   before cohort conditional FK.
3. Policies/bands/types/exams; exam_classes without publication pointer FK; subjects/
   schedules/participants/symbols/applicability. Examination/student participant UQ
   and composite alignment must precede populated rosters.
4. Marks batches without current_submission FK; entries/submissions/submitted_marks;
   then add current-submission composite FK.
5. Result runs/student/subject results/publications; add current-publication composite
   FK last. Then lookup keys/grants/imports and required indices/CHECKs.
6. Verify all canonical data, capacity and relationships before NOT NULL/UQ upgrades.
   Self/cyclic FKs are late additions, never permanently disabled. Review reverse
   rollback order; no cascading academic delete shortcuts. No fixtures become
   production accounts or academic policy seeds without an approved implementation.

## 14. Final integrity responsibilities

PK/FK/UQ/generated mode guards and eligible same-row CHECKs enforce structural
integrity. A FK cannot prove teacher authority, enrollment timing, optional selection
semantics, component maxima, immutable content or publication readiness. Those are
explicit transaction invariants, detailed per constraint in B01.3. Use only standard
referenced PK/UQ keys; restrict_fk_on_non_standard_key stays ON.

CHECK predicates involving FK referential-action fields are assigned to locked
application invariants rather than assuming MySQL accepts them. This includes
reviewer/actor coupling; ordinary status/time/value predicates remain database checks.
No CHECK refers to AUTO_INCREMENT IDs, other tables, NOW(), variables or stored functions.
school_profile.id=1 is valid because that ID is NOT auto-increment.

## 15. Genuine remaining service-policy gates

Owner approval resolves all stated D01–D10 and recommended A01–A11 outcomes above.
Where the former question had no recommendation or value, do not invent one:

- Bulk promotion partial-success versus one all-or-nothing selection, retry reporting
  and operational batch-size policy still need explicit choice before that service.
  Schema preserves correlation/lineage and supports either contract.
- No exception list for reverse/skip exam lifecycle or staff role replacement was
  specified. Normal forward paths remain the only authorized paths; do not add
  bypass endpoints. B02.2 approves 24-hour temporary passwords and admin-controlled reset; no public recovery-token flow is introduced.
- Gender labels and final academic/audit/metadata/private-asset retention duration
  were not enumerated. Keep bounded gender text and no automatic academic purge;
  confirmed cleanup/log/backup periods already apply.
- Whether a roll must be assigned before roster confirmation/publication was not
  specified. Draft nullable roll references do not silently make it mandatory.

These are downstream workflow/privacy gates, not reasons to reopen settled code
formats, NG/optional/absence rules, sectionless mode, algorithm or comparability
requirements. No dependency or implementation is selected to bypass these gates.

## 16. Database integrity tests to execute later

Use disposable MySQL: concurrent active-session/enrollment/assignment guards; active
section-mode conversion/rollback; historical roster after transfers; same student
attempting a second exam participation; all composite FK negatives; username/email
namespace and canonical duplicates; code formats/exhaustion; forward-only roll/manual
and automatic symbol conflicts/year lock/permanent retirement; last-admin disable race.

Test zero/missing/absence, 2-place inputs, every grading boundary, NG precedence,
selected optional failure, complete-NG percentage/no-GPA, exact comparability manifests,
competition ranks and no section-based grouping. Exercise draft/submission/review
immutability, source invalidation, idempotent class runs, complete-cohort publication,
old-authoritative replacement/withdrawal rollback and identical PDF/report revisions.

Test XLSX partial/blank/zero/native Boolean semantics, unsafe content/limits/stale
versions, atomic apply/repeat/cancellation and cleanup. Test corrected-DOB lookup,
dual-key rotation, 15-minute grants, session/publication/identity invalidation, direct
PDF denial, privacy redaction and backup/restore targets. None executed in this task.

## 17. Documentation checks and boundary

Validate every dictionary column/type/default/nullability, PK/UQ/FK target/type,
generated mode guard, inventory/ERD name, source-of-truth decision and local reference.
UTF-8 and staged diff checks are required. These are documentation checks, not DDL,
migration or database-integrity tests. Local version and scalar SELECT observations
are read-only and do not prove future constraint enforcement. No migrations, models,
application/fixture changes, dependencies, schema/data writes or visual checks.
Task 1 is committed/pushed separately; B01.3 documentation follows, never implementation.


## Approved optional-zero confirmation amendment (2026-12-28)

Inventory remains 45 tables; approved column total is now 502 (previous 500 + 2). `exam_participants.optional_zero_confirmed_by` is nullable BIGINT UNSIGNED, indexed RESTRICT/RESTRICT FK to users; `optional_zero_confirmed_at` is nullable UTC DATETIME(6). `ck_participants_optional_zero` enforces paired NULL/non-NULL. No implicit confirmation or backfill. Admin explicit confirmation uses existing examination/roster revisions, reason, eligibility locks and transactional audit. Provisional choice/configuration/enrollment/reference-date changes invalidate confirmation; finalized values are immutable. Migration is additive and not applied to development data by tests.

## Approved lifecycle amendment — implementation contract

Owner approved B13's four-table architecture, two nullable offering bindings/revision and omission of a receipt table. Pre-migration review against L01–L30/E01–E07 confirms: configuration is explicit, scope-aligned and immutable on approval; SQL guarantees at most one final while sealing enforces exactly one; graph acyclicity remains locked service validation; missing bindings fail closed; no historical backfill/default rules. Existing append-only audit receipts plus the school singleton serialize durable retries; identical/conflicting/concurrent/rollback tests are mandatory. No receipt table is added. Exact dictionary: [B13](B13-SECURITY-AND-DEFERRED-OPERATIONS.md).

Current approved local inventory after this additive amendment: 49 application/infrastructure tables (50 including migration ledger), 525 columns excluding the ledger. This includes the previously approved two optional-zero-confirmation columns; no receipt/correction tables or default configuration records were added.
