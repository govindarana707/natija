# B03 Foundation Closure and B04 Preparation

## Verified baseline and closure decision

B03.2 implementation/documentation commit `28857e6fd7980b9e9c2d86ee4ab2e822a1eb6b6d` was local HEAD and matched origin/main at this review. B03.1 `4f8d80e` is its ancestor. Existing [coarse authorization](29-ROLE-BASED-AUTHORIZATION-FOUNDATION.md), [assignment scope](31-TEACHER-ASSIGNMENT-SCOPE-AUTHORIZATION.md) and [record reads](32-ACADEMIC-RECORD-AUTHORIZATION-FOUNDATION.md) reports support **closing B03 foundation only**.

Evidence is recorded, not rerun: B03.1 new scope cases 10 passed / 344 assertions, selected regressions 7 / 266; B03.2 combined record/assignment/matrix cases 22 / 820. These subsets overlap and must not be added as unique totals. Policies/scopes, denied unsupported actions, projected fields and session/ownership boundaries are verified infrastructure. Real academic routes, roster retrieval, mutations, downloads and bulk operations are not yet integrated. This closure is not full authorization completion, manual acceptance or production approval.

The [original roadmap](17-FRONTEND-FREEZE-BACKEND-HANDOFF.md) keeps its B04-B15 phase names/order. Module-specific authorization is a mandatory part of each functional vertical slice, rather than speculative permission grants before its services exist. Later owner approvals in [19](19-DATABASE-SCHEMA-AND-RELATIONSHIP-DESIGN.md)/[20](20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md) supersede historical pending decisions; do not reopen settled rules from the F16 baseline.

## Newly approved Teacher student-data policy

- Read only an authorized assigned roster, with current account/session/Teacher/assignment and matching academic/examination scope. No student account or unrestricted student search is introduced.
- Permit permanent Student ID (`student_code`), full name, roll number, class and section. Preserve identifier semantics: roll/symbol are scoped identifiers, not permanent student identity keys.
- Permit symbol number only in an explicitly authorized examination context. Class/roll/name knowledge alone does not grant symbol or historical symbol-registry access.
- Permit subject applicability and marks information only within the assigned scope, following that module's approved roster/applicability/state rules. Assignment to one subject does not grant other-subject marks or a general student history view.
- Deny student DOB, address, guardian details, personal phone, email and private photo paths. Unlisted student/result fields require their own approval; do not infer broader identity, merit or document access.
- Deny historical enrollment browsing and student identity/enrollment mutations by Teachers. Preserve the distinct rights for approved Admin operations and a Teacher's own official profile.
- Apply identical row/field restrictions to Excel, including hidden columns/sheets and preview/error outputs. Required non-secret template scope/revision metadata from the approved import contract is not an extra student-data permission.
- Revalidate permissions server-side on every request, including preview, export generation/download, import/apply and bulk actions. Recheck active account, auth_version, mandatory change, linked Teacher, effective assignment, scope, roster and applicability as relevant. A cached preview, old authorship or prior download URL is not authorization.

**Approval is not implementation:** the field-approval gap recorded at B03.2 is resolved at requirements level. Current raw Student/Enrollment Teacher reads remain denied. Authorized roster projections/positive reads and their negative field tests must be implemented with B05-B09 as applicable; no policy, field registry or endpoint was changed by this reconciliation. For exams, use the approved confirmed roster rather than demanding that the original enrollment is still Active after transfer.

## Deferred authorization: mandatory functional exit criteria

These requirements supplement every original domain/algorithm/test exit criterion; they do not replace them. Each module needs authorized positive cases and real-route/action negative cases before closure.

| Original phase | Required authorization and negative-test exit criteria |
| --- | --- |
| B04 Academic management | Admin-only state/reference-safe mutations; scoped Teacher reference reads. Test direct guest/Teacher mutation attempts, forged scope, duplicate identifiers, reference/archival protection and no raw-model field leakage. Do not grant all mutations merely because portal access is allowed. |
| B05 Students | Admin identity/enrollment services; only approved assigned roster projections for Teachers. Test other-session/class/cohort/student IDs, forbidden search/history/mutations, transfers/history preservation and absence of every denied student field in responses/errors. |
| B06 Teachers and assignments | Admin management, Teacher own official profile and effective scoped responsibility. Test cross-Teacher profiles, missing links, future/expired/inactive assignments, reassignment revocation, field projection and no original-authorship rewrite. |
| B07 Examinations | Correct exam/class/participant/subject context and approved roster/applicability; symbol access only with authorized exam scope. Test forged nested IDs, cross-exam/class/subject access, symbol access outside context and frozen-roster transfer cases. Admit-card/allocation extensions retain their approval gates. |
| B08 Marks entry | Assigned roster/subject and editable-state checks on every read/save/submit/correction. Test cross-Teacher/student/subject rows, revoked sessions, changed assignment/state between display and write, submitted locks and Returned flags that cannot bypass Completed/Archived restrictions. Keep approved field projections. |
| B09 XLSX import/export | Same roster/field restrictions as screen/API; authorize template, preview, apply, cancel and download. Test forged metadata/IDs, hidden private columns, wrong scope, stale permission/config/roster revisions, unsafe files, atomic apply and no automatic submission. Never expose an unscoped workbook as a convenience. |
| B10 Result processing | Admin-only processing with approved input/class/revision/readiness checks. Test Teacher processing attempts, mismatched sources and incomplete/stale inputs. Result-field reads need their own approved audience; a marks-entry grant is insufficient. |
| B11 Merit ranking | Approved merit cohort and audience; no implicit Teacher-wide merit access. Test unauthorized generation/full-list reads and cross-cohort disclosure in addition to Merge Sort/tie/comparability tests. |
| B12 Review and publication | Admin-only verification/publication/withdrawal/corrections; current verified revisions and atomic replacement. Test Teacher/direct/bulk attempts, stale/partial/unverified publication, revoked privileges and audited correction/history protections. |
| B13 Public results and PDF | Separate published-result/session-grant authorization and approved output projection. Test generic wrong lookup, unpublished/superseded results, direct PDF/forged grant IDs, expiry/revision/identity invalidation and other-student disclosure. Staff role alone grants no public-document bypass. |
| B14 Integrated security/quality | Audit all implemented routes, APIs, exports, downloads and bulk actions for role/scope/field leakage, IDOR, stale grants and mass assignment. Run the required integrated regression/security/recovery checks and separately approved manual review; framework-only tests do not close this phase. |
| B15 Release preparation | Require B14 evidence, explicit release/deployment approval, environment-specific authorization smoke checks, least privilege, session/cache/TLS/UTC configuration and reviewed migration/backfill/backup/restore/rollback plans. No default accounts or bypasses to make deployment pass. |

B03 framework/scopes may be tested against existing B01 models now; full HTTP/business-state enforcement is completed with each corresponding B04-B13 module. This avoids a dependency cycle while retaining every authorization obligation.

## Original B04 scope and readiness

B04 remains academic sessions, classes, sections, subjects and their approved relationships, with filters/pagination and archived/reference-safe CRUD. Academic groups require separate approval. Promotion/student workflows, teacher assignment CRUD, examinations, marks and ERP extensions are not B04 scope.

Dependencies are the existing B01 schema/models/contracts, completed B02 staff security and closed B03 foundation. Relevant settled O-01/O-02 outcomes are the approved single-school configuration, BS session labels with AD DATE storage, approved master/offering/cohort relationships and sectionless/history rules. Retain at most one Active session (zero is permitted during setup), valid AD ranges, unique canonical labels/names/codes, no fabricated section and no normal academic hard delete. Do not introduce a blanket non-active-session overlap ban.

Before lifecycle mutations, confirm any unspecified session transition/reopening, referenced label/date edit or closure prerequisites rather than inventing automatic activation/completion or propagation. Session switches use the school singleton lock and the approved lock order; mode conversions preserve cohort/enrollment/exam IDs and do not silently cancel/retarget assignments. Existing auth/backfill/first-admin/deployment protection remains.

Other genuine gates remain assigned to their dependent modules: bulk-promotion atomicity/retry/batch-size choice, unapproved exam lifecycle/role-replacement exceptions, gender vocabulary, final academic/audit/private-asset retention duration and whether roll allocation is mandatory before roster/publication readiness. None blocks the read-only B04 entry task. Never treat archive as permission to purge history.

## Proposed B04 micro-tasks — not started

1. **B04.1a (smallest): Admin academic-session read/list integration.** Connect the existing compact UI to authorized projected database reads with search, status filter and bounded pagination. Reuse B03 gates/query layer and existing auth/session/preview boundaries. Test Admin reads/filtering/pagination, forged inputs and guest/Teacher/disabled/revoked/mandatory-change denial using isolated data. No create/edit/status/archive writes.
2. **B04.1b: Create Planned sessions.** Add the approved default-state creation slice with canonical unique BS label, valid AD date range, server validation, authorization/audit and duplicate rejection. Do not implement activation as a side effect.
3. **B04.1c: Session edits/lifecycle.** Only after required transition/reference rules are confirmed, implement narrowly approved edits and serialized activation/completion/archive with history and concurrency tests.
4. **B04.2: Classes/sections and offerings/cohorts.** Use small read/create/edit/archive slices, canonical uniqueness and explicit sectionless/mode guards. Defer populated conversion/transfer behavior until its dependent enrollment rules are ready.
5. **B04.3: Subject catalog and offerings.** Add scoped read and approved catalog/configuration slices; protect referenced historical/examination data. No invented grading rules or optional-student applicability workflow.

No B04 implementation is authorized or performed by this plan. Current academic mutation policies stay denied until the corresponding guarded services/endpoints and tests are implemented.

## Work performed

Documentation only: approved policy amendments in 19/20, historical status clarification in 32 and this reconciliation. Git ancestry/remote verification plus documentation UTF-8/link/consistency and diff checks only; no tests rerun, browser checks, application/schema changes, database writes or deployment. Frontend freeze, backfill gate and unrelated work preserved. Stop before B04 implementation.
