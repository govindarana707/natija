# Operational provisioning — local execution and recovery gate

## Approved A01/A02 recovery — completed locally

Owner approved both amendments. Execution on 2026-12-29 used verified loopback MySQL 8.4.3, database `natija`, UTC connection timestamps. No schema, production, clock, school/account or enrollment changes were made by recovery.

- Preliminary Draft scheduling now uses prepared eligible rosters and applicable subjects. Every examination class must have valid subject configuration before preparation sets the existing lock. Finalization revalidates whole-examination schedule coverage, dates, eligibility and conflicts under locks; Draft → Scheduled retains independent readiness checks.
- Fixed-target recovery accepts only EXM000001/id 1, base revision 20, the approved scope and exact lock/confirmation timestamps. Admin authorization, current auth_version, singleton serialization, mandatory approval/reason and append-only phase receipts protect execution. No general-purpose lock bypass or recovery route exists.
- Subjects phase added exactly 20 configurations (revision 40); schedules phase prepared the remaining rosters and added exactly 20 schedules (revision 64); final phase finalized four classes, allocated 30 new symbols and explicitly transitioned to Scheduled (revision 99).
- Canonical SHA-256 row digests matched before/after every phase for Class 1's class row, five subjects, five schedules, seven participants, seven symbols and 35 applicability records. Its configuration/roster/source tuple remains **6/3/15**. Original lock timestamps and immutable parent identity remained unchanged.
- Final totals: five examination classes, 25 subjects, 25 schedules, 37 finalized participants, 37 symbols and 185 applicability records. Marks batches, result runs and publications remain zero. Total student identities remain 38, including the preserved unrelated existing student.
- Identical recovery replay returned all three committed receipts without duplication. `php scripts/verify-operational.php --replay` confirmed academic/account/provisioning reruns leave records and audit counts unchanged (328 audit events).

Focused isolated-MySQL coverage passed: all three PreliminarySchedulingTest cases; both OperationalPreparationGateTest cases after aligning the legacy partial-lock fixture; both OperationalRecoveryTest cases, including identical/conflicting retries, stale revisions, Teacher denial, downstream-history refusal, two-connection contention, immutable row preservation and injected audit rollback. Final affected reruns: recovery success 1/35 assertions, recovery rejection/rollback 1/30, scheduling/legacy gate 2/69, existing result-publication integration 1/69. Pint, PHP syntax, UTF-8 and diff checks passed. No browser or full regression run.

Earliest eligible Marks Entry is **2026-12-30 12:45 Asia/Kathmandu**, after all scheduled intervals finish. The actual execution business date was 2026-12-29; no In Progress/Marks Entry transition or future marks were fabricated. At readiness use explicit authorized lifecycle transitions, Admin-authored draft/submission and separate verification, processing/ranking, separate result verification, then a real backup checkpoint and publication attestation. Manual PDF acceptance remains pending. Recovery can be safely replayed with `php scripts/recover-exm000001.php --execute --confirmed`; it does not perform those future workflows.

The sections below retain the original provisioning/recovery review as historical evidence; their earlier blocked/unapproved statements describe the pre-approval baseline, superseded by this execution record.

Owner-approved fictional identities were provisioned through existing domain services. No demo flags/schema/seeder, server clock changes, direct academic writes, production changes or existing-record deletion. Names, contacts and addresses are fictional; example.test emails and non-routable 0000000000 contacts deliberately avoid claiming real individuals' numbers.

## Verified local outcome

Existing school/Admin and credentials preserved. Existing Active session 2083 retained with its original AD dates 2026-04-15–2027-03-14. Classes 1–5: 5 Sectionless cohorts, 25 compulsory offerings, credit 1.00, approved D06/A04 grading. Five requested subject masters added; the unrelated existing MATH 01 / Mathematices record remains unchanged, so total subjects = 6.

37 fictional students registered/enrolled Active, rolls and IDs service-generated. Distribution (Male/Female): Class 1 3/4, Class 2 2/3, Class 3 5/4, Class 4 4/2, Class 5 4/6. The existing 19-year-old unenrolled student did not fit primary-class eligibility and was preserved: 38 students total. No reassignment/identity changes.

Five Teacher profiles and 25 Active assignments, with genuine current activation times. Staff accounts total 6; all five Teacher accounts retain mandatory first-login change and 24-hour temporary expiry:

| Teacher | Subject | Username |
|---|---|---|
| Sushila Sharma | Nepali | sushila.sharma |
| Ramesh Thapa | English | ramesh.thapa |
| Anil Karki | Mathematics | anil.karki |
| Sunita Bhandari | Science | sunita.bhandari |
| Prakash Adhikari | Social Studies | prakash.adhikari |

Temporary credentials are encrypted with Windows owner-bound DPAPI in `%LOCALAPPDATA%\NATIJA\StaffCredentials\teacher-credentials.json`, with inheritance removed and owner-only ACL. No plaintext credentials in files, console logs, Git or audit. The normal account service generated/hashed/validated passwords. Existing linked accounts are never reset by reruns. `pwsh` provides standard Windows credential cmdlets; no execution-policy setting is changed. The owner can decrypt an individual protected_password locally with ConvertTo-SecureString and the .NET NetworkCredential Password accessor, displaying it only in their private terminal. Never paste decrypted values into this chat. Temporary credentials expire normally; use approved Admin reset if necessary.

## Historical examination blocker — before approved recovery

EXM000001 / First Terminal Examination / Draft; dates 2026-12-30. First class has 5 subjects, 5 schedules, 7 finalized participants/symbols and 35 applicability records. Other four classes have not been configured/finalized. Marks batches, result runs/student results/publications = 0. No passing/NG/rank examples or public PDF results exist yet. No backup checkpoint or publication attestation was fabricated.

Agent error: first-class roster finalization was invoked before configuring all classes. The existing service locks the entire examination configuration on roster preparation/finalization. It correctly rejected subsequent class configuration. No unlock/delete/backward transition was attempted. The script now stages all class subject configuration before roster operations and explicitly stops on the current partial locked state. Recovery requires owner approval; simply rerunning cannot resolve it.

### Historical recovery and scheduling proposal — subsequently approved as A01/A02

Root cause: the original provisioning loop configured, prepared/finalized and symbolized one class before visiting the next. `ExaminationRoster::apply` sets the global configuration lock even on prepare, not only finalize. `ExaminationPolicy::configure` requires Draft with NULL configuration_locked_at; `ConfigureExamination::available` additionally rejects any confirmed roster or participant history anywhere in the examination. The rejection on Class 2 was therefore correct. The subsequent subject-staging fix did not solve scheduling order: `ExaminationScheduling::save` explicitly requires roster_confirmed_at. No existing approved API can add the missing locked configurations or save pre-finalization schedules.

Read-only baseline verified during this review:

| Record | Baseline |
|---|---|
| Examination | id 1, EXM000001, Draft, revision 20; 2026-12-30 |
| Global configuration lock | 2026-12-28 19:02:25.639265 UTC; must remain unchanged |
| BS year / lock | 2083 / 2026-12-28 19:02:25.858170 UTC; must remain unchanged |
| Class 1 | exam_class id 1, offering 6; configuration/roster/source revisions 6/3/15 |
| Class 1 roster confirmation | 2026-12-28 19:02:25.807743 UTC; must remain unchanged |
| Classes 2–5 | exam_class ids 2–5, offering ids 7–10; each revision tuple 1/1/1, no confirmed roster, subjects or participants |
| Preserved Class 1 history | 7 participants, 7 current allocated symbols, 35 applicability rows, 5 subjects and 5 schedules |

#### Policy amendment A — preliminary scheduling

Proposed ordinary sequence: (1) configure every examination class and subject; (2) prepare all rosters without finalizing, including explicit optional choices/zero confirmations where required; (3) save all preliminary Draft schedules; (4) finalize selected rosters under locked whole-examination readiness checks; (5) allocate symbols; (6) retain full Draft → Scheduled readiness. Preparation may still set the existing global configuration lock: by then all subject configuration is complete. No prerequisite requires saved schedules in order to save a schedule, and preliminary schedule saving no longer requires finalized applicability.

- Before the first provisioning roster prepare/finalize, all intended class/subject scopes must be configured; no per-class configure/finalize interleaving. All schedules must exist before the first finalization for new examinations, once this amendment is approved and implemented. For EXM000001 the historical first finalization is immutable: all 25 schedules must exist before the first additional finalization.
- Draft schedule writes use fresh R01–R12/O01–O07 eligible enrollment and applicability sets from prepared rosters, not missing participant_subjects as an empty set. Include compulsory subjects and only approved applicable optionals; missing/ambiguous eligibility or zero-choice evidence blocks the write. Admin inclusion cannot override eligibility. Excluded participants require existing recorded approval and are omitted from conflict sets.
- Check intervals against other scheduled subjects sharing any eligible Included permanent student, across classes/examinations. Use frozen applicability for already-finalized rosters and fresh eligible applicability for prepared unfinalized rosters. Include those provisional scopes on both sides; do not check only the new schedule against finalized tables. Missing evidence in a relevant overlapping scope fails closed. No invented teacher-invigilation, room-capacity or duration policy.
- End must follow start; both Kathmandu endpoints remain within examination dates. Existing schedule revision and expected examination revision are mandatory. Existing finalized-roster scheduling permissions remain subject to the current Draft/no-marks restrictions; recovery itself must not edit Class 1 schedules.
- Finalization locks and revalidates the entire intended class/subject set, prepared enrollment references, choices, exclusions, all applicable schedule coverage and cross-examination conflicts. Reject before any participant snapshot/applicability/confirmation write if any mismatch or conflict exists. A multi-class finalization batch commits all selected classes together or none; existing finalized classes are checked read-only and never refreshed/re-frozen.
- Draft → Scheduled retains the existing independent configuration/grading, finalized roster, current-symbol, schedule coverage/date/conflict checks. Preliminary validation is not a substitute for finalization or transition readiness.
- No new schema is proposed: an exam_schedules row is preliminary while its parent class is unfinalized; current revisions identify it. No status flags, staging tables, default applicability, backfill or timestamp manipulation. Explicit approval of this service-policy change is required before implementation.

#### Policy amendment B — one narrowly scoped recovery

Approval would authorize only this local examination and these four unfinalized classes, not a general unlock facility:

1. Require explicit Active Admin confirmation, mandatory reason, owner approval reference and request UUID; validate current auth_version and mandatory-password boundary. Require base examination revision 20 and the listed class revisions/frozen baseline, or stop for renewed review. Require Draft, same session/dates/type/grading/BS year and existing lock values. Deny production and all other examination/class identifiers.
2. Under locks, require no marks_batches, marks_entries, marks_submissions, submitted_marks, result_runs, student_results, subject_results, publications, lookup keys or grants associated with this examination. Fail closed on any such downstream history, including a Pending batch. Require classes 2–5 still unfinalized and free of participant/symbol/applicability history; exact five approved compulsory source offerings per class, credit 1.00, current Active scope and approved grading version.
3. Insert only the 20 missing exam_subjects in classes 2–5: theory 100.00/pass 35.00, no practical component, compulsory and credit 1.00, snapshots copied from existing approved offering/master data. No updates to any existing subject, class membership or parent identity. Reuse extracted normal subject validation and insertion logic through a separately authorized recovery entry point, not a Boolean skip-lock parameter supplied to ordinary configure calls.
4. Prepare the four remaining rosters through normal R/O eligibility services without finalizing them; save 20 missing preliminary schedules only through amended scheduling validation, preserving all five Class 1 schedules. This phase must remain blocked until amendment A is approved. Existing Class 1 participants and choices are used only as frozen conflict evidence.
5. Finalize all four remaining classes atomically through the amended ordinary finalization service, then allocate the 30 additional symbols through the existing allocator. Never reallocate, retire or reuse the seven valid Class 1 symbols. Target additions after complete normal continuation: 30 participants, 30 symbols, 150 applicability rows; totals 37/37/185. No actual addition has been authorized yet.

Affected write tables: exam_subjects (20 inserts), exam_classes (normal revisions/confirmation on ids 2–5 only), examinations (monotonic revision only), audit_events; then exam_participants, participant_subjects, exam_schedules and participant_symbols/identifier_sequences through approved amended/ordinary services. No user/student/enrollment/teacher/grading-policy changes, new tables or schema amendment. Never clear/set configuration_locked_at, rewrite Class 1, unfinalize a roster, delete rows, change examination status backward or patch values directly in SQL.

#### Preservation, transactions and durable retries

Before each recovery/finalization phase, lock school singleton → actual Admin → affected students ascending → session → offerings/cohorts/subjects ascending → examination → all examination classes ascending → participants/choices/schedules and relevant conflicting scopes in the existing consistent order. All scheduling, enrollment, configuration and roster writers must share that root serialization protocol. Recheck expected revisions after waiting; do not trust an earlier repeatable-read snapshot.

Capture canonical ordered row digests and ID sets for Class 1 exam_class, all 7 complete participant rows (including identity/enrollment/cohort snapshots), their 7 symbol/history rows, all 35 complete applicability rows and existing 5 subjects/schedules. Capture immutable parent fields separately from its permitted revision. Compare before commit; any difference aborts the phase. Preserve exact row IDs, values, timestamps, authorship, current-symbol flags and Class 1 revisions 6/3/15. Do not copy DOB/contact snapshots into recovery audit; record digests/counts/IDs only.

Each phase uses one database transaction: all missing configuration plus its audit, all selected roster preparations plus audit, all preliminary schedules plus audit, then the four-class finalization plus audit. Revision increments follow existing per-addition semantics (each inserted subject adds one to its class configuration/source revisions and examination revision; each saved schedule adds one examination revision). No decreasing/resetting revisions. A failed phase rolls back every row, counter and audit in that phase; a previously committed valid phase remains resumable. Failure after commit never triggers deletion or unfinalization.

Use permanent append-only audit receipts under school-singleton locking, with actual Admin actor, action exam.operational_recovery_applied (phase-qualified actions for later phases), Examination id 1, correlation/request UUID, canonical payload fingerprint, approval reference, reason, base/final revisions, created IDs and preservation digests. Check receipt after actor authorization but before stale base-revision rejection: identical actor/key/payload returns the committed outcome without new writes; conflicting payload returns 409. A new key after a completed phase cannot duplicate work: reject mismatched base/inventory and rely on existing scope UQs. Receipt, changes and ordinary per-record audits commit together. Test competing requests, lost-response retries and audit-failure rollback. No separate receipt table or permanent authorization bypass.

#### Implementation/review status and required regression scenarios

Only a provisioning-specific pause is implemented now, before examination creation/configuration/roster work. It does not change domain scheduling/roster requirements and introduces no circular saved-schedule/finalization rule. Duplicate per-class subject creation and post-finalization schedule creation have been removed from the orchestrator. The complete new scheduling/finalization sequence remains pending explicit contract approval.

Executed regression coverage uses isolated MySQL, not development recovery writes: multi-class preparation cannot reach the first finalization; a partial locked examination with seven finalized participants, seven symbols and 35 applicability rows remains byte-for-byte unchanged when the pause is reached.

Mandatory tests before enabling the amendments: all-class subject completion before prepare; pre-final schedule save with fresh applicable students; cross-class and cross-examination provisional conflicts; schedule/date/config revision mismatch; stale/ambiguous eligibility and optional evidence; atomic whole-batch finalization rejection; immutable already-finalized Class 1; unchanged Draft → Scheduled gates; exact-scope recovery, downstream-history denial, wrong actor/temporary credentials, two-connection concurrency, identical/conflicting retries, counter preservation and injected audit rollback. These amendment/recovery scenarios are requirements, not a claim that unapproved behavior has been implemented or tested.

## Continuation

Only after both contracts are explicitly approved, implemented and tested, rerun `php scripts/provision-operational.php --execute` to finish only preparation. All ordinary subject setup must precede any roster work. Academic/account reruns: `php scripts/provision-academic.php --execute` and `php scripts/provision-staff-accounts.php --execute` (do not reset existing accounts).

Planned schedule: 2026-12-30, 09:00–12:45 Asia/Kathmandu, five consecutive 45-minute intervals. Earliest possible Marks Entry is **2026-12-30 12:45 Asia/Kathmandu**, conditional on all five class schedules/configurations/rosters/symbols being complete. It is not currently ready.

At readiness, Admin explicitly transitions Scheduled → In Progress → Marks Entry using current revisions. Enter varied Admin-authored marks through existing services/UI (never Teacher impersonation), save drafts, submit and separately verify all 25 batches. Then explicitly transition Processing, process/rank all five classes, separately verify their runs, create an actual private local backup and use its real reference for publication attestation. Verify current published lookup/grants/PDF, then Completed. Do not close session or archive. No command currently automates these deferred phases; existing authorized Admin workflow is the continuation procedure. Teacher first-login requirements remain intact.

## Executed checks / limitations

Local guards, dedicated lookup-key validation, PHP syntax/Pint/PowerShell parsing, live count/distribution/scope/account checks and replay checks. Academic/account reruns and the examination fail-closed gate left all record counts and audit count unchanged. Five encrypted credential records, no plaintext password property; valid stored hashes and nonexpired mandatory-change flags. `/login` and `/results` HTTP 200. No browser/full regression. No Excel/PDF generation success claimed while the examination is incomplete/unpublished. Teacher dashboard still uses existing frontend fixtures. The Admin Dashboard has subsequently been connected to authorized database reads; its totals count all student/teacher/subject records and only Active-session examinations.

Automated command guard test: OperationalProvisioningGuardTest passed (12 assertions), including omitted --execute and testing-environment denial for all three mutation scripts. Verification command: `php scripts/verify-operational.php` (read-only); `--replay` explicitly repeats the proven idempotency checks.

This review: OperationalPreparationGateTest and OperationalProvisioningGuardTest passed: 3 tests / 65 assertions. Development inspection was read-only; no recovery, scheduling amendment, schema or production writes were performed.

Admin Dashboard verification: local totals Students 38, Teachers 5, Subjects 6, Active-session Examinations 1 (2083). The partial locked examination displays recovery approval required; Class 1 shows 0/5 submitted and verified required batches, unconfigured classes show no percentage. No blocked recovery tasks are suggested. Academic activities use an allowlist, actual actor names and Kathmandu timestamps without audit payloads. No operational/recovery records were modified.

Dashboard task checks: five focused dashboard tests passed across affected runs, covering real totals/Active-session filtering, missing school/empty schema, returned/draft/submitted/verified batches, publication/withdrawal, recovery suppression, confidential activity projection, bounded queries and staff boundaries. The existing boundary test checks all 83 current Admin/Teacher routes; its stale expected count of 75 was updated without removing per-route authentication/role/password assertions. Pint, PHP syntax and diff checks passed. No browser checks or full regression.
