# B07 prerequisites / B08 marks entry and submission

## Initial grading policy

Explicit Admin confirmation provisions NATIJA Initial D06 version 1 and the exact approved eight D06/A04 bands. Provisioning is atomic/audited and retries return only an identical approved policy; mismatches fail without overwriting. No automatic seeding, calculations or regulatory-compliance claim. Existing referenced-policy/band triggers remain authoritative. Focused isolated MySQL checks: 4 passed /366 assertions, including protected-route boundaries, exact NG/top bands, idempotency, authorization, audit rollback and referenced immutability. No development/production provisioning was executed.

## Approved lifecycle prerequisites

Normal explicit Admin transitions only: Draft → Scheduled requires approved supported policy/configuration, finalized rosters, symbols for Included participants and complete conflict-free applicable schedules. Scheduled → In Progress requires the Kathmandu start date reached. In Progress → Marks Entry requires the end date reached and every scheduled interval finished. Lock/revalidate state/revision/readiness and audit each operation. Processing/Completed/Archived remain unavailable pending their readiness services.

## Zero optional-choice amendment proposal — NOT applied

Smallest auditable examination-specific amendment: add nullable optional_zero_confirmed_by (users FK, RESTRICT) and optional_zero_confirmed_at (UTC DATETIME(6)) to exam_participants, with a paired-NULL CHECK and FK index. Confirmation is Admin-only for that participant/reference date under existing exam/roster revisions; finalization must revalidate zero effective choices. Any changed provisional placement/reference/applicability invalidates confirmation; finalized confirmation is immutable. This avoids sentinel choices, JSON conventions and enrollment-wide ambiguity across examinations. Requires explicit schema approval before migration or use; the current zero-choice finalization gate remains closed. Historical eligibility and processed/published correction gates are unchanged.
