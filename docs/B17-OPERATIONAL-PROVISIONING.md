# Operational provisioning — local execution and recovery gate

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

## Examination blocker — not complete

EXM000001 / First Terminal Examination / Draft; dates 2026-12-30. First class has 5 subjects, 5 schedules, 7 finalized participants/symbols and 35 applicability records. Other four classes have not been configured/finalized. Marks batches, result runs/student results/publications = 0. No passing/NG/rank examples or public PDF results exist yet. No backup checkpoint or publication attestation was fabricated.

Agent error: first-class roster finalization was invoked before configuring all classes. The existing service locks the entire examination configuration on roster preparation/finalization. It correctly rejected subsequent class configuration. No unlock/delete/backward transition was attempted. The script now stages all class subject configuration before roster operations and explicitly stops on the current partial locked state. Recovery requires owner approval; simply rerunning cannot resolve it.

### Narrow recovery proposal (approval required)

One local-only, explicitly confirmed Admin recovery for this Draft examination, under school/actor/student/session/exam/class locks and expected revision:

- Require no marks entries/submissions/results/publications anywhere in the examination.
- Preserve examination identity/dates/BS year/grading and existing frozen participants, subjects, symbols and snapshots byte-for-byte.
- Permit only missing compulsory theory configurations for the four unfinalized classes, using the existing offered subjects, approved grading and 100/35/1.00 configuration. No updates to existing configurations and no global unlock.
- Reuse normal configuration validation through a dedicated narrowly authorized recovery service; ordinary configuration policies remain unchanged. No public bypass route or schema changes.
- Add all 20 missing subjects and the recovery audit atomically, compare immutable snapshot digests before/after, increment normal revisions, and test refusal once marks/results exist, wrong classes, stale revisions, rollback and identical retries.
- Then ordinary services prepare/finalize remaining rosters, allocate symbols and save conflict-free schedules. Existing first-class history stays intact.

This is a proposal, not implemented authority.

## Continuation

After approved recovery, rerun `php scripts/provision-operational.php --execute` to finish only preparation. All ordinary subject setup must precede any roster work. Academic/account reruns: `php scripts/provision-academic.php --execute` and `php scripts/provision-staff-accounts.php --execute` (do not reset existing accounts).

Planned schedule: 2026-12-30, 09:00–12:45 Asia/Kathmandu, five consecutive 45-minute intervals. Earliest possible Marks Entry is **2026-12-30 12:45 Asia/Kathmandu**, conditional on all five class schedules/configurations/rosters/symbols being complete. It is not currently ready.

At readiness, Admin explicitly transitions Scheduled → In Progress → Marks Entry using current revisions. Enter varied Admin-authored marks through existing services/UI (never Teacher impersonation), save drafts, submit and separately verify all 25 batches. Then explicitly transition Processing, process/rank all five classes, separately verify their runs, create an actual private local backup and use its real reference for publication attestation. Verify current published lookup/grants/PDF, then Completed. Do not close session or archive. No command currently automates these deferred phases; existing authorized Admin workflow is the continuation procedure. Teacher first-login requirements remain intact.

## Executed checks / limitations

Local guards, dedicated lookup-key validation, PHP syntax/Pint/PowerShell parsing, live count/distribution/scope/account checks and replay checks. Academic/account reruns and the examination fail-closed gate left all record counts and audit count unchanged. Five encrypted credential records, no plaintext password property; valid stored hashes and nonexpired mandatory-change flags. `/login` and `/results` HTTP 200. No browser/full regression. No Excel/PDF generation success claimed while the examination is incomplete/unpublished. Admin/Teacher dashboards still use existing frontend fixtures; they must not be mistaken for verified database statistics.

Automated command guard test: OperationalProvisioningGuardTest passed (12 assertions), including omitted --execute and testing-environment denial for all three mutation scripts. Verification command: `php scripts/verify-operational.php` (read-only); `--replay` explicitly repeats the proven idempotency checks.
