# NATIJA frontend preview

F16 status: owner-accepted frontend preview frozen as `v0.1.0-frontend` after final
checks. See [backend handoff](17-FRONTEND-FREEZE-BACKEND-HANDOFF.md) and
[project status](14-PROJECT-STATUS.md). Application revision: `e97e625`; the tag
includes documentation only beyond that revision. All modules below are mock UIs,
not production-ready backend features. B01 is not started. Historical entries and
test totals below describe their original increments, not current release totals.


Teacher Account Settings now links to the existing My Profile page and its Change
Password section, replacing the shared modal trigger for teachers only. No separate
account settings route existed. Teacher sidebar and administrator menu are unchanged.
Six focused tests (65 assertions), Vite build, Pint and diff checks passed;
no browser or visual checks performed.

F13.5: `/teacher/profile` displays existing synthetic personal, assignment and
account-preview details read-only. No missing employment facts or real account
credentials are invented. Change Password provides three visibility toggles and
required/different-new-value/confirmation checks without defining a school password
policy. Helpers receive boolean validation flags only; no passwords are stored,
transmitted or compared with credentials. Values clear after attempts, Cancel and
page exit. Sidebar navigation is active and dashboard pending text is updated.
Checks: 11 focused Laravel tests (100 assertions), 60 Node tests, build, JS syntax,
Pint and diff checks passed. No browser/visual checks. F13.4 was separately committed
and pushed as 93405f2; fresh pre-F13.5 checks passed (4 Laravel tests/35 assertions,
4 submission-state tests, build, syntax and Pint), and remote main was verified.

F13.4: `/teacher/submitted-marks` lists assignment-scoped submission snapshots
with examination/class/subject/status filters, count, date and read-only student
details. The existing preview teacher has one configured scope, so Submitted,
Verified and Returned are explicit alternative fixture examples of that same
submission, not a transition history. An empty example is also available.
Returned details show sample admin remarks; Correct Marks opens Marks Entry with
a copied, validated matching-scope fixture. Other statuses cannot load corrections.
No stored submission processing, authorization or verification occurs. Sidebar
navigation is active; My Profile remains pending. Checks: 11 focused Laravel tests
(94 assertions), 56 Node tests, build, syntax, Pint and diff checks passed.
No browser automation, screenshots or visual checks performed.

F13.3 Excel UI preview: teacher marks entry includes Export Sample (prefilled
identity/blank applicable marks columns shown in a dialog) and Import Marks.
Selected filenames are checked for .xls/.xlsx only; contents are never read or
uploaded. Synthetic scenarios demonstrate valid/absent rows, duplicate/unknown IDs,
scope/configuration mismatch, invalid/maximum marks and missing students. Validation
matches exact Student IDs, ignores supplied names and blocks partial application.
Apply revalidates the current editable scope, replaces table marks in memory and
never saves/submits automatically. Submitted scopes disable both controls.
Actual XLSX generation/parsing, persistence and server validation remain deferred.
Checks: 7 focused Laravel tests (59 assertions), 52 Node tests, build, JS syntax,
Pint and diff checks passed. No browser automation, screenshots or visual checks.

F13.3: `/teacher/marks-entry` reuses the shared admin marks form, component limits,
validation and participant fixtures. Selections are restricted in the mock UI to
Anita Thapa's assigned examination/class/section/subject. Progress and drafts stay
in page memory. Submit validates all rows, asks confirmation and locks that scope
until refresh; missing, invalid and cross-assignment submissions are rejected.
Dashboard actions and active sidebar navigation connect to the page. No actual
authorization, persistence, grading or official submission is implemented.
Validation: 43 Laravel tests (315 assertions), 46 Node tests, build, JS syntax,
Pint and diff checks passed. An initial route check raced Vite's manifest replacement;
the full suite passed after the build completed. No browser or visual checks.

F13.2: `/teacher/classes` lists the existing preview teacher's assignments with
session/class filters, assignment count and empty states. Student totals count
distinct active enrollments matching session/class/section and existing identity
fixtures. Read-only page; no assignment management or write routes. Sidebar active
states now distinguish Dashboard and My Classes & Subjects. Five focused Laravel
tests (47 assertions), four Node tests, JS syntax, Pint, build and diff checks
passed. No browser automation, screenshots or visual checks performed.

F13.1: `/teacher/dashboard` is local/testing-only, reusing the admin layout with
teacher sidebar/header overrides and existing compact components. Anita Thapa
(TCH-005) assignments supply Class 10/A Social Studies and one configured pending
exam entry. Draft/submission counts are zero; no stored teacher marks are invented.
Remaining teacher modules explicitly remain pending and open preview notices.
Logout returns to login without session changes. A validated Teacher success mock
reveals a dashboard preview link; no authentication or authorization is established.
Automated route/state regression tests, Vite build, JS syntax, Pint and diff checks
passed. No browser automation, screenshots or visual checks performed.

Staff Login refinement: shared fluid public header with one Back to Results link,
viewport-centered responsive 400px card, configured school name and primary Login
button. Empty validation messages stay hidden until submission. Mock outcome options
and developer notes are collapsed and local/testing-only; visible mock disclaimer
and password clearing remain. Powered by NATIJA footer added. No authentication.
Seven focused route tests (102 assertions), two login state tests, syntax, Pint,
build and diff checks passed; no browser/visual checks performed.

Public header placement: inner flex container now spans full width with 24px
desktop/16px mobile horizontal padding. Branding and Staff Login sit at opposite
edges; header height, branding and main content container remain unchanged.
Five focused tests (88 assertions), build and diff checks passed; no visual checks.

Public header branding: original logo displayed at 42px height with automatic
width, 20px semibold NATIJA wordmark and 8–10px gaps. Redundant subtitle/separator
removed; 64px desktop header, centered container and page content preserved.
Five focused route tests (88 assertions), build and diff checks passed; no visual checks.

PDF control refinement: one compact primary Download PDF (Preview) button with
download icon, right-aligned in a sheet-width toolbar on portal/admin marksheets.
Existing preview handlers remain; no PDF is generated. Control is outside the
printable article and hidden by existing print rules. Focused tests, build and
formatter checks passed; no browser/visual checks performed.

Marksheet alignment: compact inline label/value rows with aligned colons and
semibold labels; subject names left-aligned, other table columns centered, with
fixed column proportions, neutral headers and thin borders. Data and A4 rules
unchanged. Focused tests and build passed; no browser/visual checks performed.

Marksheet refinement: successful student lookup shows one shared A4 portrait sheet
with identity/enrollment fields, existing mock symbol, bordered marks table, totals,
GPA/status and unsigned teacher/principal placeholders. Print, PDF Preview (message
only) and Search Again sit outside the sheet. Print CSS excludes portal controls.
No configured school address/logo or authored percentage currently exists: optional
profile props are supported and percentage reads "Not provided"; no results are
calculated. Existing fixtures and local/testing restrictions remain unchanged.
Focused Laravel tests, Node regression tests, syntax, Pint and build checks passed;
no browser/visual checks performed.

Public header: full-width white background and bottom border, outside the padded
page shell. Inner content retains the centered 1000px container; desktop height
is 64px including border, with flexible mobile height. Form/content unchanged.
Verification: 7 focused route tests (80 assertions), Pint, build and diff checks
passed. No browser or visual checks performed.

Public result refinement: `/` and `/results` share the result-first page with actual
logo, Staff Login at right, centered school heading, white bordered header and
Powered by NATIJA footer. Lookup, feedback and result summary share a 760px maximum
width. Synthetic examples sit in a collapsed local/testing-only section outside
the lookup panel. Existing validation, mock snapshots and marksheet preview remain.
Focused route/state tests, Pint, build and diff checks passed; no visual checks.

Root entry: `/` shows a minimal NATIJA homepage in local/testing and returns 404
elsewhere. The homepage embeds the shared examination/symbol/DOB lookup and
marksheet preview without login or registration. Its compact horizontal form,
school heading and top-right Staff Login follow the approved reference using the
actual branding asset and existing school data. Staff login is for administrators
and teachers only. Validation and authored mock result states remain shared.
The shared portal branding links home; its navigation links login and student results.
The former starter welcome view expected Tailwind utilities, while NATIJA uses
Bootstrap; portal Vite entries and CSS/JS imports match the current asset build.
Verification: focused homepage/login/result route tests, Pint and Vite build passed.
No browser or visual checks performed.

F10.2: `/results` is a local/testing-only synthetic student lookup with examination,
mock symbol and AD birth date inputs. Published, invalid, unpublished and empty
examples reuse existing snapshots; unpublished responses reveal no identity matches.
The admin and portal share a Blade marksheet component and DOM renderer. Input changes
clear prior results. No authentication, requests, storage, calculation or publication.
Checks passed: 34 Laravel tests (163 assertions), 38 Node tests, Vite build, Pint
and affected JavaScript syntax checks. No browser or visual checks performed;
responsive appearance remains for manual verification.

F10.1: `/login` is a local/testing-only shared Admin/Teacher mock interface with
identifier/password validation states and a visibility toggle. An explicit outcome
selector demonstrates responses, not authentication. Password values are never passed
to preview helpers, compared, transmitted, logged or persisted; the field is cleared
after attempts/page exit. No session or access grant is created, and POST has no handler.
Checks passed: 32 Laravel tests (155 assertions), 34 Node tests, build, Pint and JS
syntax checks. No browser automation, screenshots or visual checks were performed.

F09.2: examination settings derive example grade labels from an existing mock
marksheet, with percentage bounds and GPA values intentionally unset. Users can edit
the presentation rows; structural validation checks complete numeric rows, increasing
non-overlapping range interiors, unique labels and nonnegative GPA. Endpoint inclusion,
coverage and official GPA scale are not decided. No grade assignment or calculation runs.
Logo/DOB/grades/snapshot display preferences affect an inline mock sample only. Save
deep-copies state in memory; Cancel restores that snapshot. No other pages or real
marksheets are changed. Final checks passed: 30 Laravel tests (148 assertions),
32 Node tests, Vite build, Pint and JS syntax checks. No browser automation, screenshots
or visual checks were performed; owner manual verification remains outstanding.

F09.1: `/admin/settings` provides a single-school profile with name, address, contact,
email, principal and local raster logo preview. Save/Cancel operate in page memory;
logo object URLs are revoked when unused/on page exit. No upload, persistent storage,
application branding changes or database writes occur. PNG/JPEG/WebP type/size and
image decode checks precede preview; profile fields receive basic validation.
Checks passed: 30 Laravel tests (143 assertions), 29 Node tests, build, Pint and
JS syntax checks. No browser or visual checks were performed.

F08.2: `/admin/marksheets` offers authored A4 marksheet examples for STU-0006 in
First/Second Terminal. Identity/enrollment and total/revision match the existing result
snapshots. Historical subject labels, individual marks, grades, GPA and Pass status
are explicit display fixtures, not grading rules or calculations. Missing/stale examples
stay empty and disable print/PDF controls. The paper prominently states MOCK and
NOT AN OFFICIAL MARKSHEET, including in print. School address/code are labeled samples.
Print opens the user's print dialog; PDF Download (Preview Only) displays a notice and
generates/downloads no file. Named A4 print styles hide application chrome and filters
for reports and marksheets. No dependencies, PDF generation or database writes added.
Checks passed: 28 Laravel tests (136 assertions), 27 Node tests, Vite build, Pint and
JS syntax checks. No browser automation, screenshots, visual or actual print checks
were performed; owner manual print/layout verification remains outstanding.

F08.1: `/admin/reports` provides exam summary, class/section results and a subject
performance subset. Session/exam/class/section filters scope all reports; subject
filter affects only subject performance. Means are explicit fixtures, not calculated.
Incomplete results and missing snapshots produce empty states. Checks passed:
26 Laravel tests (129 assertions), 23 Node tests, build, Pint and JS syntax checks.
No browser or visual checks were performed.

F07.1: `/admin/results` filters existing exam/class/section scopes. Incomplete Final
Examination marks block preview processing. Complete Second/First Terminal snapshots
reference existing students/enrollments and contain explicit display-only scores.
Loading a snapshot performs no grading or result calculation. Drafts are not shared
across pages. Checks passed: 24 Laravel tests (117 assertions), 14 Node tests, build,
Pint and Node syntax checks. No browser or visual checks were performed.

F07.2: merit preview uses explicitly authored fixture order/ranks after a complete
mock snapshot is loaded. Section filtering retains the original mock cohort ranks;
there is no sorting/ranking algorithm, eligibility calculation or tie policy.
Checks passed: 24 Laravel tests (119 assertions), 16 Node tests, build, Pint and
Node syntax checks. No browser or visual checks were performed.

F07.3: confirmation dialogs simulate verification then publication for the exact
loaded mock snapshot and full exam/class cohort. Preview statuses are isolated by
exam, cancellation leaves state unchanged, stale revision/status/selection checks
reject old confirmations, and repeated publication previews are blocked. Only local
display state changes; source snapshots, exam statuses, marks and public access do not.
These UI guards do not approve real verification/publication policies or provide
authentication. Refresh resets preview state. No formulas or ranking algorithms added.
Final checks passed: 24 Laravel tests (124 assertions), 21 Node tests, Vite build,
Pint and Node syntax checks. Browser automation, screenshots and visual checks were
deliberately not performed; owner manual verification remains outstanding.

F06.1: `/admin/marks-entry` selects an exam, its class, section and configured subject.
The roster reuses explicit exam participation and stable enrollment/student fixtures;
cross-class/subject requests yield no rows. Processed/published exams are read-only.
Checks passed: 22 Laravel tests (105 assertions), 3 Node scope tests, Vite build,
Pint and Node syntax checks. No browser automation or visual checks were performed.

F06.2: theory/practical inputs use the selected exam's maximums; zero-maximum
components are disabled as not applicable in this preview. The existing seed remains
theory-only; Node fixtures also exercise nonzero practical limits. Blank marks stay
missing, numeric zero is valid, and marking absent clears both component values.
Per-row validation and progress count complete, absent and invalid entries, not results.
Draft snapshots preserve partial entries and raw decimal strings in memory. Scope
changes preserve edits; snapshot comparison detects changes made through another
section scope. Submission preview requires every selected participant to have valid
applicable marks or explicit absence, without official submission, locking or grading.
Actual absent/submission/precision policies remain pending; no pass criteria are assumed.
Final checks passed: 22 Laravel tests (111 assertions), 11 Node tests, Vite build,
Pint and Node syntax checks. Browser automation, screenshots and visual verification
were deliberately not performed; owner manual verification remains outstanding.

F05: `/admin/examinations` provides three browser-only setup panels.
- F05.1: session/class filters, Add/Edit, type, AD date range and mock status.
  Processed/published examples are read-only; existing exam scope is fixed during edits.
  Build and 20 tests (93 assertions) passed before the separate commit.
- F05.2: subject maximum marks, total pass marks, theory/practical maximums.
  Pass marks have no assumed default; the seed is explicitly unconfigured. Inputs
  check nonnegative bounds, pass <= full and component sum == full, not grades or results.
  Build and 20 tests (96 assertions) passed before the separate commit.
- F05.3: one illustrative schedule slot per configured subject, constrained to the
  exam date range with end time after start. Date edits cannot strand existing slots.
  An explicit synthetic participant roster references stable enrollment IDs. Manual
  symbol previews preserve leading zeros and reject duplicate nonblank values in that
  mock exam. No automatic allocation, eligibility inference or official symbol issue.
  Official numbering scope, scheduling/clash rules and grading policies remain pending.
  Final regression: 20 tests passed (99 assertions); Vite build and Pint passed.

F05 browser verification covered Add/Edit, empty/read-only states, date/time errors,
subject bounds and totals, duplicate configurations/schedules/symbols, leading zeros,
and 320px/1440px layouts with no console errors. Node fixture checks verified schedule
references, participant academic scope, symbol uniqueness and unset pass defaults.
No database, backend state transitions, result calculation, publication or dependencies added.

F04.1: `/admin/teachers` provides synthetic teacher ID/name/contact/email/status
records, search/status filters, Add/Edit dialogs and details. Teacher IDs stay stable;
no authentication or accounts are implemented. Build and 16 tests (81 assertions) passed.

F04.2: `/admin/teacher-assignments` uses the shared teacher fixture and the same
session/class/subject examples as the academic previews. Dependent filters and Add/Edit
forms constrain the sample academic scope. Exact duplicate session/teacher/class/section/
subject combinations are rejected, including during edits; the current row is excluded.
Multiple-teacher eligibility and real assignment rules remain pending approval.
Changes reset on navigation/refresh; no cross-page persistence or database writes.
Build and 18 tests (87 assertions) passed. Browser checks covered teacher creation,
editing/details, filters, assignment Add/Edit/duplicates, empty states and 320px/1440px
layouts. No browser console errors observed.

F03: `/admin/students` uses separate synthetic identity and enrollment arrays, with
session/class/section/status/search filters and 8-row pagination. Add/Edit separates
personal details from academic fields; stable IDs are generated for new mock identities.
Edit keeps the selected enrollment's session fixed and preserves other enrollments.
Details show identity plus enrollment history. DOB uses AD; contact fixtures use
reserved example.test addresses. Preview-only roll checks use session/class/section;
these constraints do not approve school allocation or enrollment policies.
No database writes, deletion or cross-page persistence. Browser checks covered paging,
empty states, filters, Add/Edit, duplicate rolls, stable IDs and history display.

Official Nepali branding: the original owner-supplied PNG is preserved under
`public/images/branding/`. Shared Blade logo and favicon components now serve the
sidebar, mobile header and document heads. Compact display assets retain the
artwork's colors and proportions. Desktop collapse and mobile offcanvas behavior
are preserved. Login branding is deferred by the owner because no login view
exists. See [branding.md](branding.md) for asset details and component usage.
Validation: production build, 14 existing tests (69 assertions), Pint and diff
checks passed. Browser checks covered 320/390/768/1024/1440px, sidebar
collapse/restore and mobile drawer open/close; no page overflow or console
errors observed. Original file identity, exact cropped pixels and all four ICO
sizes were verified. No backend, dependency or database changes; no deployment.

F02.3: `/admin/subjects` adds a compact subject code/name/class/status table,
session/class filters, search, empty states and Add/Edit dialogs. Synthetic subject
codes are checked for duplicates within the selected sample session and class.
No database writes or cross-page persistence; refresh restores fixtures. Sample
status and code scopes are UI examples, not approved academic policies.
Browser checks: filters, empty session/search, duplicate feedback, Add/Edit, refresh
reset, and 320px/1440px layouts passed without console errors.

Classes layout refinement: aligned fixed-width columns, compact filter surface,
33px rendered rows, text Edit actions, and live counts in panel headings. Existing
forms and filtering retained. Build and 10 tests (53 assertions) passed; desktop/mobile
browser checks verified counts, session changes, Edit dialog and no page overflow.

Sessions refinement: compact filters, no redundant panel heading, muted status labels,
and one footer notice. Build and 8 tests passed before the separate refinement commit.

F02.2: `/admin/classes` provides session-scoped mock classes and sections, search,
empty states, and Add/Edit dialogs. Duplicate checks apply within a sample session
for classes and within a sample class for sections. Renaming a class preserves its
section references. These are UI examples, not approved school constraints.
No database writes; all changes reset on refresh. Build and 10 tests (53 assertions)
passed; browser checks covered filters, search, Add/Edit, duplicates, parent references,
refresh reset and 320px/1440px layouts.

F02.1: `/admin/academic-sessions` adds browser-only sample sessions, search/status
filters, empty state, and Add/Edit dialogs with duplicate-name and date-range feedback.
Changes reset on refresh; AD ranges, BS labels and statuses are illustrative and do
not establish school calendar or activation policies. No database writes or POST routes.
Validation: Vite build and 8 tests (45 assertions) passed; browser checks covered
search, filters, adding/editing, validation, refresh reset, and 320px/1440px layouts.

Owner-approved scope: implement the supplied dashboard reference using Blade,
Bootstrap 5, synthetic data, and local interactions. No domain backend or migrations.
Existing planning drafts remain subject to their recorded approval gates.

- Toolchain verified: PHP 8.3.30, Laravel 12.77.0, Composer 2.9.4, Node 24.18.0, npm 11.16.0.
- Foundation: Bootstrap 5.3.9 replaces the starter Tailwind integration; Vite builds
  local assets. Design tokens live in `resources/css/tokens.css`.
- Setup: `npm ci`, `npm run build`; tests: `php artisan test --do-not-cache-result`.
- Local database remains unconfigured. File sessions allow frontend preview without
  changing database configuration; `.env` remains ignored.
- Shared layout: reusable sidebar, header, functional menu icons and navigation items; Bootstrap
  collapse, offcanvas and dropdown controls. Unimplemented destinations explain their
  preview status without modifying records.
- Preview: `/admin/dashboard`, available only in local/testing environments.
- Shared layout validation: Vite build, Pint and 4 tests (9 assertions) passed;
  all three collapsible menus, preview modal and 390px mobile drawer checked in browser.
- Dashboard: reference-based statistics strip, examination progress/status table,
  pending work and recent activity. One synthetic fixture supplies all panels.
  First Terminal is published; Second Terminal awaits verification; Final Examination
  has 7/9 subjects entered. These labels describe mock
  presentation states, not approved backend transition rules.
- Dashboard validation: Vite build, Pint and 6 tests (33 assertions) passed. Browser
  checks covered desktop (1440px), mobile (390px/320px), tablet overflow (1024px),
  navigation, notifications and preview action dialogs. No database or domain writes.
- Density refinement: primary `#365D85`, background `#F5F6F8`, 224px sidebar,
  56px header, 14px body and 22px page heading. Compact text-only statistics,
  navigation, buttons and tables; decorative icons, avatar and notification bell removed.
- Refinement validation: Vite build, Pint, diff checks and 6 tests (38 assertions)
  passed. Browser checks at 1440/1024/390/320px confirmed responsive sizing,
  menu collapse, drawer, account dropdown and keyboard dismissal of preview dialogs.
