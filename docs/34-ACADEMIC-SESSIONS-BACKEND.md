# B04.1 / B04.2 - Academic Sessions

## Scope and authority

The owner's implementation batch calls listing B04.1 and Planned creation B04.2; these correspond to B04.1a/B04.1b in document 33, not its proposed classes/sections B04.2 numbering. The original B04 academic-management phase is unchanged.

## B04.1 - completed listing

Existing compact session table now uses projected database fields through AcademicRecordReads. Admin role, current staff session/version and completed mandatory-password change are required. Synthetic staff shell restrictions remain local/testing-only. The page uses the configured school name and current Active session label, or Not set; no fabricated session is inserted.

GET search/status/page are validated. Search is a literal substring (not a wildcard expression), statuses are Planned/Active/Completed/Archived. Ordering is starts_on descending then ID descending; pages contain 15 records. Counts distinguish matching/total records; empty database and no-match states differ. Out-of-range pages return 404. Existing styles/layout remain; no edit/lifecycle actions are enabled.

Verification: isolated MySQL listing/auth/filter suite 5 passed / 60 assertions after correcting source encoding; final out-of-range-page change recheck 1 passed / 13 assertions. Pint and diff checks passed. Tests create/drop only uniquely owned test schemas; no development data writes, full regression or browser checks. No asset changes/build required in this slice.

## B04.2 - next slice

Planned creation is approved for this batch but not implemented in the listing commit. Session labels are approved as BS labels up to the schema limit (30 characters); the contract does not specify a four-digit-only format or calendar-conversion rule. Do not invent one. Non-active overlap is not prohibited. Editing, activation, closure and deletion remain out of scope.
