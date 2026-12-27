# B04.1 / B04.2 - Academic Sessions

## Scope and authority

The owner's implementation batch calls listing B04.1 and Planned creation B04.2; these correspond to B04.1a/B04.1b in document 33, not its proposed classes/sections B04.2 numbering. The original B04 academic-management phase is unchanged.

## B04.1 - completed listing

Existing compact session table now uses projected database fields through AcademicRecordReads. Admin role, current staff session/version and completed mandatory-password change are required. Synthetic staff shell restrictions remain local/testing-only. The page uses the configured school name and current Active session label, or Not set; no fabricated session is inserted.

GET search/status/page are validated. Search is a literal substring (not a wildcard expression), statuses are Planned/Active/Completed/Archived. Ordering is starts_on descending then ID descending; pages contain 15 records. Counts distinguish matching/total records; empty database and no-match states differ. Out-of-range pages return 404. Existing styles/layout remain; no edit/lifecycle actions are enabled.

Verification: isolated MySQL listing/auth/filter suite 5 passed / 60 assertions after correcting source encoding; final out-of-range-page change recheck 1 passed / 13 assertions. Pint and diff checks passed. Tests create/drop only uniquely owned test schemas; no development data writes, full regression or browser checks. No asset changes/build required in this slice.

## B04.2 - completed Planned creation

The existing Add Session modal posts a CSRF-protected request, preserves safe old values and reopens on validation errors. Server validation requires a nonempty trimmed BS label (maximum 30 characters, no controls), real AD dates and end >= start; canonical labels are unique. Approved contracts specify no four-digit-only label format, calendar conversion or ban on overlapping Planned sessions. No extra academic rule was introduced.

A dedicated AcademicSessionPolicy extends the existing read policy with only Admin creation. No global bypass or edit/delete/activation permission was added. The request rejects every supplied field except label, starts_on, ends_on and CSRF token, including null status, IDs, generated guards and forged audit/security fields. The service explicitly writes Planned regardless of input, locks/reloads the actor, checks auth_version and current create permission, then persists the session and allowlisted Staff audit event atomically. The database unique label guards repeated/racing submissions; its duplicate exception becomes a validation error. Audit failure rolls back the new session. Only same-request UX button disabling is client-side; the server remains authoritative.

Existing read authorization regression now explicitly permits this newly approved Admin-only session creation while asserting all other unapproved academic mutations and Teacher mutations remain denied. Local/testing restrictions and existing active-account, session epoch, mandatory-change and production CSRF boundaries remain.

Verification: the final 11 unique functional cases pass across focused runs. Initial combined run: 9 passed and 2 test-expectation failures (MySQL JSON key order; production-mode CSRF enforcement). Both corrected cases passed (2 / 41 assertions); the final invalid-date addition recheck passed (1 / 29). The targeted existing record-policy matrix passed (1 / 147). Tests cover projections, filtering/pagination, valid creation, overlap/equal dates, required/type/date/length validation, forbidden fields, duplicate requests/UQ fallback, privilege/session boundaries, form recovery, production restriction and atomic audit rollback. No assertions were removed to weaken authorization; JSON values are compared after sorting keys, and production POST supplies a valid token after confirming a missing token returns 419.

Vite production build passed after replacing synthetic session JavaScript with modal focus/recovery and submit feedback only. Pint, affected PHP syntax, UTF-8 and diff checks passed. No browser checks or full regression run. No schema, dependency, development-data, account or frontend design changes. School/Admin bootstrap remains untouched. No deployment occurred.

## B04.2 boundary (historical)

Subsequent B04.3 approval and implementation supersede this stop point: see [session lifecycle](35-SESSION-LIFECYCLE.md) for Planned edits, activation, the new Planned overlap rule and deferred closure.

Editing, activation, closure and deletion were not implemented. Session lifecycle/reopening and referenced date/label edit gates remain for a separately approved slice. No policy blocker affects listing or Planned creation. Manual verification: sign in as a password-changed Admin, open /admin/academic-sessions, check empty/filter/pagination states, create a Planned session and retry its label to observe validation. Creating a session manually changes local development data; automated tests did not do so. Stop after this batch's B04.2.
