# F16 — Frontend Freeze and Backend Handoff

## Accepted baseline

The owner explicitly approved proceeding after F15 and authorized this frontend
freeze. **Frontend accepted; backend implementation not started.** This records
acceptance of the existing design and mock interfaces, not approval of unresolved
school policies, proof of visual correctness, or a production release.

- Application revision: `e97e625`; F15 micro-tasks: navigation `e821f4a`, fixture
  consistency `f4af8c7`, UTF-8 `9158c63`, admin login link `e97e625`.
- Release marker: annotated Git tag **`v0.1.0-frontend`** on the F16 documentation
  commit, after final successful checks. Resolve the tag for the freeze commit hash.
- Preserve PHP/Laravel, MySQL, Blade/HTML/CSS/JavaScript, Bootstrap and the approved
  Laravel-DomPDF direction. No dependency, database or application changes in F16.
- Preserve actual NATIJA branding, shared layouts/components, compact tables and
  design tokens: primary `#365D85`, 224px sidebar, 56px staff header, 14px body,
  22px page heading; public header remains fluid and 64px on desktop.
- Core actors remain Administrator, Teacher and public student lookup without an
  account. Do not introduce tenancy, attendance, fees, payroll, messaging or ERP scope.

## Implemented frontend modules

| Interface | Accepted mock UI |
| --- | --- |
| Admin | Dashboard; academic sessions; classes/sections; subjects; student identity/enrollment list, forms and details; teachers and assignments; examinations, subject limits, schedules and symbol previews; marks entry; processing/merit/verification/publication previews; reports and reusable A4 marksheet; school/exam settings. |
| Teacher | Dashboard; read-only assigned classes/subjects with student counts; assignment-scoped manual marks, absence, validation, progress, drafts and confirmation/read-only submission preview; simulated Excel template/import validation/apply; submitted/verified/returned alternative snapshots, details, remarks and correction link; read-only profile and password-change preview. Final six-item sidebar retained. |
| Student | Consistent `/` and `/results` result-first lookup using examination, symbol and AD DOB; published/invalid/unpublished/empty states; consolidated marksheet, Print, simulated PDF and Search Again. |
| Staff login | Shared Admin/Teacher form, password toggle, validation, collapsed mock outcomes and explicit matching dashboard links. Teacher Account Settings opens the existing profile/password page. |

Representative entry points: `/admin/dashboard`, `/teacher/dashboard`,
`/teacher/classes`, `/teacher/marks-entry`, `/teacher/submitted-marks`,
`/teacher/profile`, `/login`, `/` and `/results`. All 21 named preview routes are
restricted to local/testing. Main local host: `http://natija.test/`.

## Known limitations and backend handoff

- GET preview routes are **not authenticated or authorized**; production requests
  return 404. Teacher selection constraints and read-only states are UI simulations.
  Do not expose these previews as a substitute for protected production routes.
- Forms, drafts, settings and submitted locks use page memory. No actual academic
  persistence, server validation, concurrency protection, audit trail or correction
  workflow exists. Cross-page datasets are illustrative, not live linked records.
- Submitted/Verified/Returned examples represent alternative snapshots of one
  synthetic submission. They do not process or persist submissions from Marks Entry.
- Result totals, grades, GPA, ranks and reports are authored fixtures. No grading,
  ranking algorithm, actual verification/publication or official marksheet exists.
- XLSX export/import uses dialogs and synthetic rows; selected file contents are not
  read or uploaded. Actual generation/parsing, safe file handling and authoritative
  ID/scope/marks validation are deferred. Apply never submits automatically.
- PDF buttons display notices; only browser Print/A4 CSS exists. DomPDF is the
  approved integration direction but is not in current Composer requirements.
- Password forms never authenticate, verify current passwords or persist credentials.
  A real password/session workflow and approved password policy are still required.
- Marksheet percentage has no authored fixture and reads "Not provided". School
  address/logo props are optional; no saved profile configuration exists. Dashboard
  aggregates are illustrative rather than derived from the small mock roster.
- Admin Account Settings remains a deliberately deferred placeholder. Unused starter
  welcome view and duplicated small catalogs are P3 cleanup, not changed by F15/F16.
- Existing README edits, AGENTS.md and planning drafts 01–12 remain pre-existing
  uncommitted work. Only relevant status/roadmap drafts 13–14 are now versioned with
  additive F16 checkpoints; their original draft history is preserved. Their older
  approvals/status claims must not be treated as new owner policy decisions.

## Business decisions still requiring approval

Frontend fixtures are not policy. Resolve each gate before dependent implementation:

| Gate | Pending decision |
| --- | --- |
| O-01 | Confirm operational single-school scope and authoritative school configuration. No tenancy work implied. |
| O-02 | Academic session/calendar/DOB storage and AD/BS display; enrollment history, promotion, transfer, archival and deletion restrictions. |
| O-03 | Roll uniqueness scope, manual/automatic allocation, sequencing, reuse, correction and concurrency. Automatic allocation is a conditional extension. |
| O-04 | Symbol format, uniqueness scope, normalization/leading zeros, reuse/disambiguation and allocation/correction. Automatic allocation rules remain pending. |
| O-05 | Admit-card eligibility, fields, issue/reissue and approval of the extension before implementation. |
| O-06 | Full/pass/component criteria, grading boundaries, GPA weighting/formula, optional subjects, rounding and precision. No invented thresholds. |
| O-07 | Missing versus zero versus absent; completeness, component failure and permitted result treatment. |
| O-08 | Merit cohort, eligibility, ranking metric and ties. Stable sorting does not determine academic rank policy. |
| O-09 | Draft/submitted/returned/verified states, edit locks, deadlines, reviewers, exam/result transitions, reprocessing, stale verification and published corrections. |
| O-10 | Account lifecycle, staff search/record permissions, public verification lifetime, rate limits, privacy/audit retention and secure PDF access. |
| O-11/O-12 | Reconfirm actual backend tool versions, local Laragon compatibility with the proposal's XAMPP reference, dedicated MySQL test target, hosting, performance and recovery targets. Frontend test success does not verify MySQL connectivity. |
| O-13 | Justified bounded hash lookup/index architecture, invalidation and safe scope; do not call a B-tree lookup a custom hash-table implementation. |
| O-14 | Schedule clashes, exam eligibility, subject/student participation and rescheduling rules. |
| Additional | XLSX schema/version, file/row limits, duplicate/missing-row policy, partial/all-or-nothing application, confirmation and import audit contract. |

**Algorithm authority conflict:** AGENTS.md/original proposal name Hashing, Merge
Sort and Result Processing Algorithm. The preserved planning drafts describe Hashing,
Merge Sort and Binary Search, while retaining result processing as a service. Record
an explicit owner reconciliation before algorithm-dependent implementation. Result
processing remains core in either case. No algorithm is claimed implemented by the UI.

## Proposed backend roadmap — gated, not started

Each phase requires approval and a small vertical slice: migrations where approved,
models/services, Form Requests, server authorization, existing Blade UI integration,
meaningful tests, then a separate tested commit/push. Preserve user work and academic
history. Use synthetic fixtures and verified disposable test databases. Do not run
destructive migrations or begin the next phase without authorization.

| Phase | Deliverable and prerequisite | Required exit evidence |
| --- | --- | --- |
| **B01 Database foundation** | Inspect installed tools, current schema/migrations and approved documentation. Resolve architecture-affecting O-01/O-02/O-11; approve an ERD with stable identity, enrollment, participation and revision boundaries. Use migrations/FKs/indexes/approved uniqueness scopes; keep business-dependent constraints gated. | Dedicated MySQL test isolation, migration/rollback review, secret-safe configuration and integrity tests. No real data or destructive reset. |
| B02 Authentication | After B01: controlled staff provisioning, real login/logout, session rotation, password changes and disabled-account handling using Laravel conventions. No public staff registration; students remain account-free. | Invalid/valid login, current-password validation, credential handling, CSRF, session invalidation and throttling tests. |
| B03 Authorization | After B02: admin/teacher roles, deny-by-default policies/middleware, assignment and record scope. Enforce server-side on reads, writes, downloads and bulk actions. | Role matrix, direct-URL and cross-teacher/assignment denial tests. Security remains cross-cutting thereafter. |
| B04 Academic management | After B03 and O-01/O-02: sessions, classes, sections, subjects and approved relationships; archived/reference-safe CRUD, filters and pagination. Academic groups only if separately approved. | Database-backed uniqueness/relationship validation and historical-reference protection. |
| B05 Students | After B04 and applicable O-02/O-03: permanent identity separate from enrollment/history and exam participation. Resolve identifiers before any roll allocation or historical-search extension. | Scoped identifiers, history preservation, valid edits and duplicate/concurrent allocation tests where authorized. |
| B06 Teachers and assignments | After B04/B03; connect existing teacher/profile UI, accounts and session/class/section/subject assignments. | Duplicate assignment constraints, account lifecycle and assignment-boundary tests. |
| B07 Examinations | After B05/B06 and O-04/O-06/O-14: exam types/dates, configured subject limits, schedules and explicit participants/symbol associations. Allocation/admit cards require separate extension gates. | Valid scope/limits/date tests, identifier constraints, transition and historical lock tests. |
| B08 Marks entry | After B07 and O-07/O-09: manual theory/practical/absence, persisted drafts, explicit submission/return, server locks and audited corrections. | Missing/zero/absent/max/component tests, transaction rollback, duplicate/idempotent writes and stale/concurrent edit protection. |
| B09 XLSX import/export | After B08 and approved import contract: scoped templates with authoritative Student IDs/names and applicable fields; safe parsing, preview errors and explicit apply. Choose a compatible dependency only after review. | Mismatch, unknown/duplicate/missing IDs, bounds, malicious/oversized files, authorization, atomic apply and no automatic submission tests. |
| B10 Result processing | After B08 and O-06/O-07/O-09: deterministic domain service with approved precision/rounding/pass/grade/GPA rules and versioned, idempotent snapshots. Resolve algorithm-selection conflict first. | Independent expected-value/boundary fixtures; incomplete/invalid blocks, rollback, reproducibility and stale-revision tests. No calculations in Blade. |
| B11 Merit ranking | After B10 and O-08: explicit tested Merge Sort with approved cohort/comparator and separate rank/tie assignment. | Empty/single/equal score/order tests, eligible cohort and tie fixtures, documented time/space complexity and academic evidence. |
| B12 Review and publication | After B10/B11 and O-09: authorized verification/publication tied to unchanged result revisions; controlled withdrawal/corrections and auditing. | Unverified/stale/partial publication denial, atomicity, reprocessing and audit tests. |
| B13 Public results and PDF | After B12 and O-04/O-10/O-13: public exam/symbol/DOB verification, published-only lookup and Laravel-DomPDF using the same result snapshot/marksheet. Integrate justified hashing only after contract approval. | Generic failure/rate-limit tests, no unpublished/direct PDF access, verification expiry, identity/privacy and print/PDF consistency. |
| B14 Integrated security/quality | After B02 onward, with final review after B13: privacy, XSS/SQL injection/IDOR, upload safety, least privilege, error handling, accessibility, performance and recovery tests. | Full regression suite plus owner-approved manual UI/PDF checks and documented recovery/performance evidence. |
| B15 Release preparation | After B14: reconcile requirements and algorithm evidence; approve deployment, migration, backup/restore and rollback plan separately. | Release approval and environment-specific verification; no deployment implied by frontend tag. |

## Final automated verification and acceptance boundary

Checks were rerun for F16 against application revision `e97e625` before tagging:

| Check | Result |
| --- | --- |
| `php artisan test --compact --do-not-cache-result --no-coverage --no-ansi` | **50 passed / 390 assertions**. SQLite `:memory:` and array session/cache are configured; no migrations were run. |
| `node --test --test-reporter=dot tests/Frontend/*.test.mjs` | **62 passed**. |
| `npm run build` | Production Vite build passed. |
| `vendor\bin\pint --test` | Full formatter check passed; no formatter writes. |
| PHP / Node syntax | **91 PHP / 60 JS-MJS files passed**, including raw Blade sources/config/tests; route render checks supplement Blade syntax checking. |
| UTF-8 / diff | Resource PHP/JS/CSS decoded strictly without errors; `git diff --check` and staged documentation diff checks passed. |
| In-process preview audit | **21 routes** return 200 in local/testing and 404 in production. **290 internal links / 167 local asset references** resolve; no duplicate rendered IDs or unresolved fragments. No browser used. |

No browser automation, screenshots, visual checks or manual print/accessibility
review were performed. Automated render/state checks do not prove responsive layout,
keyboard behavior, focus or printed pagination. The F14 manual checklist remains
available for a later owner-directed review. Owner acceptance is recorded from the
F16 instruction; it is not inferred from passing tests or claimed as manual testing.

**Handoff boundary:** frontend freeze/tag only. B01 and every backend phase remain
unstarted. Do not implement backend code, install packages, migrate databases or
change the frozen design until the next approved micro-task.
