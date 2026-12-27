# B05.5/B05.6 Lifecycle and Teacher rosters

## Owner-approved lifecycle policy scope (L01-L13)

Only Active enrollments in Active sessions qualify as sources. Transfer stays within session/class and targets a different eligible cohort. Promotion requires approved higher-class eligibility in the next chronological Planned/Active session; repetition targets the same class there. Completion/graduation require the academic period to have ended and readiness confirmation; graduation additionally needs verified final-class eligibility. Withdrawal requires reason but no academic-success prerequisite. Kathmandu business date governs operations: transfer/withdrawal take effect today within entry/session dates; other terminals close at source-session end, never early, and destinations start after source end within destination dates.

All operations require explicit confirmation, authorization, locked validation and audit; permanent IDs, retired rolls, confirmed rosters, marks/results and enrollment history are preserved. Bulk promotion is all-or-nothing, at most 100 students, preview/confirmation required; one invalid student rejects all. Retries must be idempotent with locked revalidation, no duplicate rolls, batch/individual audit. Historical reentry, Pending cancellation, unsupported progression and unspecified transitions remain deferred.

## B05.5 implemented subset: withdrawal

The dedicated endpoint closes an eligible Active source today as Withdrawn, increments enrollment revision and records reason/actor and before/after status in the same transaction. Existing confirmation authorship, Student identity/status, cohort/roll references, optional choices and frozen academic records are not modified. No downstream academic-success check is invented for withdrawal; it does not cancel exams, remove participants or unpublish results. School/actor/student/session/offering/cohort/enrollment locks and expected revision guard races/replays. Strict request fields exclude client status/date/scope overrides; Teacher mutations are denied.

Transfers, promotion/repetition, completion/graduation and bulk promotion are NOT implemented: operation-specific readiness services, authoritative class progression/final-class eligibility and required batch retry integration are unavailable. No guessed readiness predicate, display_order-as-progression rule, batch table, default eligibility or success flag was added. Destination roll allocation will reuse existing forward-only rules when these operations are enabled. Optional choices still need their lifecycle/effective-time contract. No speculative lifecycle endpoints are exposed.

Verification: 3 isolated MySQL withdrawal cases passed /43 assertions, covering confirmation, Kathmandu date, immutable rolls/identity/confirmation history, ineligible session/forged fields, Teacher denial, replay denial, two-connection lock contention and audit rollback. No browser/full regression or development-data changes.
