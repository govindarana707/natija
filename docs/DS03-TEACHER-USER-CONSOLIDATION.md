# DS03 — Teacher/User consolidation

Scope: owner-authorized DS03 only, under [DS01.5](DS01.5-REDUCED-ACADEMIC-CONTRACT.md) and [DS02 recovery procedures](DS02-BACKUP-AND-RESTORE-VERIFICATION.md). No DS04, production change, browser check or unrelated full regression.

## Identity and consumer contract

| Before | DS03 destination / protection |
|---|---|
| `teachers.user_id` | Existing `users.id`; account IDs, original account columns, password hashes, status, authentication epoch and credential lifecycle retained exactly |
| `teachers.id` / code | `users.legacy_teacher_id` / unique immutable `teacher_code`; existing numeric profile links resolve in the legacy namespace, new links use Teacher code |
| Official name / profile email | `users.full_name` / `profile_email`, separate from account `name` / login `email`; neither source is overwritten |
| Remaining profile fields / employment | Same-named nullable Teacher columns in `users`; Teacher-role CHECK requires a complete profile; Admin cannot own a Teacher identity |
| Profile timestamps | `teacher_created_at`, `teacher_updated_at`, retaining microseconds independently of account timestamps |
| Assignment owner | `teacher_assignments.teacher_user_id` references `users`; generated constant Teacher role plus composite FK rejects Admin owners; assignment IDs, scope, intervals, status, reason and author remain unchanged |
| Existing Teacher audit references | Unchanged `entity_type=Teacher` / old IDs, resolvable through `legacy_teacher_id`; historical payload `teacher_id` also retains that legacy meaning. New assignment events use `teacher_user_id`, new registration uses `entity_type=User`. One System consolidation audit is appended |

`Teacher` remains a role-scoped Eloquent profile projection of `users`, not a second authentication store. Ordinary User serialization hides profile fields; profile reads use existing explicit authorization/field projections and hide account secrets. Teacher authorization still checks the live account epoch/status, employment, exact session/class/cohort/subject and assignment interval. Account disabling revokes sessions; last-Admin operations retain the singleton lock.

Registration now provisions account, permanent Teacher code, complete profile and audit atomically through the existing 24-hour temporary-password / mandatory-change mechanism. No accountless registration or separate Teacher-link provisioning remains. Admin provisioning, credential resets and status operations remain available. Existing credentials are not reissued. Forms retain the existing Blade/Bootstrap design; assignment payloads explicitly name account ownership to avoid confusing old profile IDs with user IDs. Provisioning scripts fail closed on missing combined accounts and never reconstruct/reset retained credentials.

## Migration and recovery evidence

Fresh protected checkpoint: `%LOCALAPPDATA%\NATIJA\DS03\20261229T055516Z`, outside the repository/web root, owner + SYSTEM ACL and DPAPI CurrentUser encryption. Capture: 2026-12-29 05:56:19 UTC. The complete application backup includes configuration, `.env`, private assets, Git state, dependencies and existing uncommitted work; the separate credential vault is included.

Baseline restore into `natija_ds03_20261229t055516z` passed: **50 tables / 888 rows**, **50 PK / 76 UNIQUE / 135 CHECK / 95 FK / 51 triggers**, zero orphans; all data hashes, IDs, structural metadata, counters and academic revisions matched. **14,278 application files / 120,114,138 bytes**, one vault file and five protected credential records were recovered and verified. As in DS02, nine DDL strings differed only in redundant charset spelling; original trigger bodies/context/order were replayed only in the isolated database and then matched exactly.

Expansion and retirement are separate guarded migrations (`010000`, `010100`). Expansion rejects unlinked/mismatched profiles and unknown FK consumers, copies profiles without model casts/events, rewrites the assignment FK and freezes the legacy store. Retirement requires full profile parity, no inbound Teacher FKs and valid Teacher assignment owners. MySQL DDL auto-commits: partial expansion is explicitly rejected on retry, rather than pretending transactional rollback is possible.

The protected phase verifier reconstructs the entire old Teacher table and assignment owner namespace from the consolidated rows and compares baseline hashes. It separately compares every original account field, all unrelated records/IDs, original audit/migration rows, counters, examination/class revisions, original triggers and unrelated DDL. Acceptance requires positive verification artifacts, not command exit status alone. An early verification-helper inventory check counted other schemas; explicit target-schema counting corrected it before contraction/cutover.

## Focused validation

All behavioral tests use guarded disposable `natija_academic_test_*` / `natija_foundation_test_*` MySQL databases with synthetic fixtures, never the operational or copied-record rehearsal database. While operational maintenance was active, HTTP test subprocesses used an array-backed maintenance driver so the operational maintenance file remained effective.

| Check | Observed result |
|---|---|
| `Auth/StaffAuthenticationTest`, `StaffProvisioningTest`, `StaffAuthorizationTest`, `TeacherAssignmentScopeTest`, `StaffLastAdminConcurrencyTest` | 32 cases passed across the focused run and two corrective reruns; authentication, mandatory change, secret nonpersistence, reset/disable/revocation, last Admin and exact Teacher scope |
| Last-Admin race on the final consolidated fixture | 1 passed / 15 assertions |
| `TeacherRegistrationTest`, `TeachersTest`, `TeacherProfileTest` | 11 passed / 268 assertions; real Blade responses, safe field projections and role boundaries |
| Final `Database/TeacherIdentityConsolidationTest` | 3 passed / 84 assertions; disjoint legacy/account IDs, independent field expectations, timestamp aliases, old audit/scope/authorship, role FK, immutable identity, preflight and retirement refusal |
| `Database/FoundationTest::test_models_relationships_casts_microseconds_and_guarded_privileged_fields` | 1 passed / 39 assertions; consolidated relationships, date casts and guarded privileges in the foundation fixture |
| Migration + Teacher academic/class/exam scope + academic authorization + planned assignments/lifecycle/listing + marks readiness/submission | 35 cases passed across the focused run (33 passed / 2 fixture failures, 1,102 assertions) and two-case rerun (2 passed / 44 assertions) |
| PHP checks | Pint passed for DS03 PHP changes; affected operational scripts passed PHP lint; diff whitespace checks passed |

Two initial authentication/render failures came from incomplete test schema fixtures; both focused reruns passed after restoring their required examination schema. An assignment-lifecycle fixture must retain its original missing-marks-storage scenario, so that module keeps a minimal academic schema while profile/dashboard tests use the full schema. Assertions for unavailable storage and authorization were retained. Shared workflow fixtures now create complete combined identities; deliberately unmigrated schema tests use explicit legacy projections. Unaffected legacy-schema test files were left unchanged. Later algorithm/publication/Excel/PDF regressions were not broadly rerun because their implementation is unchanged.

The two scope-run fixture failures still selected `teachers` columns or used numeric IDs in a test-only implicitly bound route. They now select `users` fields and bind Teacher codes; the rerun retains cross-account denial and explicitly projects private account fields to prove they remain absent from the response. No security assertion was weakened.

Known validation debt: the unrun broad `DatabaseFoundationIntegrationTest` still asserts 46 tables (already stale against the pre-DS03 50-table schema) and assumes every migration supports `down()`. Its historical expectations need reconciliation during integration/test maintenance; DS03 intentionally requires reviewed recovery instead of destructive identity rollback. This is not a claim that the entire regression suite passes.

## Accepted cutover checkpoint

Completed **2026-12-29 07:10:25 UTC** on local MySQL `natija`. Before expansion, the complete operational snapshot exactly matched the fresh 50-table backup. Maintenance mode and a separate school-singleton transaction lock quiesced writers. Operational expansion passed complete old-profile/account/assignment/unrelated-data parity and safe consumer projections; all constraints, triggers, counters and revisions matched the rehearsed expanded schema with zero orphans **before** retirement. Only then was `teachers` retired. Final schema metadata and all non-audit table hashes match the completed isolated rehearsal; the new System audit has its own execution identity/time.

| Verification | Accepted result |
|---|---|
| Inventory | **41 business + 8 Laravel infrastructure = 49 physical**, reduced from 42/50; only `teachers` retired |
| Infrastructure retained | `migrations`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`; later removal remains DS09 work |
| Integrity | **49 PK / 77 UNIQUE / 134 CHECK / 94 FK / 53 triggers**, zero FK orphans; all 51 original trigger bodies/context/order preserved plus two identity-protection triggers |
| Records | **886 physical rows**: baseline 888, minus five duplicated profile rows, plus two migration ledger rows and one System audit. Six original accounts and all five complete profiles retained in `users`; every original account field/hash unchanged |
| Academic checkpoint | School 1; session **2083 Active**; students **38**; enrollments/roll owners **37/37**; Active assignments **25**; EXM000001 **Scheduled, revision 99**; classes/subjects/schedules **5/25/25**; participants/current symbols/applicability **37/37/185** |
| Historical preservation | Original **328** audit records byte-equivalent, now **329** with one System consolidation event; migration ledger **25**; all unrelated records/IDs, nine counters and class/examination revisions preserved |
| Files and credentials | Original configuration/private assets and credential vault byte-matched; no account reset or secret reissue. Existing user changes preserved and excluded from task commits |
| Recovery artifacts | Four DPAPI artifacts with verified recovery round trips and ciphertext checksums; encrypted provenance includes the implementation Git bundle and verification evidence. Plaintext backup/restore working copies removed |
| Service recovery | School lock released and `php artisan up` succeeded after acceptance; maintenance file absent. No browser or live login check |

The local database cutover is complete. No production database/configuration or remote application deployment changed. Only reviewed source/test/documentation commits are published to GitHub. No backup, credential, private record or manifest belongs in Git.

## Rollback and next phase

Keep maintenance active and serialize academic writers on the school singleton during cutover. Verify the operational source still exactly matches the fresh backup before expansion. After expansion, require data and consumer parity before retirement; after retirement require all FK orphan checks, original-trigger preservation and the 41/49 inventory before reopening the application.

No populated `down()` is provided: it could delete identities, credentials or later history. On a failed rehearsal, retain evidence and restore a new isolated target. On a cutover failure, stop writes, retain partial DDL/migration evidence, diagnose and perform reviewed forward repair. Baseline code/database recovery must first be restored and verified in isolation, then reconcile any post-checkpoint writes/counters/audit before an explicitly reviewed switch; never overwrite the operational database with a stale backup. Encrypted provenance retains legacy maps, IDs, schemas, checks, guarded helpers and an implementation Git bundle.

DPAPI recovery depends on this Windows user's profile keys; offsite/key-escrow recovery and production RPO/RTO remain unestablished. Published-result recovery stays governed by DS01.5; DS03 does not change marks, calculation, actual Merge Sort, HMAC lookup, publication, Excel or PDF algorithms/workflows. DS04 requires separate approval.

**DS03 acceptance passed; no DS03 blocker remains. DS04 is technically ready for separate approval**, with the approved 15-business/19-physical final target unchanged. Refresh backup and preservation checks before its academic consolidation; do not reuse DS03 authorization for DS04.
