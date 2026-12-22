# F14 — Final Frontend Audit

Audited revision: `ecc9667` (before this documentation-only commit).
Scope: Admin, Teacher, Student Result and Staff Login previews. Source review and
automated checks only; no browser automation, screenshots or visual inspection.
Application code was not changed. Existing README/planning changes were preserved.

## Verdict

**Conditional frontend freeze; not an unconditional acceptance or production release.**
No broken rendered route/asset or production preview exposure was found. Resolve or
explicitly accept the P2 frontend findings and complete manual review before final
frontend sign-off. Deferred backend functions do not need implementation for a mock
frontend freeze, but remain mandatory before a real deployment.

## Prioritized findings

| Priority | Finding and evidence | Disposition |
| --- | --- | --- |
| P2 | Admin dashboard Enter Marks, Generate Result and pending-work buttons still open the generic placeholder modal even though Marks Entry and Results previews exist (`resources/views/admin/dashboard.blade.php:10`, `:11`, `:49`). | Frontend navigation gap; connect existing previews or explicitly label these shortcuts unavailable. Not a missing backend calculation. |
| P2 | Dashboard activities assign Sita to Class 10 Mathematics and Ramesh to Class 10 Science (`resources/data/admin-preview.php`); their assignment fixtures are Class 9 Mathematics and Class 9 Science (`resources/js/assignment-mocks.js`). Final-exam configuration contains only Class 10 Social Studies (`exam-mocks.js`), while pending work says Science. | Actual mock-data inconsistency. Reconcile narrative/scope fixtures; do not invent academic rules. Dashboard aggregate counts/progress are illustrative, not computed from small fixture rosters. |
| P2 | Invalid UTF-8 byte `0xB7` appears in `resources/views/admin/academic-sessions.blade.php:3` and `resources/views/layouts/admin.blade.php:18`, both declaring/rendering UTF-8 pages. | Actual source encoding defect; footer separator can render as a replacement character. Syntax/render tests do not detect this. |
| P2 | Administrator success login preview returns a message only; only Teacher success exposes a dashboard preview link (`resources/js/login-preview.js:25`). | Frontend discoverability gap, not failed authentication. Admin preview remains reachable directly and through its own navigation. Decide whether to add an explicit mock dashboard link. |
| P3 | Academic class/session and subject catalogs are repeated in `classes.js`, `subjects.js`, `assignment-mocks.js` and `student-mocks.js`. `welcome.blade.php` is unused. | Maintenance/cleanup opportunity; no duplicate rendered IDs found. Shared staff layout, header, marks-entry form, marksheet, PDF control and public header are reused. No refactor performed. |

No P1 issue was confirmed within this audit's source/automated scope. This is not a
security certification or evidence that all interactive states work in a browser.

## Intentional limitations / backend handoff

- All 21 named preview pages are local/testing-only and return 404 in production.
  No real login, authorization or account registration is implemented. Teacher
  assignment filtering and read-only locks are UI simulations, not access control.
- Admin Account settings still opens an explicit placeholder (`components/admin/header.blade.php:20`);
  admin account management needs a defined destination in the authentication phase.
  Teacher Account settings correctly uses My Profile and its existing password form.
- Save/edit/draft actions reset on refresh; cross-page persistence, transactions,
  server validation, error responses, audit trails and concurrency are deferred.
  Teacher submission examples are alternative snapshots, not a transition history
  or persisted records from Marks Entry. Dashboard counts remain a separate sandbox.
- Grades, GPA, totals, ranks, reports and publication states are authored fixtures.
  Approved grading/pass/rounding/tie/correction rules and real processing are pending.
  Preview publication does not unlock public records; lookup uses original published
  snapshots and generic symbol/DOB mismatch responses.
- Excel selection checks filenames only; templates, validation rows and Apply Marks
  are simulated. Actual XLSX generation/parsing and server validation are deferred.
  PDF buttons show preview notices; DomPDF integration is pending. Print CSS exists.
- School settings remain page-local. No configured marksheet address/school logo or
  authored percentage currently exists; optional props are supported and percentage
  reads “Not provided.” Do not fabricate values. Password-change preview clears inputs
  and never verifies or stores credentials; official password policy remains pending.
- Empty/filter/validation states exist in listing and pure state helpers, including
  marks limits/absence, lookup failures and read-only submissions. Coverage is weaker
  for DOM event wiring, native form constraints, focus, responsiveness and print output.

## Checks actually executed

| Check | Outcome |
| --- | --- |
| `npm run build` | Production Vite build passed; no dependencies installed. |
| `php artisan test --compact --do-not-cache-result --no-coverage --no-ansi` | **48 passed, 373 assertions**; configured SQLite `:memory:`, array session/cache. No migrations run. |
| `node --test --test-reporter=dot tests/Frontend/*.test.mjs` | **60 passed**. |
| `vendor\bin\pint --test` | Passed, no formatter writes. |
| `php -l` on app/bootstrap/config/routes/database/tests/resources PHP files (excluding generated cache) | **91 files passed**, including raw Blade source. Compiled Blade behavior was additionally exercised by route rendering. |
| `node --check` on resource JS, frontend test MJS and Vite config | **59 files passed**. No separate JS/CSS linter is configured in package.json. |
| `git diff --check` | Passed. |
| One-off in-process Laravel kernel/link audit (no browser) | **21/21 routes** return 200 in local and testing; **21/21** return 404 in production. **285 internal link references**, **167 local asset references**, no unresolved targets/fragments and no duplicate IDs in rendered pages. Dynamic JS-created links/dialogs were not browser-exercised. |

## Manual review checklist — not performed

- [ ] At 320/390/768/1440px, inspect header/card alignment, overflow, sidebars,
  filters and table scrolling across all four interfaces.
- [ ] Keyboard-test menu toggles, active links, dialog focus/escape/return, field
  labels, password visibility and error announcements; verify contrast and zoom.
- [ ] Exercise add/edit/search/pagination, required/duplicate/invalid input, empty
  scopes, draft progress, submit/cancel/read-only locks and simulated import errors.
- [ ] Test submitted/verified/returned examples, remarks and correction scope;
  confirm alternative-state filters do not imply real transitions or persistence.
- [ ] Exercise published/invalid/unpublished/empty student lookup and Search Again;
  confirm prior identity/marks clear. Inspect long names and blank/absent/zero marks.
- [ ] Inspect A4 print pagination, borders, signature spacing and single mock notice;
  verify toolbars are hidden and PDF controls never claim a generated file.

Recommended next step: owner review of this audit, approval for small P2 frontend
corrections, then manual acceptance/freeze. Backend development requires its own
approved business-rule and security work; no implementation was authorized by this audit.
