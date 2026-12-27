# B07 prerequisites / B08 marks entry and submission

## Initial grading policy

Explicit Admin confirmation provisions NATIJA Initial D06 version 1 and the exact approved eight D06/A04 bands. Provisioning is atomic/audited and retries return only an identical approved policy; mismatches fail without overwriting. No automatic seeding, calculations or regulatory-compliance claim. Existing referenced-policy/band triggers remain authoritative. Focused isolated MySQL checks: 4 passed /366 assertions, including protected-route boundaries, exact NG/top bands, idempotency, authorization, audit rollback and referenced immutability. No development/production provisioning was executed.

## Approved lifecycle prerequisites

Normal explicit Admin transitions only: Draft → Scheduled requires approved supported policy/configuration, finalized rosters, symbols for Included participants and complete conflict-free applicable schedules. Scheduled → In Progress requires the Kathmandu start date reached. In Progress → Marks Entry requires the end date reached and every scheduled interval finished. Lock/revalidate state/revision/readiness and audit each operation. Processing/Completed/Archived remain unavailable pending their readiness services.

## Zero optional-choice amendment proposal — NOT applied

Smallest auditable examination-specific amendment: add nullable optional_zero_confirmed_by (users FK, RESTRICT) and optional_zero_confirmed_at (UTC DATETIME(6)) to exam_participants, with a paired-NULL CHECK and FK index. Confirmation is Admin-only for that participant/reference date under existing exam/roster revisions; finalization must revalidate zero effective choices. Any changed provisional placement/reference/applicability invalidates confirmation; finalized confirmation is immutable. This avoids sentinel choices, JSON conventions and enrollment-wide ambiguity across examinations. Requires explicit schema approval before migration or use; the current zero-choice finalization gate remains closed. Historical eligibility and processed/published correction gates are unchanged.

## Implemented lifecycle controls

The three approved explicit transitions now revalidate readiness transactionally under the existing parent/student/scope/exam locks and revision token. Initial scheduling requires supported approved D06 policy/bands, valid components, confirmed rosters, current symbols/year lock and conflict-free applicable schedules. Kathmandu start/end boundaries and the latest scheduled interval gate opening marks entry. Later/reverse/skipped states fail closed. Schedule editing and lifecycle share the same conflict predicate. Focused lifecycle, affected schedule-conflict and protected-route checks: 5 passed /436 assertions, including exact timezone/interval boundaries, readiness failures, stale requests, roles and audit rollback. No automatic transitions or development writes.

## Real marks drafts

Admin and current assignment-scoped Teacher pages now use the same database-backed compact editor. Queries project frozen Student ID/name/roll and permitted marks only, repeat current authorization in roster SQL, and preserve confirmed rosters after enrollment changes. Writes lock actor/profile/student/academic/assignment/exam/batch/entries, recheck effective authorization after lock waits, and validate exact scope, exam/config/roster/batch/row revisions. Only Marks Entry state permits ordinary editing; processing/publication history and Submitted/Verified batches fail closed.

Decimal input is validated as integer hundredths before storage; excessive precision/scientific/negative/out-of-range values and inapplicable component data are rejected. Zero, missing and component absence remain distinct. Partial page saves preserve omitted fields; no-op saves do not advance versions. Real changes preserve original authorship, advance draft/class-source revisions and audit atomically. Pass/max configuration is checked without calculating grades or academic pass/fail. Excel remains deferred.

First focused draft/Teacher/route run: 4 passed, 2 render failures from a Blade PHP-block syntax issue. Fixed the template and rechecked only affected cases plus new post-lock assignment-expiry coverage: 3 passed /106 assertions. Other checks covered precision/scope tampering, two-connection batch contention, stale revisions and audit rollback. Node syntax and production build passed after the small absence-toggle asset change. Preview-only menu assertions for the marks page moved to real-data Teacher integration coverage; no authorization assertions were discarded. No development-data mutations or full regression.
