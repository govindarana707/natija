# B07 Examination configuration

Authority: original B07 roadmap (docs/17), D05/A07 (docs/19), integrity contracts (docs/20). This isolated batch preserves the parallel Teacher checkout.

## Type catalog

Admin-only database-backed search, counts, pagination, create and rename. Names use NFC, trim, collapsed whitespace and case-insensitive normalized uniqueness. Referenced and inactive types are read-only; deletion and unsupported type lifecycle changes are unavailable. The existing staff session, role, active-account and mandatory-password boundaries remain. Writes lock school/actor and audit atomically; audit failure rolls back changes. No schema changes, seeds or development data writes.

Verification: 3 focused isolated MySQL type and staff-route tests passed (254 assertions); Pint and diff checks passed. No browser checks.

## Draft examination creation and listing

Admin-only real listing/search, session/class/type/status filters, deterministic pagination, counts, details and Draft creation replace the synthetic examination page. A school/actor/session lock and global Examination sequence allocate EXM000001 through EXM999999 atomically with classes and audit. Missing/stale sequences with existing exams fail closed for approved reconciliation; exhaustion does not wrap. Names normalize NFC/trim/whitespace/case and remain unique within the session. Explicit confirmed BS year is required and never inferred. Single/multiple Active class offerings must match the selected Planned/Active session. The chosen policy must already be Active and explicitly approved; no grading policy or academic values are seeded. Each class pins its policy revision.

Client-controlled code/status/revisions and unsupported fields are rejected. Seven approved states are displayed accurately, but no status-changing endpoint is exposed: roster/scheduling/marks/result readiness belongs to deferred services and cannot be replaced by client readiness flags. Roster finalization, scheduling and symbols remain outside this batch. Existing local/testing route restrictions remain.

Verification: 8 focused type/header/route tests passed (372 assertions), including multi-class scope, duplicate names, decimal-independent header validation, invalid policy, audit rollback, exhausted/stale sequence, two-connection lock contention, Teacher denial, stale session and production restriction. A route-controller import integration defect found by these checks was corrected. No development database changes or browser checks.
