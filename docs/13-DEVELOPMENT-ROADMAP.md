# NATIJA — Development Roadmap

**Document:** 13-DEVELOPMENT-ROADMAP.md\
**Status:** Frontend accepted at F16; backend roadmap remains a proposal, not implementation authorization\
**Method:** Incremental, feature-by-feature development (Agile)\
**Baseline:** Laravel, MySQL, Blade/HTML/CSS/JavaScript, Bootstrap and Laravel-DomPDF; exact versions pending O-11.

## F16 — Backend handoff checkpoint

The frontend is frozen as an owner-accepted mock preview baseline at
`v0.1.0-frontend`. The application revision is `e97e625`; the tag includes the
subsequent documentation-only freeze commit. B01 has not started.

Use [17-FRONTEND-FREEZE-BACKEND-HANDOFF.md](17-FRONTEND-FREEZE-BACKEND-HANDOFF.md)
for the dependency-ordered B01–B15 backend plan, acceptance checks and unresolved
rules. Security and authorization are cross-cutting requirements, not deferred to
the final audit. Preserve the existing Blade/Bootstrap design and original project
scope. No backend implementation, new dependency or deployment is authorized by this
record. Owner approval of F16 is frontend acceptance, not approval of school policies.

The original phase-numbered plan below remains planning history. Its "not started /
unverified" foundation/UI entries predate the verified frontend work; see the F16
checkpoint in 14-PROJECT-STATUS.md. The algorithm-selection claims below conflict
with AGENTS.md's proposal baseline and require explicit reconciliation before
algorithm-dependent work; do not infer approval from their inclusion here.

## 1. Purpose and authority

This roadmap converts the NATIJA requirements into dependency-ordered implementation increments. It follows the phase numbering in AGENTS.md. The SRS, business rules, role matrix, architecture, database design, workflow, algorithms, UI/UX, page inventory, security and testing specifications govern each increment. A proposed extension is not an approved requirement merely because it appears in a phase. Resolve conflicting documents with the owner before implementing affected behavior.

The owner's latest selected DSA algorithms are Hashing, Merge Sort and Binary Search. Result calculation remains a functional service, not a fourth selected DSA algorithm. Reconcile older documentation with 08-ALGORITHMS.md before affected implementation; preserve the original proposal and obtain approval for academic report revisions.

## 2. Development operating contract

- Inspect the actual repository, Git status, environment and existing work before editing. Do not assume a blank repository or overwrite unrelated changes.
- Start one approved feature at a time. Record requirement IDs, applicable decisions, affected pages, schema changes, authorization and acceptance tests before implementation.
- Deliver a vertical slice: migration/model where needed, service, validation, policies, routes, Blade UI, interaction states and tests. Do not build disconnected mock screens and claim functionality.
- Use synthetic fixtures and a separate test database. Verify the database target before any destructive test or migration command. Never reset live data.
- Keep commits focused; report changed files, actual commands, exit codes, results and limitations. Do not push or deploy without explicit authorization.
- Stop at the phase gate for owner review. Independent approved tasks may proceed around a blocked decision only with explicit scope and no invented business policy.

## 3. Phase overview

| Phase | Deliverable | Prerequisite | Status |
|---|---|---|---|
| 00 | Planning and decision reconciliation | None | In progress |
| 01 | Laravel foundation | 00 foundation gate | Not started / unverified |
| 02 | Staff authentication and authorization | 01 | Not started / unverified |
| 03 | Academic setup | 02 | Not started / unverified |
| 04 | Students, teachers and assignments | 03 | Not started / unverified |
| 05 | Examinations and participation | 04 | Not started / unverified |
| 06 | Marks management | 05 | Not started / unverified |
| 07 | Result calculation and Binary Search | 06 | Not started / unverified |
| 08 | Merge Sort merit ranking | 07 | Not started / unverified |
| 09 | Review, approval and publication | 08 | Not started / unverified |
| 10 | Hashing lookup, public portal and PDF | 09 | Not started / unverified |
| 11 | Integrated quality and security audit | 10 | Not started / unverified |
| 12 | Deployment preparation and academic evidence | 11 | Not started / unverified |

```mermaid
flowchart TD
 P0[00 Planning] --> P1[01 Foundation] --> P2[02 Auth] --> P3[03 Academic setup] --> P4[04 Students and teachers] --> P5[05 Examinations] --> P6[06 Marks] --> P7[07 Calculation and Binary Search] --> P8[08 Merge Sort] --> P9[09 Publication] --> P10[10 Hashing and public portal] --> P11[11 Quality audit] --> P12[12 Release preparation]
```

## 4. Phase 00 — Planning and documentation

Complete the planned 16 files (AGENTS.md, 01–14 and README.md). Record approval status and unresolved O-01 through O-14 decisions in 14-PROJECT-STATUS.md. Reconcile Binary Search references in AGENTS.md, overview, SRS, architecture, workflow and database documentation as applicable. Confirm core versus optional features, local environment and repository location. No application implementation is authorized by this document alone.

**Exit gate:** documentation reviewed, foundation scope and O-11 agreed, conflicts recorded/resolved for the next phase, owner authorizes Phase 01. Later policy decisions may remain pending with explicit dependent gates.

## 5. Phase 01 — Laravel foundation

**Dependencies:** Phase 00 foundation gate; O-11.

Establish the repository and supported PHP/Laravel/MySQL/Composer versions; verify required extensions and local server. Use the agreed XAMPP or other explicitly approved local environment. Create or inspect Laravel project, environment example, ignored secrets, database connection, separate testing configuration and dependency lockfiles. Establish shared Blade layout, Bootstrap assets, error pages, baseline accessibility and test runner. Avoid premature domain migrations or placeholder dashboard statistics.

**Acceptance:** clean setup instructions work; application boots; database connectivity and test isolation verified; baseline tests pass; no credentials tracked; Git diff reviewed. Record actual versions and commands.

## 6. Phase 02 — Authentication and authorization

**Dependencies:** Phase 01; relevant O-10/O-11 security decisions.

Implement staff accounts, admin and teacher roles, login/logout, session regeneration, CSRF, rate limiting and disabled-account handling. Define middleware, policies and record-level authorization patterns. Provision the initial administrator through a controlled process without default shared credentials. Public students do not require staff accounts. Implement login and minimal role-specific shells, with only working navigation.

**Acceptance:** valid/invalid login, logout, session rotation, role isolation, direct URL denial, disabled account and rate limit tests. Verify no sensitive information in errors or logs. Do not expose staff registration publicly.

## 7. Phase 03 — Academic setup

**Dependencies:** Phase 02; O-01/O-02.

Implement academic sessions, classes, sections, subjects, academic groups and group-subject relationships using approved constraints. Deliver list/create/edit screens and safe archival behavior. Enforce uniqueness, valid relationships and restrictions on changes to referenced academic records. Do not silently delete historical data.

**Acceptance:** authorized CRUD, invalid relationships, duplicate rejection, historical reference protection, filters, pagination and accessible form feedback. Verify MySQL constraints, not only application validation.

## 8. Phase 04 — Students, teachers and assignments

**Dependencies:** Phase 03; O-02, O-03 for roll allocation, O-10 for staff search.

Implement permanent student identity, DOB handling, session-specific enrollment, teacher profiles and class/subject assignments. Separate student identity from roll number. If approved, implement manual/automatic roll allocation, sequence locking, conflict handling and audited corrections. Provide staff search within approved scope. Preserve previous enrollment history where approved. Teacher account and profile changes must not create orphan assignments.

**Acceptance:** valid enrollment, duplicate/conflicting roll rejection, concurrent allocation (conditional), historical record preservation, teacher assignment scope and unauthorized search denial. Verify all related forms and tables.

## 9. Phase 05 — Examination management

**Dependencies:** Phase 04; O-04/O-14; O-05 for admit cards; O-06 for component configuration.

Implement examinations, academic cohorts, exam subjects/components, scheduling, participant registration and symbol association. Validate participant eligibility and schedule constraints. Automatic symbol allocation and admit card issue/reissue are conditional on approval. Keep symbol numbers as strings with leading zeros where policy requires; use internal IDs for relationships. If admit cards are approved, generate from authorized participant and schedule data and test print layout.

**Acceptance:** valid examination setup, duplicate participant/symbol rejection, scope and schedule validation, concurrent allocation if enabled, unauthorized document denial and stable historical identifiers. Do not proceed to marks entry until the examination configuration is valid.

## 10. Phase 06 — Marks management

**Dependencies:** Phase 05; O-06/O-07/O-09.

Implement teacher assignment-scoped marks entry, exact decimal validation, component bounds and distinct missing/zero/absent states. Provide keyboard-friendly marks grid with row-level errors and unsaved-change feedback. Enforce lifecycle locks, concurrency/version checks and audit events. Explicit submission/reopening is conditional on approval; otherwise use the approved completeness and readiness contract. All writes must invalidate affected stale calculations and approvals.

**Acceptance:** unauthorized teacher cannot read/write other assignments; invalid marks rejected; zero and missing remain distinct; stale writes fail safely; batch failure rolls back as specified; approved submission locks work. Test both UI and direct requests.

## 11. Phase 07 — Result calculation and Binary Search

**Dependencies:** Phase 06; O-06/O-07/O-09.

Implement validated, versioned grading policies and sorted thresholds. Build GradeThresholdSearch using explicit Binary Search for the applicable grade band, not exact-match search. Validate threshold ordering, coverage and boundaries before use. ResultCalculator computes approved totals, percentages, grades, grade points, GPA and pass/fail with exact arithmetic and defined rounding. Store result runs tied to marks revision and grading policy version. Incomplete or invalid input must not produce an official result.

**Acceptance:** independent calculation fixtures, all grade boundaries, fractional values, invalid bands, linear-scan comparison, missing/absent rules, stale run detection and rollback. Verify Binary Search is called on the actual calculation path. No invented grading policy.

## 12. Phase 08 — Merit ranking and Merge Sort

**Dependencies:** Phase 07; O-08.

Implement explicit stable Merge Sort in MergeSorter and use it from MeritRankingService. Define approved ranking cohort, metric, eligibility and tie policy separately from sorting. Persist ranking within the same result run; do not rank across unrelated cohorts. Built-in sort may be used as an independent test oracle, not as the production algorithm claimed for the project.

**Acceptance:** empty/singleton, odd-sized, equal-score and randomized fixtures; permutation preservation; correct ordering and tie ranks; excluded participants; cohort isolation; production invocation evidence. Record theoretical O(n log n) time and O(n) auxiliary space, distinguishing measured performance.

## 13. Phase 09 — Review, approval and publication

**Dependencies:** Phase 08; O-09.

Implement admin review, completeness checks, approval of the exact result run, atomic publication and immutable published snapshots. Coordinate marks, processing, approval and publication through the agreed revision/locking contract. Reject stale approvals and prevent partial publication. Corrections and republication are conditional on approved authority and workflow; preserve previous published versions and audit history.

**Acceptance:** premature publication denied, stale run rejected, concurrent change cannot publish incorrect results, transaction failure leaves no partial publication, publication pointer references correct snapshot. Verify correction history if enabled. No public access to drafts.

## 14. Phase 10 — Public portal, Hashing and PDF

**Dependencies:** Phase 09; O-04/O-10/O-12/O-13.

Implement landing page and public result verification using symbol number and DOB. Build explicit collision-safe StudentSymbolHashTable and integrate through StudentLookupService with approved scope, capacity and invalidation design. Hash lookup is not authentication; verify DOB and current publication server-side. Bound lookup resource use, rate-limit attempts, issue scoped temporary access and deny direct unauthorized PDF access. Render result page and DomPDF marksheet from the same published snapshot. Keep private documents out of public storage.

**Acceptance:** collision, duplicate, leading-zero, stale index and bounded fallback tests; wrong DOB and unpublished result denial; verification expiry; direct PDF denial; result/PDF parity and print inspection. Measure index build separately from average lookup and end-to-end request time; do not claim whole request O(1).

## 15. Phase 11 — Integrated quality audit

**Dependencies:** Phase 10; O-12 performance/recovery targets.

Run complete unit, feature, MySQL integration, browser and security suites from 12-TESTING-STRATEGY.md. Exercise the full synthetic school workflow, concurrent allocation/marks/publication cases, authorization bypass attempts and backup restoration. Inspect responsive screens at 360, 390, 768, 1024, 1366 and 1440 px, keyboard navigation, error/loading states, PDF layout and actual database-backed statistics. Review dependencies, query plans, logs, secrets and private file access. Fix root causes and rerun regression suites.

**Acceptance:** approved core requirements traced to passing evidence; no unresolved critical/high defects; mandatory checks not skipped; measured performance evaluated against approved targets; owner accepts usability. Record limitations rather than declaring untested behavior passed.

## 16. Phase 12 — Deployment preparation and academic documentation

**Dependencies:** Phase 11; approved hosting and recovery plan under O-11/O-12.

Prepare deployment checklist, environment configuration, HTTPS, web root, least-privilege database access, private storage, migration and rollback procedure, backups and restoration instructions. Prepare user/admin guides, installation instructions, ER diagrams, workflow diagrams, algorithm pseudocode and actual test evidence for the BCA report and viva. Use synthetic screenshots. Align report algorithm selection with the owner's latest decision through approved revision.

Deployment preparation is not deployment authorization. If hosting is approved, perform separately authorized staging/production checks, preserve backups, verify migration state and run safe smoke tests. Distinguish local acceptance from hosted acceptance.

**Acceptance:** reproducible installation, reviewed release checklist, recovery evidence, academic deliverables and owner sign-off. Do not claim production readiness without the applicable release evidence.

## 17. Decision and dependency gates

| Decision | Latest required before dependent work |
|---|---|
| O-01 single-school scope | Phase 03 (earlier if foundation affected) |
| O-02 enrollment/session/history | Phase 03–04 |
| O-03 roll allocation | Phase 04 conditional feature |
| O-04 symbol format/scope | Phase 05; lookup confirmation Phase 10 |
| O-05 admit card policy | Phase 05 conditional feature |
| O-06 grading and components | Phase 05–07 |
| O-07 missing/absent policy | Phase 06 |
| O-08 ranking rules | Phase 08 |
| O-09 submission/publication/correction | Phase 06–09 |
| O-10 security/search/retention | Phase 02 onward, before each dependent feature |
| O-11 environment/deployment | Phase 01; hosting before Phase 12 |
| O-12 performance/recovery | Before dependent design; final targets before Phase 11 |
| O-13 hash architecture | Before Phase 10; earlier if schema affected |
| O-14 schedule clashes | Phase 05 |

## 18. Phase completion and progress reporting

For every increment report phase and feature ID, approved scope, decisions, files changed, migrations and data impact, commands and exit codes, test counts, UI evidence, security checks, blockers, remaining risks and proposed next step. Use NOT STARTED, IN PROGRESS, BLOCKED, IMPLEMENTED (UNVERIFIED), VERIFIED and OWNER ACCEPTED as proposed development states. A feature with failing or missing mandatory tests cannot be VERIFIED. Record actual status in 14-PROJECT-STATUS.md, not by estimating completion from file counts. Documentation completion is separate from software completion.

No calendar deadlines or effort estimates are approved. Estimate after repository inspection, scope confirmation and owner availability; do not promise a fixed delivery date. The phase ordering and technical subdivisions above are proposed, subject to owner approval. No application repository was inspected or executed for this roadmap, no migration or test was run, and no deployment occurred.

**Next document:** 14-PROJECT-STATUS.md.
