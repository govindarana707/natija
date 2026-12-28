# B04.3 - Academic Session Lifecycle

## Approval and compatibility

B04.1 20eae17 and B04.2 ea5fad9 were verified on origin/main before this batch. The owner subsequently approved non-overlapping inclusive date ranges between Planned sessions (including creation), validated Planned edits with reference protection, explicit activation and no automatic replacement of an Active session. This replaces the earlier permissive overlap test; no database CHECK or schema was changed.

Stored Completed displays as Closed. Archived remains read-only with no newly granted transition. Only Planned -> Active is implemented. Closed/Archived and Active label/date edits, reopening and permanent deletion remain denied. Existing historical references are never rewritten. Planned edits are blocked if class offerings or examinations reference the session; enrollment and other academic references are covered through offerings. No migration/backfill of existing records occurs.

Session creation/edit/activation serialize on the school singleton, then lock/recheck the actor and affected session in approved order. Planned overlap checks run inside this serialized transaction. Activation requires explicit checkbox confirmation and refuses another Active session; generated database uniqueness remains a second guard. Each successful write has an atomic allowlisted Staff audit event. Failed auditing rolls back the write.

## Closure deliberately unavailable

The owner requires atomic checks for all of the following before enabling closure:

- Examinations in Draft, Scheduled, In Progress, Marks Entry or Processing.
- Required marks batches in Pending, Draft, Submitted or Returned for non-cancelled exams.
- Incomplete required result processing, verification or publication.
- Unresolved marks corrections or result revisions.
- Unresolved Pending enrollments.
- Active enrollments without approved completion, promotion, repetition, graduation or withdrawal disposition.

Examination statuses match the listed names but currently have no cancellation status. Marks-batch statuses match. Enrollments have Pending/Active and terminal disposition vocabulary, but no separate future-disposition approval record. Result-run Running/Complete/Failed and result/publication revisions do not alone prove closure readiness. Cancellation semantics, required-workflow applicability, correction readiness and approved end-of-session dispositions must be integrated by their downstream services. No speculative status or readiness service was created. The close policy always denies, no close route exists, and the UI explains the disabled control. An otherwise empty session cannot bypass these missing services.

## Verification

Focused isolated MySQL lifecycle/list/create suite: 16 passed / 248 assertions, including singleton lock contention, explicit activation, second-Active denial, historical/reference protection and audit rollback. Pint, affected syntax/UTF-8 and diff checks passed. No browser checks, development-data writes, dependency/schema changes or production deployment. Closure is not claimed complete.

## Owner-approved L30 closure refinement (not implemented)

Closure additionally requires the Kathmandu academic period to have ended; every examination resolved under approved lifecycle rules; all required marks Verified and required results processed, separately Verified and Published; no unresolved correction, withdrawal or replacement workflow; no Pending enrollment; and no Active enrollment lacking an approved terminal disposition. Never automatically dispose enrollments or close sessions. Missing readiness services fail closed. E01–E07 examination completion/archival and exceptional withdrawal rules do not bypass these conditions. The proposed versioned configuration design is in [B13](B13-SECURITY-AND-DEFERRED-OPERATIONS.md); it remains design-only pending final approval.
