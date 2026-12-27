# B05.3/B05.4 Enrollment, rolls and identity corrections

## Owner-approved initial enrollment rules

B05.1/B05.2 commits 370550a/8a42c53 verified against origin/main. Only Planned/Active sessions accept initial entry; identity, offering and cohort must be Active and exactly aligned. Entry date is inclusive within session dates and on/after admission. Asia/Kathmandu business date determines readiness: Planned session or future entry is Pending; otherwise Active. Both reserve a roll immediately. Pending activation needs explicit Admin confirmation, an Active session and complete eligibility revalidation. Session activation does not activate enrollments.

Pending/Active uniqueness is enforced under locked student/session parents without a schema change; the existing Active generated unique constraint remains. Historical reentry requires its own workflow, not a new Entry over terminal history. No transfers, promotion, graduation, closure or historical row rewrite is exposed.

Manual canonical rolls are strings 1-9999 without leading zeros. New allocations must not go below the Roll/cohort:ID counter; higher manual rolls advance it, permanently skipping gaps. Automatic allocation is forward-only. Existing reservations are immutable; another student's retired roll cannot be reused. An explicit owner's existing reservation can be referenced without allocating a new lower number. Missing/inconsistent legacy counters fail closed for approved reconciliation; no MAX+1 or wrap. Exhaustion stores 10000 as next, never as an allocated roll.

Creation/activation locks school singleton, actor, permanent student, session/offering/cohort, existing enrollment and sequence in approved order. Eligibility/role/epoch are rechecked; reservation, counter, enrollment and minimal correlated audit events commit atomically. Pending activation reuses the same reservation. UI reuses the existing student details/history panel and Bootstrap forms with bounded 100-cohort choices. Admin-only, CSRF and local/testing restrictions remain.

Optional selections are deferred: cross-scope applicability is defined but initial selection/effective-time and change workflow rules are not complete for this operation. No optional-choice/group policy is inferred and forged choice fields are rejected. Roll requirements for later roster/publication readiness remain separate.

Verification: six unique isolated MySQL enrollment cases pass across focused runs (first four /68 assertions, Sectioned/concurrency two /26; final manual-retirement/exhaustion recheck /20). All 35 staff routes passed /178 assertions. Tests cover Kathmandu date boundary, scope alignment, pending/active duplicates, explicit activation, admission/session bounds, manual gap ordering, retired ownership, exhaustion, concurrent scope lock contention, atomic rollback and Teacher denial. No browser/full regression, schema or development-data changes.
