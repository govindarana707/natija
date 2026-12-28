# Publication and secure public result access

## Confirmed scope

The owner approved the two-column optional-zero amendment and manual pre-publication backup attestation. Amendment tests: six roster/confirmation cases passed (173 assertions), plus isolated rollback/remigration (24 assertions). Inventory remains 45 tables /502 columns. No migration or data mutation was run against development/production. Existing finalized snapshots and historical correction gates remain intact.

Admin publication reuses the locked exact-source verification predicate: current Complete, separately Verified class-wide run; supported grading/configuration; finalized roster; complete current Verified submissions; complete outputs and comparable ranking readiness. Explicit confirmation, reason, examination/class revisions, current publication pointer and grant epoch are checked. A fresh successful-backup attestation and opaque reference are required for every new publication. Its reference, actor, UTC attestation instant and result revision are audited transactionally. This is manual evidence, not automated backup verification.

Publication event, all accepted-key lookup indexes, pointer/epoch change, prior-grant revocation and audit commit together. Withdrawal requires explicit Admin reason/confirmation and retains immutable publication/result history. Failure preserves the previous authority. Replacement requires a distinct already-verified current run satisfying the same predicate; creating corrected post-publication runs remains blocked until correction/invalidation services exist. Previously published run IDs cannot be republished. Completed/Archived transitions remain gated.

Publication checks: 2 passed /122 assertions, including rejected missing attestations, exact current authority, immutable snapshots, stale/repeated attempts, failed withdrawal rollback, source/role denial, transaction contention and publication-audit rollback. Versioned digest/canonicalization/key-configuration unit checks: 2 passed /13 assertions. No real backup was created or certified by these synthetic tests.

Runtime prerequisites: provision independent cryptographically random base64 lookup secrets privately through RESULT_LOOKUP_KEYS and select RESULT_LOOKUP_ACTIVE_VERSION. Empty, short or APP_KEY-reused configuration fails closed. No secrets were generated, committed or copied into the local environment by this implementation. Automated encrypted backup/offsite/restore evidence remains a deployment requirement.
