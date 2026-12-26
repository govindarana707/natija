# B03.1 — Read-only Teacher Assignment-Scope Authorization

## Scope and authority

Implemented only read authorization/query scoping, following [roadmap B03](17-FRONTEND-FREEZE-BACKEND-HANDOFF.md), [schema contract](19-DATABASE-SCHEMA-AND-RELATIONSHIP-DESIGN.md) section 15/general temporal rules, and [integrity contract](20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md) assignment changes. The pending [B02 reconciliation](30-B02-COMPLETION-ROADMAP-RECONCILIATION.md) was committed/pushed separately as `c10d99c` and verified on origin/main.

## Implemented read contract

`TeacherAssignment::query()->accessibleTo($actor, $scope)` and the registered `TeacherAssignmentPolicy` share one SQL predicate. Policy `viewAny` requires a matching readable assignment; `view` additionally verifies the persisted target assignment ID. Missing scope, invalid values, guests, Admins and unsupported roles deny by default. There is no Admin bypass or assignment create/update/delete permission in this Teacher-only read layer.

The server supplies the authenticated User, never a request-selected teacher/user ID. Actor eligibility reuses the existing Teacher portal permission. SQL independently checks the current linked Teacher/User, exact Teacher role, Active account, completed mandatory change and unchanged auth_version, so cached profiles/principals cannot retain a revoked grant. Active here is the approved account state; no employment-status-to-account rule is invented.

Required scope keys, with no extra keys:

| Key | Meaning |
| --- | --- |
| session_id | Academic session belonging to the class offering |
| class_offering_id | Session/class offering, not a class master ID |
| cohort_id | Exact cohort in that offering |
| subject_offering_id | Exact assigned subject offering in that same class offering |
| section_id | Exact cohort section, or explicit NULL for sectionless |

Identifiers must be positive integer values or valid decimal integer strings; arrays, booleans, floats, zero, overflow and malformed identifiers fail closed. Omitted section is not sectionless; section 0 is not a default section. Fresh relational queries verify class/session and cohort/subject-offering alignment rather than trusting supplied IDs or loaded model attributes.

Only assignment status Active is readable, with `starts_at <= current UTC time` and `ends_at IS NULL OR ends_at > current UTC time`. The start is inclusive and end exclusive, as already approved. Explicit microsecond timestamp bindings preserve DATETIME(6) boundaries. Planned, Ended, Cancelled, future and expired assignments deny. No caller-selected historical time is accepted.

No blanket parent lifecycle filter is introduced: closed historical cohorts do not themselves cancel existing responsibility, and mode conversion does not grant access to the replacement cohort. Assignment status/interval and exact historical scope remain authoritative. No assignment or original authorship is changed by reading; assignment overlap/reassignment workflows remain future services.

## Reuse and endpoint boundary

Use existing auth, EnsureStaffSession and Teacher role middleware for future HTTP entry points. This query/policy layer evaluates the server-selected principal; it does not replace authentication or validate an HTTP session by itself. The existing mandatory-password/session guard remains required.

For collections authorize `viewAny` with `[TeacherAssignment::class, $scope]`, then read/paginate the scoped query. For a bound record authorize `view` with `[$assignment, $scope]`, then fetch through the same scoped query. Build fresh queries for each operation: do not cache authorization, reuse time-bound builders across requests or remove/OR-bypass the scope filters. A mutated/cached assignment object is not an authoritative readable payload.

No application route, academic endpoint, assignment CRUD, marks service, frontend/UI, schema, permission table or dependency was added. HTTP probes exist only inside tests. Existing preview routes remain unchanged and synthetic; this does not claim assignment enforcement on a database-backed frontend that has not been implemented.

## Verification

- New isolated MySQL scope/policy suite: **10 passed / 344 assertions**. Covers owner/cross-teacher scope, session/class/cohort/section/subject mismatches, malformed/forged IDs, cached-object tampering, UTC microsecond boundaries, inactive/future/expired assignments, missing profiles, live account/session-epoch changes, sectionless cohorts, reassignment/history and closed-cohort conversion.
- The test-only HTTP probe confirms valid reads, 403 missing/foreign scope, revoked-session login redirect, mandatory-password redirect and guest login redirect using existing middleware.
- Existing role-matrix and assignment-model regression subset: **7 passed / 266 assertions**. Pint, PHP syntax, UTF-8, documentation-link and diff checks passed. Read-only cleanup inventory confirmed zero owned test schemas remain. No full regression suite or browser checks were run.

## Deferred work and gates

Real endpoint wiring, assignment CRUD/overlap validation, official academic/profile data integration, marks/roster/state authorization, imports, publication and PDF/public grants remain future approved tasks. This read permission never grants a marks or academic mutation. Existing business-policy gates, first-admin/backfill protection and frontend freeze remain unchanged. No implementation blocker is identified; stop after B03.1.
