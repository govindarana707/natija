# NATIJA — Project Status

**Document:** 14-PROJECT-STATUS.md\
**Type:** Living project record\
**Initial baseline:** 2026-12-13\
**Current phase:** DS10 local regression passed at 15 business / 19 physical tables. Repository-wide formatting remains open.\
**Release status:** Owner-approved frontend preview baseline; no production release\
**Owner acceptance:** DS01.5 amendments approved through DS10 validation. Final acceptance pending.

The [DS10 verification record](DS10-VERIFICATION.md) links the physical dictionary, ERD, DFD, algorithms and open checks. The F16 record below is historical. Current database direction and phase evidence are recorded in [DS01.5](DS01.5-REDUCED-ACADEMIC-CONTRACT.md), [DS02](DS02-BACKUP-AND-RESTORE-VERIFICATION.md) and [DS03](DS03-TEACHER-USER-CONSOLIDATION.md). The reduced 15-business/19-physical target is approved; [DS08 class results consolidation](DS08-CLASS-RESULTS.md) reached 18 business / 26 physical tables. [DS09](DS09-SUPPORT-CONSOLIDATION.md) reached the approved inventory on isolated and local MySQL. Existing runtime behavior governs later phases until their approved migrations are completed.

## Examination result systems

GPA and Percentage selection is implemented with a pre-entry lock and legacy snapshot preservation. See [result systems](EXAMINATION-RESULT-SYSTEMS.md) for the presentation and migration contract.

## Admin Teacher Assignments

Subject Teachers lists active and planned subject work. Class Teachers shows active class duties and vacancies in active offerings. Sections come from distinct enrollment and assignment labels. A sectioned class without a stored label has one placeholder for its first appointment. History lists ended and cancelled records. Counts reflect the filters, with assigned and unassigned scopes counted before the status selection.

The UI uses Nepal time for display and planned entry. The form declares Asia/Kathmandu, which the controller converts to UTC for the existing service. Requests without a timezone retain UTC semantics. Lifecycle operations retain the original precision of the record version and use the existing confirmation, authorization and audit checks.

Focused PHPUnit checks covered AssignmentsTest, ClassTeacherAssignmentTest, PlannedTeacherAssignmentsTest and AssignmentLifecycleTest (14 tests). One sectionless vacancy label failed initially. All six affected checks passed after correction (183 assertions). Pint, Node syntax and Vite build passed. Visual checks remain manual.

## Admin teacher directory

The Class Teacher column and Assigned/Unassigned filter share the same active, effective, subject-free assignments for active classes in the selected session. The directory defaults to the active session. With no active session, select a session to see duties. The list loads responsibilities and classes in batches and retains filters on profile links.

Focused PHPUnit checks passed (TeachersTest and ClassTeacherAssignmentTest, 7 tests, 197 assertions), along with Pint on changed PHP files and the Vite build. Visual review remains manual.

## Admin teacher details

View opens a scrollable profile with personal and professional details, current Class Teacher duties and paginated subject and responsibility history. Appointment, reassignment and removal use the same dialog. Direct links open the selected profile. Closing restores the filtered list.

Focused checks passed with PHPUnit (TeachersTest and ClassTeacherAssignmentTest, 6 tests, 160 assertions), Node (teacher-appointment and teacher-profile, 6 tests), Pint on affected PHP files and the Vite build. The three affected page tests passed again after isolating the dialog from registration. Desktop and mobile visual review remains manual.

## Class Teacher responsibility

Admin assigns an active Teacher under Teacher Assignments and can reassign or end that duty with a reason and confirmation. Classes links to the matching assignment history. The Teacher dashboard and My Classes show the current scope, roster, read-only results and stored merit list. PDFs require a current publication. The change uses teacher_assignments in the existing 15-business-table schema. Downgrade stops when class-teacher history exists.

## Admin Results

Examination and class selections use live academic records. Sections narrow the displayed students and stored merit ranks. Readiness and all confirmed actions cover the full class. Lookup key maintenance is accessible from Settings. Focused Results, verification, publication and Settings tests passed in isolation, together with the filter tests and Vite build. Layout review remains manual.

## Admin Reports

Reports use sealed Verified and Published class generations whose processing and verification revisions match the current source. Session, examination, class and section select the roster. The subject selector narrows subject statistics. Subject scores with different maximum marks are reported separately. Average GPA uses recorded GPAs only. Pass rate includes NG students in its denominator. Merit uses the existing class-wide Merge Sort ranks within comparable cohorts. Excel exports pin the displayed revisions and include all matching merit pages. Existing Admin and environment restrictions apply.

Focused Reports and spreadsheet tests passed in isolated MySQL (5 tests, 218 assertions). The dependent-filter test and Vite build passed. Responsive visual review remains manual.

## Admin dashboard

The active session supplies the student, teacher, class and examination counts. Teachers count once when their active assignment is in effect. The latest publication combines currently published classes of the most recently published examination. The pass rate uses all published participants for that examination. Exam pages retain complete class groups. Recent events show Nepal time. Six focused dashboard tests passed with 162 assertions and the Vite production build passed. Responsive layout still requires visual review.

## Admin Students roster

The roster defaults to the active session. All sessions includes unenrolled identities and shows the active or latest matching enrollment once per student. Total, male and female counts follow the full filtered list across pages. Gender is a free-text field, so other labels contribute to the total. Six focused MySQL tests passed (107 assertions), and the Vite build passed. Responsive visual review remains manual.

## Admin corrections to published marks

The approved [publication amendment](DS08-CLASS-RESULTS.md) permits an Admin to correct a verified mark using a reason, class preview, fresh backup attestation and confirmation. Isolated MySQL tests covered tied ranks, absent marks, role checks, stale previews, audit recovery, lookup grants, write guards and transactional rollback. The trigger-only upgrade and reversal retained 19 tables. Operational installation awaits separate approval.

## F16 — Current verified checkpoint

The owner approved proceeding after F15 and authorized frontend freeze and backend
handoff. This accepts the existing frontend design and mock interfaces, not backend
implementation or unresolved school policies. See [the freeze/handoff record](17-FRONTEND-FREEZE-BACKEND-HANDOFF.md)
for implemented modules, limitations, business-rule gates and proposed B01–B15 sequence.

- Frontend application revision: `e97e625`; F15 fixes: `e821f4a`, `f4af8c7`,
  `9158c63`, `e97e625`. Freeze tag: `v0.1.0-frontend`, attached to the F16
  documentation commit after successful checks.
- Final verification: 50 Laravel tests / 390 assertions, 62 Node tests, production
  Vite build, full Pint, 91 PHP and 60 JS/MJS syntax checks, UTF-8 and diff checks passed.
- In-process preview audit: 21 routes passed in local/testing and returned 404 in
  production; 290 internal links / 167 asset references resolved, no duplicate IDs.
- No browser, screenshot or visual checks performed. Owner acceptance is separate
  from automated verification; the audit manual checklist remains unexecuted here.
- No backend code, database changes, dependency installation or deployment performed.
  Existing unrelated README changes, AGENTS.md and remaining planning drafts are preserved.
- B01 is **not started**. The backend roadmap is a proposal; request authorization
  before implementation and resolve each phase's material business-rule gates.

The original planning baseline and trackers below are retained as historical draft
context. Their old phase states do not override this verified F16 checkpoint; open
business decisions remain open unless separately owner-approved.

## 1. Purpose and maintenance contract

This file is the handover record for every development session. Read AGENTS.md and the applicable specifications before starting work. Inspect the actual repository and Git status; this document is not proof that code exists or that tests pass. Update it after each meaningful increment and before ending a session. Preserve prior evidence and decision history; do not silently replace failures with success claims.

Use the roadmap phase numbers from 13-DEVELOPMENT-ROADMAP.md. Keep documentation preparation, owner approval, implementation, verification and deployment separate. A file count is not a software completion percentage.

## 2. Historical planning baseline

| Item | Recorded state |
|---|---|
| Project | NATIJA — School Examination and Result Management System |
| Academic context | BCA final-year project |
| Proposed stack | Laravel, MySQL, Blade/HTML/CSS/JS, Bootstrap, Laravel-DomPDF |
| Development environment | Pending O-11; repository location and versions unverified |
| Selected DSA | Hashing, Merge Sort, Binary Search (owner instruction) |
| Functional calculation | Result Processing Service; not a fourth selected DSA |
| Repository / branch / commit | Unknown; inspect before implementation |
| Application / migrations | Not verified; none executed in this documentation session |
| Automated / manual tests | Not run |
| Deployment | Not performed in this session; existing hosting state unknown |
| Current blocker | Phase 00 approval and foundation environment confirmation |

## 3. Documentation register

Prepared means a draft exists in the planning workspace, not that it has been approved or committed to the application repository.

| File | Draft status | Review / reconciliation |
|---|---|---|
| AGENTS.md | Prepared | Align selected algorithms |
| 01-PROJECT-OVERVIEW.md | Prepared | Align selected algorithms |
| 02-SRS.md | Prepared | Align algorithm requirements and IDs |
| 03-BUSINESS-RULES.md | Prepared | Review open policies |
| 04-USER-ROLES.md | Prepared | Review permission scope |
| 05-SYSTEM-ARCHITECTURE.md | Prepared | Align Binary Search component |
| 06-DATABASE-DESIGN.md | Prepared | Review grading and hash dependencies |
| 07-SYSTEM-WORKFLOW.md | Prepared | Review grading workflow alignment |
| 08-ALGORITHMS.md | Prepared | Latest algorithm selection; design pending |
| 09-UI-UX-GUIDELINES.md | Prepared | Visual direction pending approval |
| 10-PAGE-INVENTORY.md | Prepared | Routes and conditional screens pending |
| 11-SECURITY.md | Prepared | Security settings pending |
| 12-TESTING-STRATEGY.md | Prepared | Tools and targets pending |
| 13-DEVELOPMENT-ROADMAP.md | Prepared | Phase gates pending approval |
| 14-PROJECT-STATUS.md | Prepared | Living record initialized |
| README.md | Pending | Next documentation task |

Draft preparation: **15/16 (93.75%)** at initialization. All drafts require owner review. Update this register when README is created; do not carry forward stale percentages.

## 4. Historical planning phase tracker

| Phase | Scope | Status | Evidence / gate |
|---|---|---|---|
| 00 | Planning and reconciliation | IN PROGRESS | Draft register; README and approval pending |
| 01 | Laravel foundation | NOT STARTED / UNVERIFIED | Phase 00 gate; O-11 |
| 02 | Authentication and authorization | NOT STARTED / UNVERIFIED | Phase 01; relevant O-10 |
| 03 | Academic setup | NOT STARTED / UNVERIFIED | Phase 02; O-01/O-02 |
| 04 | Students, teachers, assignments | NOT STARTED / UNVERIFIED | Phase 03; O-02/O-03/O-10 |
| 05 | Examination management | NOT STARTED / UNVERIFIED | Phase 04; O-04/O-05/O-06/O-14 |
| 06 | Marks management | NOT STARTED / UNVERIFIED | Phase 05; O-06/O-07/O-09 |
| 07 | Result calculation and Binary Search | NOT STARTED / UNVERIFIED | Phase 06; approved grading |
| 08 | Merge Sort merit ranking | NOT STARTED / UNVERIFIED | Phase 07; O-08 |
| 09 | Review, approval, publication | NOT STARTED / UNVERIFIED | Phase 08; O-09 |
| 10 | Hashing, public portal, PDF | NOT STARTED / UNVERIFIED | Phase 09; O-04/O-10/O-13 |
| 11 | Integrated quality and security audit | NOT STARTED / UNVERIFIED | Phase 10; O-12 |
| 12 | Deployment preparation and academic evidence | NOT STARTED / UNVERIFIED | Phase 11; approved hosting/recovery |

### Status vocabulary

- NOT STARTED: no implementation recorded; append UNVERIFIED when repository evidence is unavailable.
- IN PROGRESS: approved work underway.
- BLOCKED: named dependency, decision or failure prevents progress.
- IMPLEMENTED (UNVERIFIED): changes exist but mandatory checks are incomplete.
- VERIFIED: applicable acceptance checks passed with recorded evidence.
- OWNER ACCEPTED: owner explicitly accepted the verified scope.

Do not mark a whole phase verified from one passing feature. Reopen a verified item if a regression or changed requirement invalidates its evidence.

## 5. Decision register

| ID | Decision | State | Required before |
|---|---|---|---|
| O-01 | Single-school scope/configuration | OPEN | Phase 03 or earlier if foundation affected |
| O-02 | Enrollment, session, DOB, promotion, deletion | OPEN | Phase 03–04 |
| O-03 | Roll scope, sequence, reuse, corrections | OPEN | Phase 04 conditional allocation |
| O-04 | Symbol format, scope, reuse, disambiguation | OPEN | Phase 05; confirm lookup before 10 |
| O-05 | Admit eligibility, fields, reissue | OPEN | Phase 05 conditional feature |
| O-06 | Grading, GPA, components, precision | OPEN | Phase 05–07 |
| O-07 | Missing/absent/fail handling | OPEN | Phase 06 |
| O-08 | Ranking cohort, metric, ties, eligibility | OPEN | Phase 08 |
| O-09 | Submission, locks, approval, publication, corrections | OPEN | Phase 06–09 |
| O-10 | Search permissions, verification lifetime, audit retention | OPEN | Phase 02 onward |
| O-11 | Environment, versions, deployment | OPEN | Phase 01; hosting before 12 |
| O-12 | Performance and recovery targets | OPEN | Dependent design; final targets before 11 |
| O-13 | Hash index architecture | OPEN | Phase 10 or earlier if schema affected |
| O-14 | Scheduling and clash policy | OPEN | Phase 05 |

Record each approval with date, approver, exact selected rule, rationale, affected requirements and documents, and any superseded decision. Do not treat proposed defaults as approval. Later decisions need not block independent foundation work once the foundation gate is approved.

### Recorded owner direction

| ID | Direction | State |
|---|---|---|
| D-001 | Selected DSA: Hashing, Merge Sort, Binary Search | Confirmed by owner instruction; documentation reconciliation pending |

Preserve the original proposal. Retain ALG-01 through ALG-04 meanings; ALG-05 for Binary Search is proposed in 08-ALGORITHMS.md. Obtain approval before revising the academic report. Result calculation remains mandatory.

## 6. Feature and issue tracking

Initialize feature rows only when the relevant scope is agreed. Use existing requirement IDs rather than inventing replacements.

| Feature / requirement ID | Phase | Status | Acceptance evidence | Next action |
|---|---|---|---|---|
| — | — | No implementation evidence recorded | — | Inspect repository after authorization |

| Issue ID | Severity | Description | Status | Resolution / evidence |
|---|---|---|---|---|
| DOC-001 | Planning blocker for affected work | Older algorithm references require reconciliation | OPEN | Review against 08-ALGORITHMS.md |
| DOC-002 | Planning dependency | README and foundation approval pending | OPEN | Complete README and review Phase 00 gate |

No application defects have been verified in this session. This does not mean the application is bug-free. Record reproduction steps, expected/actual behavior, environment, affected requirements, severity, owner and regression test for each discovered defect. Never include real student data or credentials in evidence.

## 7. Test and release evidence register

| Check | Result | Evidence |
|---|---|---|
| Unit / algorithm tests | NOT RUN | None |
| Laravel feature tests | NOT RUN | None |
| MySQL constraints and concurrency | NOT RUN | None |
| Browser / accessibility checks | NOT RUN | None |
| Security and privacy checks | NOT RUN | None |
| PDF accuracy and print checks | NOT RUN | None |
| Performance / recovery checks | NOT RUN | None |
| Deployment smoke checks | NOT RUN | None |

For each execution record date, commit or working-tree identifier, environment, exact command, exit code, passed/failed/skipped counts, evidence path and limitations. Use synthetic fixtures and a separate test database. Never report an unexecuted command as passed. Local results do not prove hosted acceptance. Do not deploy, push, reset databases or expose secrets without appropriate authorization.

## 8. Session handover template

Copy this template into the chronological log for each session. Replace placeholders with actual facts; use NOT RUN or UNKNOWN when appropriate.

```text
Date / session:
Phase and feature / requirement IDs:
Owner-approved scope:
Repository path / branch / commit:
Starting Git status:
Decisions approved or changed:
Files changed:
Migrations / data impact / rollback:
Commands executed and exit codes:
Test counts and evidence paths:
UI / accessibility / security evidence:
Current status and acceptance gate:
Known failures / blockers / limitations:
Unrelated changes preserved:
Owner acceptance:
Next exact task and prerequisites:
```

## 9. Chronological session log

### 2026-12-13 — Planning baseline

- Phase 00: initialized status record after the development roadmap.
- Planning workspace contains AGENTS.md and documents 01–14; README remains pending.
- Reviewed roadmap, decision register and updated algorithm specification for this status baseline.
- No application repository inspection, code changes, migrations, application tests or deployment performed for this status record.
- Owner has selected three DSA algorithms; technical implementation and school policies remain open.
- Next: prepare README.md, reconcile affected documents, confirm environment and obtain foundation authorization.

## 10. Next session checklist

1. Read AGENTS.md, this status record and the roadmap; confirm actual repository and working tree before editing.
2. Complete README.md and update documentation register.
3. Reconcile older algorithm references with 08-ALGORITHMS.md without silently changing approved requirements.
4. Confirm O-11: repository path, local stack, supported runtime versions, database and separate test configuration.
5. Review Phase 00 foundation gate with owner; record explicit approval or remaining blockers.
6. Start Phase 01 only when authorized. Keep later unresolved policies gated; do not invent defaults.
7. Update this file with actual changes, test evidence, limitations and next action before ending the session.

**Next document:** README.md. This status record does not authorize implementation or deployment.

## 11. Owner-authorized official branding increment

The owner explicitly requested official Nepali NATIJA logo integration and a Git
commit/push. The original PNG is preserved byte for byte in
`public/images/branding/natija-logo.png`. Shared Blade components display the full
logo in the admin sidebar and mobile header; admin/welcome heads use the cropped
illustration favicon. No artwork was recreated or recolored, and all compact
crop pixels were checked against the original. Existing sidebar collapse and
mobile offcanvas behavior remain unchanged.

Verification: `npm run build`, `php artisan test --do-not-cache-result`
(14 tests, 69 assertions), `vendor/bin/pint --test`, and `git diff --check` passed.
Browser checks covered 320, 390, 768, 1024 and 1440 pixels, desktop collapse/restore,
mobile drawer open/close, and shared branding on classes and academic sessions.
No page-level overflow or console errors were observed. ICO images were decoded
and verified at 16/32/48/64 pixels. No frontend formatter is configured.

The owner explicitly deferred login branding because no login view exists; reuse
`<x-branding.logo />` and `<x-branding.favicon />` when authentication is approved.
No backend behavior, migrations, dependencies, database writes or deployment were
introduced. Details and tracked task status: `docs/branding.md` and
`docs/frontend-preview.md`. Existing untracked planning drafts, including this
file, remain outside the branding commit.


## Optional subject schedules

Participants & Schedule now supports complete, partial and absent subject
schedules. Focused workflow tests cover result publication and PDF generation
for all three cases. The production build passed. No browser checks were run.


Routine participant and subject schedule actions use server-generated audit
reasons. Exclusion and restoration retain mandatory reasons. Focused workflow
tests and the production build cover the updated interface.


Participants & Schedule now allocates missing symbols on finalization and uses
a shared schedule dialog. Subject scheduling remains optional. Focused workflow
and allocation tests and the production build were run.

## Academic session symbol ownership

Finalization resolves all Included participants in the roster transaction. Repeated examinations use one session/student assignment. The approved conflict rule chooses the sole published number when historical assignments disagree. An ambiguous or mismatched publication blocks new assignments pending review. Previously assigned participant symbols and sealed outputs stay immutable.

The scoped MySQL regression run passed 26 tests with 528 assertions, including a competing writer, stale requests, recovery, protected history, publication lookup and PDF rendering. Focused Pint and the production build passed. Browser review is reserved for the owner.

Deploy the session-symbol migration with examination writes paused. Review unresolved historical owners before enabling allocation. Use **Generate Missing Symbols** in Participants & Schedule for eligible older classes. See the DS06 migration and recovery instructions.
