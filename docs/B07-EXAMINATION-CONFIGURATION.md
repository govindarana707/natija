# B07 Examination configuration

Authority: original B07 roadmap (docs/17), D05/A07 (docs/19), integrity contracts (docs/20). This isolated batch preserves the parallel Teacher checkout.

## Type catalog

Admin-only database-backed search, counts, pagination, create and rename. Names use NFC, trim, collapsed whitespace and case-insensitive normalized uniqueness. Referenced and inactive types are read-only; deletion and unsupported type lifecycle changes are unavailable. The existing staff session, role, active-account and mandatory-password boundaries remain. Writes lock school/actor and audit atomically; audit failure rolls back changes. No schema changes, seeds or development data writes.

Verification: 3 focused isolated MySQL type and staff-route tests passed (254 assertions); Pint and diff checks passed. No browser checks.

## Draft examination creation and listing

Admin-only real listing/search, session/class/type/status filters, deterministic pagination, counts, details and Draft creation replace the synthetic examination page. A school/actor/session lock and global Examination sequence allocate EXM000001 through EXM999999 atomically with classes and audit. Missing/stale sequences with existing exams fail closed for approved reconciliation; exhaustion does not wrap. Names normalize NFC/trim/whitespace/case and remain unique within the session. Explicit confirmed BS year is required and never inferred. Single/multiple Active class offerings must match the selected Planned/Active session. The chosen policy must already be Active and explicitly approved; no grading policy or academic values are seeded. Each class pins its policy revision.

Client-controlled code/status/revisions and unsupported fields are rejected. Seven approved states are displayed accurately, but no status-changing endpoint is exposed: roster/scheduling/marks/result readiness belongs to deferred services and cannot be replaced by client readiness flags. Roster finalization, scheduling and symbols remain outside this batch. Existing local/testing route restrictions remain.

Verification: 8 focused type/header/route tests passed (372 assertions), including multi-class scope, duplicate names, decimal-independent header validation, invalid policy, audit rollback, exhausted/stale sequence, two-connection lock contention, Teacher denial, stale session and production restriction. A route-controller import integration defect found by these checks was corrected. No development database changes or browser checks.

## Class and subject configuration

Admin-only additions use exact exam/session/class/curriculum relationships. Each class pins an existing explicitly approved Active policy. Subject code/name, compulsory/optional requirement and credit hours are copied from the active curriculum offering; clients cannot override them. Theory-only, practical-only and combined components accept explicit positive maxima and pass marks from zero through the corresponding maximum, with at most two decimal places. Unused component pairs remain NULL. Full marks remain the existing MySQL generated value, with no application grading calculation.

Writes use school/actor/session, offering/curriculum, examination and ordered class/subject locks, optimistic exam/subject revisions, bounded transaction retries and atomic audit records. No MAX+1, INSERT IGNORE, destructive deletion, schema changes or identifier reuse. Parent identifiers are pre-read only to plan locks and revalidated before mutation. Marks/roster checks use current locking reads inside mutations, rather than an earlier repeatable-read snapshot.

Configuration is unavailable outside Draft or historical sessions, after a configured lock, roster/history creation, or any exam-wide marks-entry/submission/result/publication evidence. Even a blank marks-entry row with a missing legacy lock flag blocks every class. Future marks/roster services must acquire the same examination lock and set the global configuration lock atomically; this batch does not implement those services or an exceptional correction bypass. Existing subject snapshots are retained when component limits change; revisions advance and stale forms fail.

The existing compact Blade layout/components are retained. Examination listing and details no longer execute the synthetic examination DOM controller. Shared mock fixture/state modules remain available to the intentionally deferred preview modules. Class and subject lists are paginated; selectors are bounded (100 sessions/types/policies, 500 offerings/curriculum options), with up to 100 classes per creation request. These are request/UI bounds, not invented academic rules.

## Deferred dependencies and readiness

- No lifecycle mutation is enabled without approved atomic readiness services. The seven-state normal path is displayed, client status fields are rejected, and no fake readiness flag or automatic transition is accepted. Owner clarification was requested; roster/scheduling/marks/result readiness remains unresolved for this batch.
- No grading policy provisioning/activation, thresholds or calculations are implemented. An approved Active policy must already exist before examination/class creation; absence is an explicit setup blocker rather than a fabricated default.
- Roster confirmation/applicability, symbol allocation/year locking, scheduling/conflicts, controlled post-lock corrections, marking, processing, ranking, verification/publication and their negative authorization tests remain assigned to their corresponding later modules.
- No development/production writes, browser checks, public portal changes or deployment. Implementation was isolated from the main checkout's ongoing Teacher changes; origin/main contains the separate reviewed commits, while that checkout was not overwritten.

## Final verification

- `NATIJA_MYSQL_TESTS=1 php artisan test --compact tests/Feature/ExaminationConfigurationTest.php tests/Feature/ExaminationsTest.php tests/Feature/ExaminationTypesManagementTest.php tests/Feature/Auth/StaffRouteBoundaryTest.php`: **13 passed / 560 assertions**, no skips. Uses only owned disposable loopback MySQL schemas. Covers component/scope validation, multi-class creation, snapshots, duplicate/stale revisions, exam-wide marking history, audit rollback, identifier exhaustion/reconciliation, two-connection allocation/configuration lock contention, role/session and production restrictions.
- Pint, affected PHP syntax, strict UTF-8, `git diff --check`, JavaScript syntax, Blade compilation and `npm run build`: passed. The Examinations sidebar remains active for details/configuration/types routes.
- No full regression run or browser/visual checks, as requested. No migrations, schema changes, dependencies, seeding or development database mutations.
- Examination configuration is implemented within the stated gates; this is not closure of the full B07 lifecycle/roster/scheduling module.

## R01–R12 / O01–O07 roster implementation

Later status supersedes the earlier deferred roster paragraph. Admin preparation uses the examination start AD date in Kathmandu, exact session/class/cohort alignment, activated effective enrollments and examination-wide permanent identity uniqueness. Ambiguous covering histories fail closed; terminal histories require preserved prior-activation audit evidence. Pending/Cancelled are excluded. Inclusion cannot override eligibility; exclusion/restoration require reason, explicit confirmation, current exam/roster revisions and atomic audit. Finalization revalidates all records under school/actor/student/academic/examination locks, freezes identity/enrollment/cohort/roll and materializes compulsory plus valid approved optional applicability. Finalized rosters never follow subsequent enrollment changes. Subject configuration locks at preparation; no ordinary finalization reversal or roster retargeting is added.

Optional choices use the fixed Kathmandu reference-date midnight instant and half-open effective intervals. No choice groups/count limits are inferred. Zero choices require explicit Admin confirmation; the schema has no reliable confirmation field, so affected optional finalization remains deferred without inventing an audit/storage convention. Nonzero unambiguous approved choices and compulsory-only classes proceed independently.

Verification: first focused run included existing database integrity and route checks (9 passed, one synthetic audit fixture failed for omitted correlation_id). Fixture corrected; new roster suite rechecked: 4 passed /106 assertions. Covers preparation, exclusion/restoration, frozen history, optional confirmation gate/valid choices, historical evidence, roles, revisions and atomic audit rollback. No full regression, browser checks, schema changes or development writes.

## Scheduling

Admin Draft scheduling/rescheduling requires a finalized applicable roster. Kathmandu endpoints must both fall within examination dates; storage is UTC. Cross-examination conflict checks use permanent student identity plus frozen applicable subject/cohort rows, not current enrollment status. Half-open intervals permit adjacent slots. School/actor/student/scope/exam locks serialize conflict-sensitive mutations; exam and schedule revisions reject stale requests. Audits retain reason and old/new intervals/location. Existing marks/result history blocks ordinary rescheduling; optional location is plain text only. No automatic exam status transition is introduced.

Focused scheduling/route checks: 3 passed /345 assertions. Added student-lock concurrency coverage and explicit reason retention; affected rechecks: 2 passed /51 assertions. No browser, full regression, schema or development-data changes.

## Symbols

Confirmed Included participants support Admin manual or automatic allocation and audited pre-processing/pre-publication correction. Manual values normalize to uppercase ASCII letters/digits/hyphens (1–30); global uniqueness includes all retired symbols. Automatic values use the explicitly confirmed BS year plus six digits, a locked global annual Symbol sequence, bounded manual-collision skipping (100 candidates), fail-closed missing/backwards counters and exhaustion. First allocation of either mode locks the year. Correction retires the prior row permanently, preserves ownership/allocation metadata and advances source revision atomically. Current-symbol/exam revision tokens reject stale forms. Any processing/publication history blocks corrections pending revision/rekey services, including withdrawn historical publications; ordinary operations cannot bypass it.

Focused symbol/route checks: 4 passed /383 assertions. Added cross-examination annual-counter and processed-history/UI protection coverage: 1 passed /31 assertions. Audit failure restores registry, counter and year-lock state. No actual lookup/PDF/processing services, schema changes, seeding or development writes.

## Teacher projections and implemented B07 boundary

Authenticated current Active Teachers can read only currently assigned examination subjects/cohorts and finalized applicable rosters. The separate viewAssigned policy does not broaden Admin/Teacher permissions globally. Queries revalidate account/version/profile/effective assignment; roster data SQL repeats the exact current assignment predicate. Only permanent ID, frozen name/roll and examination-context current symbol are selected; DOB, guardian/contact/address/photo paths and raw identity JSON are excluded. Subsequent enrollment changes do not erase confirmed examination participation. No Teacher mutations or administrative menus are added; My Classes links to these read-only pages. Noncanonical/inactive assignment/profile states fail closed.

Focused new projection, existing B03 scope and 60 protected-route checks initially found a Blade directive error and a stale B03 assertion denying now-approved Admin Planned creation (10 passed, 3 failed). Syntax fixed; assertion now allows only approved Admin creation and still denies Teacher creation and all update/delete grants. Only affected checks rerun: 3 passed /102 assertions. Compiled syntax checks for all five new examination templates passed.

Implemented-scope B07 includes the retained type/header/configuration work, audited eligible roster preparation/exclusion/restoration/finalization, compulsory/valid nonzero optional applicability, conflict-safe scheduling, globally unique manual/automatic symbols and safe pre-processing corrections, plus authorized Teacher projections. Not complete: zero-choice confirmation storage needs approval; unprovable/ambiguous historical eligibility and changed provisional placement require controlled reconciliation. Approved optional-choice management remains a separate dependency. Exam lifecycle readiness/transition criteria, grading-policy provisioning and post-processing/publication corrections/rekey remain gated. B06 ending/reassignment still await marks readiness; original authorship and Submitted/Verified locks are preserved. Do not declare deferred operations complete or start B08 in this batch.

Final batch checks: affected PHP syntax (30 files), strict UTF-8 (32 files), compiled Blade syntax (9 views), Pint and diff checks passed. Formatter-only route import/test spacing corrections were applied without semantic changes. All 60 staff routes retained authentication/session/role middleware. Read-only inspection found no remaining matching disposable test schemas; no manual schema deletion was performed. Static asset sources were unchanged, so no redundant asset build or full regression was run. Frontend freeze, existing-account gate, unrelated working files and production/local-preview boundaries are preserved.

Current prerequisite update: explicit initial grading-policy provisioning and approved forward transitions through Marks Entry are implemented; see B08-MARKS-ENTRY-AND-SUBMISSION.md for their checks and the unapplied zero-choice amendment proposal. Historical eligibility, processed/published corrections and later result lifecycle gates remain preserved.
