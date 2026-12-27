# B04.4 - Classes, Sections, Offerings and Cohorts

## Master management

Database-backed existing Classes & Sections page with projected reads, literal search, validated session filter, deterministic independent 15-row pagination, matching/total counts and empty states. Recent-session choices are bounded to 100. Models, design tokens, panel/table styles and authentication boundaries are reused.

Admin-only class/section creation and editing use separate scoped policies, strict input allowlists, NFC/trim/case/whitespace canonical master names and database uniqueness. Class display order respects the existing unsigned-smallint range. Official display spelling is retained. All writes serialize on the school singleton and revalidate the locked actor/version before writing a master and allowlisted audit event in one transaction. Referenced or archived masters are read-only through ordinary operations; no archive/delete/reopen or reference rewrite operation is added.

Master verification: 5 isolated MySQL functional/negative/atomicity tests passed / 88 assertions. Production Vite build passed. No development database writes, browser checks, seeding, migrations or schema changes. The framework policy regression remains explicit about newly approved mutation permissions; it does not grant a global Admin bypass.

## Offerings/cohorts

Completed independent slice: session-wise offerings with explicit Sectioned/Sectionless choice; Sectionless creates exactly one real cohort with NULL section in the same transaction (no fake section master). Sectioned offerings accept explicit section cohorts separately. Only existing Planned/Active sessions, active masters and active offerings accept setup writes. Closed/Archived sessions are immutable; offering/cohort statuses are not changed by these endpoints.

Master/class/session and parent-offering/section references are validated and locked. Offered class/session scopes and offering/section scopes are unique, including closed historical cohorts. The existing NULL-safe unique key and generated mode FK remain authoritative. No mixed modes, section ID 0, reassignment of historical IDs or direct scope/status updates are permitted. Mode conversions, cohort/offering closures, archive/reopen/delete and historical master corrections remain deferred. The school singleton, actor epoch/policy recheck and transactional audit rules apply to all writes, including both audit events for a Sectionless offering/cohort.

The existing management page has offerings/cohort tables with matching/total counts, session/search filters, deterministic independent pagination, empty states and bounded eager-loaded labels. Form master choices use up to 100 matching active masters independent of the session filter, allowing first-time setup in a new session. The newest 100 sessions plus an explicitly selected older session are available; search narrows master choices. No unbounded roster/identity data is fetched.

GET /teacher/academic-scope is a read-only authenticated Teacher integration endpoint, not an administrative page grant. It requires the exact five-key B03 assignment context (including explicit nullable section_id), delegates current ownership/effective-date/account checks to existing scopes/Gates, and returns only approved class/section/offering/cohort projections. No status/control fields, private/student data, cross-scope catalogue or mutation permission is exposed. Existing Teacher preview pages are preserved.

Verification: 12 unique B04.4 functional cases pass across focused runs (5 master, 5 placement/listing, 2 Teacher scope). The initial combined placement/Teacher/master run had 9 passes and 2 fixture failures: freshly created Teacher principals lacked their auth_version attribute; fixtures were corrected to carry the database epoch, without weakening middleware. Final Teacher endpoint recheck: 2 passed / 51 assertions; new-session selector check: 1 passed / 10 assertions. Teacher endpoint rechecks cover valid Sectioned/Sectionless scopes, forged IDs, wrong academic scopes, valid other-Teacher profile ownership, inactive/future/expired assignments and revoked sessions. Placement cases cover duplicates, NULL/mixed-mode rejection, forged parent scope, immutable sessions/history, archived class, atomic two-event rollback and new-session selectors. The targeted existing policy matrix passed /147 assertions after each permission registration change.

Pint, affected PHP/JS syntax, UTF-8, diff checks and the changed-asset production build passed. No full regression, browser/visual checks, schema/dependency changes, development-data writes or deployment.

## Manual review and remaining gates

As an Admin with completed first password change, open /admin/academic-sessions and /admin/classes. Verify Planned non-overlap and edits, explicit activation/second-Active rejection, and Closed read-only display. Closure remains disabled regardless of apparent emptiness. Create class/section masters, an offering in a selected session, and Sectioned cohorts or explicit Sectionless configuration; retry duplicates and search/filter/page results. Referenced masters become read-only. These manual writes are owner actions, not automated test data.

Closure needs the downstream atomic readiness services and approved cancellation/disposition semantics described in document 35. Historical conversions and destructive/closure operations are not implemented. Stop after B04.4.
