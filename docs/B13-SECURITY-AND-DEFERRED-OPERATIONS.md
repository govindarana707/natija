# Lifecycle configuration — detailed proposal for final approval

Owner subsequently approved this dictionary and audit-backed idempotency. The additive schema is implemented and applied to verified local MySQL only. No configuration backfill or production mutation. L01–L30 and E01–E07 govern eligibility and readiness. The dictionary below records the approved design; the cumulative implementation record at the end distinguishes completed work from gates.

## Common storage

Four InnoDB tables, utf8mb4_0900_ai_ci. All IDs are BIGINT UNSIGNED; id is AUTO_INCREMENT PRIMARY KEY. Columns are NOT NULL unless marked NULL. All FKs are ON UPDATE RESTRICT / ON DELETE RESTRICT. All times are UTC DATETIME(6). Header IDs identify immutable configuration versions; no redundant version-number sequence or global current-version table is needed.

## 1. progression_policies

Purpose: reusable, explicitly approved progression graph versions.

| Column | SQL type/default |
|---|---|
| id | BIGINT UNSIGNED AUTO_INCREMENT |
| approved_by | BIGINT UNSIGNED NULL |
| approved_at | DATETIME(6) NULL |
| created_at | DATETIME(6) DEFAULT CURRENT_TIMESTAMP(6) |

- FK fk_progression_policies_approver: approved_by → users(id).
- Index ix_progression_policies_approver(approved_by).
- CHECK ck_progression_policies_approval: (approved_by IS NULL) = (approved_at IS NULL).
- CHECK ck_progression_policies_time: approved_at IS NULL OR approved_at >= created_at.
- A NULL approval is construction state inside one transaction only; no committed draft workflow is proposed. Failed approval rolls back the whole version.

## 2. class_progression_rules

Purpose: explicit source-class mapping within one immutable graph.

| Column | SQL type/default |
|---|---|
| id | BIGINT UNSIGNED AUTO_INCREMENT |
| progression_policy_id | BIGINT UNSIGNED |
| class_id | BIGINT UNSIGNED |
| next_class_id | BIGINT UNSIGNED NULL |
| is_final_class | TINYINT UNSIGNED; no default |

- UQ uq_class_progression_rules_scope(progression_policy_id,class_id).
- FK fk_class_progression_rules_policy: progression_policy_id → progression_policies(id).
- FK fk_class_progression_rules_class: class_id → classes(id).
- FK fk_class_progression_rules_next: next_class_id → classes(id).
- Composite FK fk_class_progression_rules_successor(progression_policy_id,next_class_id) → class_progression_rules(progression_policy_id,class_id). Every successor must have a rule in the same version. NULL is intentional for explicitly final classes.
- Indexes ix_class_progression_rules_class(class_id), ix_class_progression_rules_next(next_class_id), ix_class_progression_rules_successor(progression_policy_id,next_class_id). Scope UQ covers the policy FK.
- CHECK ck_class_progression_rules_final: is_final_class IN (0,1).
- CHECK ck_class_progression_rules_target: (is_final_class=1 AND next_class_id IS NULL) OR (is_final_class=0 AND next_class_id IS NOT NULL).
- CHECK ck_class_progression_rules_self: next_class_id IS NULL OR next_class_id <> class_id.

Atomic approval validates the entire supplied graph for cycles and eligible destinations before inserting leaves first. MySQL CHECK cannot enforce graph acyclicity. The UQ prevents conflicting source mappings; the target CHECK prevents final/successor conflicts. No inference from names/order/IDs, no skipped-class default, and no invented restriction to one final class school-wide.

## 3. year_end_plans

Purpose: versioned required-examination set for an exact session/class offering.

| Column | SQL type/default |
|---|---|
| id | BIGINT UNSIGNED AUTO_INCREMENT |
| class_offering_id | BIGINT UNSIGNED |
| approved_by | BIGINT UNSIGNED NULL |
| approved_at | DATETIME(6) NULL |
| created_at | DATETIME(6) DEFAULT CURRENT_TIMESTAMP(6) |

- UQ uq_year_end_plans_scope(id,class_offering_id), required for aligned child/binding FKs.
- FK fk_year_end_plans_offering: class_offering_id → class_offerings(id).
- FK fk_year_end_plans_approver: approved_by → users(id).
- Indexes ix_year_end_plans_offering(class_offering_id), ix_year_end_plans_approver(approved_by).
- CHECK ck_year_end_plans_approval: (approved_by IS NULL) = (approved_at IS NULL).
- CHECK ck_year_end_plans_time: approved_at IS NULL OR approved_at >= created_at.

Multiple immutable versions per offering are permitted. Offering-only uniqueness would incorrectly prevent versioning.

## 4. year_end_plan_exams

Purpose: normalized explicit required memberships, with one designated final member. Every member is required; no redundant required flag.

| Column | SQL type/default |
|---|---|
| id | BIGINT UNSIGNED AUTO_INCREMENT |
| year_end_plan_id | BIGINT UNSIGNED |
| class_offering_id | BIGINT UNSIGNED |
| exam_class_id | BIGINT UNSIGNED |
| is_final | TINYINT UNSIGNED; no default |
| final_plan_id | BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN is_final=1 THEN year_end_plan_id ELSE NULL END) STORED |

- UQ uq_year_end_plan_exams_member(year_end_plan_id,exam_class_id).
- UQ uq_year_end_plan_exams_final(final_plan_id): at most one final per version; nonfinal NULLs do not conflict.
- CHECK ck_year_end_plan_exams_final: is_final IN (0,1).
- Composite FK fk_year_end_plan_exams_plan(year_end_plan_id,class_offering_id) → year_end_plans(id,class_offering_id).
- Composite FK fk_year_end_plan_exams_scope(exam_class_id,class_offering_id) → exam_classes(id,class_offering_id). Existing uq_exam_classes_2 supplies the candidate key. Existing examination-class FKs already align session and class offering.
- Indexes ix_year_end_plan_exams_plan(year_end_plan_id,class_offering_id), ix_year_end_plan_exams_scope(exam_class_id,class_offering_id).

class_offering_id is a necessary composite-scope anchor, not an independent editable value. No duplicate examination/session/name columns.

Exactly one final requires more than uniqueness: approval must lock the parent, require a nonempty member set with SUM(is_final)=1 and seal it atomically. Proposed sealing trigger independently checks this count before header approval. MySQL has no deferred cross-table CHECK; a UQ alone guarantees only the maximum. Member-change triggers prevent insertion/update/deletion after sealing. Lifecycle consumers reject unapproved versions.

## Existing class_offerings amendment

| Column | SQL type/default |
|---|---|
| progression_policy_id | BIGINT UNSIGNED NULL |
| year_end_plan_id | BIGINT UNSIGNED NULL |
| lifecycle_configuration_revision | BIGINT UNSIGNED NOT NULL DEFAULT 1 |

- FK fk_class_offerings_progression(progression_policy_id,class_id) → class_progression_rules(progression_policy_id,class_id); index ix_class_offerings_progression(progression_policy_id,class_id).
- FK fk_class_offerings_year_end(year_end_plan_id,id) → year_end_plans(id,class_offering_id); index ix_class_offerings_year_end(year_end_plan_id,id).
- CHECK ck_class_offerings_lifecycle_revision: lifecycle_configuration_revision >= 1.

Bindings are independently nullable. Completion requires a required-exam plan but does not certify graduation; promotion/graduation additionally require the explicit graph rule. NULL never implies approval. Existing rows remain valid with NULL bindings. Revision 1 is a concurrency token only, not historical approval evidence.

## Approval, immutability and history

One Admin transaction locks school singleton and actor, affected offerings in ID order, checks expected binding revisions, validates the complete supplied configuration, creates an unsealed header and children, seals using one server UTC timestamp, binds the version, increments offering revision and records audit. No unapproved header can be bound or consumed. Configuration approval is explicit; migrations never provision it.

Proposed database guards: approved header UPDATE/DELETE denied; unsealed header permits only one approval transition with other fields unchanged. Child insert/update/delete triggers lock the parent and reject changes after approval, preventing a concurrent insertion from racing with sealing. Year-end header sealing checks exactly one final. Progression cycle detection remains a locked service check, not a claimed database CHECK. Restrict direct configuration writes to the approved service path.

Versions are immutable immediately on approval, stronger than once referenced. Proposed binding rule: an audited revision-checked rebind is allowed only before the first relevant year-end decision. Afterwards ordinary rebinding fails closed pending an approved correction workflow. Transfer/withdrawal does not freeze an unrelated year-end configuration. These binding rules are enforced by the approved configuration service; referenced decisions cannot be rewritten through ordinary configuration management.

Lifecycle audit snapshots retain exact policy/plan IDs, source/result revisions and source/destination enrollment IDs. Later versions cannot rewrite prior decisions. No historical backfill or interpretation from current configuration.

Lock order: school singleton → actor → students ascending → sessions ascending → offerings/cohorts ascending → enrollments/roll scopes ascending → examination/class/marks/result/publication locks in existing service order → receipt/audit. Approval shares the same singleton lock. Revalidate eligibility, revisions, configuration, publication authority and allocations inside the transaction. One invalid row rejects the entire bulk batch (maximum 100); previews are not readiness evidence.

## Durable idempotency: approved audit-backed implementation

Enrollment state/revisions alone cannot reconstruct a lost successful response. However, existing append-only audit_events plus the already-required school singleton lock can safely provide immutable successful-operation receipts without a new table.

Approved protocol, implemented with transactional audit receipts:

1. Require Admin authentication, request UUID and canonical signed preview. Under singleton/actor locks, query actor_id + fixed action enrollment.lifecycle_applied + correlation_id=request UUID. The existing correlation_id index bounds lookup; no new audit index is necessary.
2. Receipt after_data contains canonical request fingerprint, operation, configuration/source/result revision IDs and outcome source/destination enrollment IDs. Include reason/confirmation in the fingerprint; do not duplicate names, DOB, contacts, credentials or full student records.
3. Same actor/key/fingerprint returns the exact committed outcome before allocating again. Different payload for the same actor/key returns conflict. Reauthorize retries; never reveal another actor's outcome. A changed source status after success must not cause duplicate allocation on an identical retry.
4. Receipt, individual audit events, enrollments and roll reservations commit together. Individual actions differ from the fixed receipt action while sharing correlation_id. Parent entity is AcademicSession with the actual source-session ID, not a fabricated batch PK. Failures roll everything back, leaving no success receipt.
5. Singleton serialization makes lookup-and-insert atomic despite the absence of a composite audit UQ. Preserve this protocol across all lifecycle writers. Existing RESTRICT actor FK and append-only UPDATE/DELETE triggers preserve receipts. Retain receipts permanently rather than treating them as purgeable operational logs.

This reuses immutable evidence, not a mutable JSON job registry. Required tests: concurrent identical requests allocate once, conflicting reuse rejects, lost-response retry reproduces outcome, audit failure rolls back all students/rolls, unauthorized retry fails. If future writers bypass the singleton or retention allows receipt deletion, require a dedicated uniquely keyed receipt table before that change. Neither change is proposed here.

## Migration / rollback plan, after final approval only

1. Create progression headers/rules and constraints.
2. Create year-end headers/members and constraints.
3. Add nullable offering bindings/revision, indexes/FKs/CHECK and sealing/immutability triggers.

Use dependency-ordered migrations; preflight existing candidate keys and constraint names. MySQL DDL implicitly commits: test partial-failure recovery rather than claiming atomic DDL. No seeds, default configuration, historical backfill or enrollment changes. Features fail closed until explicit approved configuration exists.

Rollback drops offering triggers/FKs/indexes/new columns before children, then headers. Refuse rollback if any approved configuration, binding or lifecycle receipt references it; never erase history to make rollback pass. Empty disposable-schema rollback/remigration only; populated deployments require reviewed forward repair and backup.

Planned isolated MySQL 8.4.3 coverage: migration/rollback/remigration, legacy NULL bindings, cross-offering/session rejection, duplicate members/finals, missing-final sealing rejection, self/cycle rejection, sealed immutability, stale binding revisions, two-connection approval/retry races and bulk rollback. These are acceptance criteria, not executed tests or approved implementation yet.

## Remaining gates / independent work

- L16/L25 schema and supported readiness are implemented. Year-end operations still fail closed until an Admin explicitly approves the source offering configuration. Configuration alone never proves readiness.
- L27–L29 historical activation/applicability requires consistent persisted evidence. Finalized evidence applies to its specific exam only; terminal status, roll, marks and missing choices are not evidence.
- Transfer cutover is now approved and implemented: source ends yesterday / destination starts today, Kathmandu date; sources starting today are rejected. Frozen examination history and rolls remain unchanged. Active optional-choice carryover remains gated.
- Processed/published correction cases and curriculum/cohort historical cutovers require their own approved state/mapping contracts. L14–L30 does not approve them. E01–E07 does not permit Archived reopening/replacement.
- Closure now enforces the approved native L30 conditions. Any future correction-case implementation must integrate unresolved-case readiness before its writes are enabled; configuration cannot bypass E-state readiness.
- Composer remediation completed separately with a clean audit; see B14, including the subsequently discovered CommonMark advisory.
- Both authorized local pending migrations were applied after isolated tests. Dedicated local lookup-key configuration is now valid; no key material was displayed or committed.

Final owner approval was received for the exact four-table architecture/bindings/revision and audit-backed retries without a fifth table. No correction-case schema approval is implied.

### Proposed trigger inventory

- progression_policies: trg_progression_policies_seal (BEFORE UPDATE; only NULL approval → paired approval), trg_progression_policies_no_delete (BEFORE DELETE; reject sealed).
- class_progression_rules: trg_class_progression_rules_insert / _update / _delete (BEFORE respective event; lock header, reject sealed; updates may not change parent).
- year_end_plans: trg_year_end_plans_seal (BEFORE UPDATE; approval transition plus exactly-one-final count), trg_year_end_plans_no_delete (BEFORE DELETE; reject sealed).
- year_end_plan_exams: trg_year_end_plan_exams_insert / _update / _delete (BEFORE respective event; lock header, reject sealed; updates may not change parent).
- class_offerings: trg_class_offerings_lifecycle_bindings (BEFORE UPDATE; changed binding requires approved referenced headers and revision OLD+1; unchanged bindings must retain revision). Initial non-NULL insert bindings must be checked by trg_class_offerings_lifecycle_insert. The service additionally enforces historical decision gates and Admin authority; triggers do not substitute for authorization.

No configuration children or approvals are silently inserted by these guards. Header insertion must start with both approval fields NULL (corresponding BEFORE INSERT guards trg_progression_policies_insert and trg_year_end_plans_insert), preventing a direct already-sealed empty version from bypassing approval checks. All guards are part of the proposed amendment, not installed triggers.


## Cumulative implementation / release gates

- Schema: four normalized configuration tables, nullable offering bindings/revision, scope constraints, conditional final uniqueness, explicit sealing and immutable versions. Admin approval UI is at /admin/lifecycle-configuration. Configuration rows are never auto-created by migrations.
- Enrollment: Admin preview/confirmation at /admin/enrollment-lifecycle; same-session transfer, new-session promotion/repetition, completion/graduation and atomic promotion batches up to 100. Passing final and explicit graph/final-class configuration enforced where required; completion does not certify passing. Academic outcomes remain enrollment statuses; the Active/Archived student master is not automatically recategorized as a new outcome. Source/end/destination dates, permanent IDs, historic rolls and frozen rosters/results are preserved. No destination optional-choice inference/copying.
- Durable retry proof: existing append-only audit receipts, school-singleton lock, canonical request fingerprint and deterministic outcome. Separate PHP workers exercise overlapping identical requests, waiting and one committed outcome; conflicting reuse, failed receipt audit, stale revisions, no duplicate rolls and whole-batch rollback are tested. No separate receipt table/index added.
- E01/E02 and L30: current separately Verified/Published complete class results and authoritative source/configuration/ranking are rechecked; period end, Pending/Active enrollment resolution and all examination resolution gate closure. Archival needs a Closed session and fresh manual backup attestation. No automatic, backward or skipped transitions. Completed/Archived withdrawal revokes indexes/grants without rewriting status or history; Archived withdrawal requires incorrect/unauthorized/privacy category. Archival alone preserves public lookup/PDF authority.
- Identity correction: current corrected DOB rekeys authoritative lookup digests and revokes student grants atomically, increments source/identity revisions and preserves frozen printed result identity. Missing keys fail closed. Archived history remains behind exceptional-recovery approval.
- Key rotation: /admin/lookup-keys stages/verifies accepted-version coverage, detects replacement of a secret under an existing label, prunes retired indexes only after coverage validation, revokes affected grants and records labels/counts only. No web endpoint accepts/displays secrets.
- Local operation: target verified as loopback MySQL 8.4.3 natija, UTC +00:00, InnoDB; 50 tables including migration ledger, 525 columns excluding it. Existing user/school/student/enrollment/teacher counts remained unchanged during both migrations. Dedicated local secret generated privately; .env stays ignored. No production changes or automatic academic setup.
- Cleanup: both private-import and expired-grant jobs scheduled hourly UTC, with overlap locks expiring in 15 minutes. Grant deletion uses microsecond UTC precision; import cleanup uses the existing approved lifecycle/private-storage rules.
- Deferred: processed/published marks correction, controlled invalidation/reprocessing and replacement publication remain blocked pending [B15 correction contract](B15-CORRECTION-CONTRACT-PROPOSAL.md) and necessary schema approval. Existing immutable Verified headers are never returned/edited by a bypass. Archived correction/replacement/reopening remains forbidden. Ambiguous historical activation/optional evidence, optional-choice carryover, historical curriculum/cohort cutovers and unsupported reentry remain fail closed.

### Production operations, instructions only

Configure the host scheduler to run the approved PHP binary with `artisan schedule:run` from the project directory every minute, under a least-privilege service account. Use a persistent database/shared atomic cache for overlap locks. Monitor job duration (below the 15-minute lock lease), failures and last-success timestamps; ensure private imports are removed within their approved deadline. Expired grants are rejected immediately on access even before hourly removal. No production scheduler or cleanup execution was installed by this work.

For rotation, privately add a new independent random key under a new version label alongside the old key; stage and verify all current-publication indexes. Reload all processes consistently before switching active_version or pruning. After verification, retain only accepted keys and prune via the Admin action. Never replace bytes under an existing version, reuse APP_KEY, expose keys in URLs/logs, or commit .env. Keep a private operational rollback copy until retirement is proven. Missing/invalid rings fail closed.

Deployment still requires separately reviewed backup/restore and migration execution: encrypted backups with restricted/offsite storage, recovery objectives and retention approved by the owner, isolated restore testing including triggers and binary digests, and evidence for actual pre-publication/archive checkpoints. Manual attestation is not automated verification. Do not place backup credentials/contents in audit references. Automated backup verification, production recovery acceptance and manual PDF/visual acceptance remain release blockers; none is claimed executed.


### Executed verification

Twenty distinct focused Laravel/MySQL tests passed across affected runs: configuration schema (3), configuration UI/authorization (2), enrollment lifecycle (4), terminal examination (2), session closure (2), lookup maintenance (3), existing identity-correction regression (4). Only failed or subsequently affected cases were rerun. Two-worker identical retry waits on the singleton and returns the same committed response; conflicting reuse and injected audit failures leave no duplicate allocations/partial batches. Additional focused assertions prove a second distinct final examination is rejected and Teacher access to lookup maintenance is forbidden.

Production Vite build passed. Affected PHP syntax, seven compiled Blade templates, UTF-8 and Pint/diff checks passed. Read-only route/scheduler inspection confirmed protected entry points and both hourly UTC cleanup jobs. Final local check: zero pending migrations, one valid key version, zero automatically provisioned progression/year-end versions. No browser checks or routine full regression. Manual PDF/layout acceptance and production scheduler/backup/restore work were not performed.
