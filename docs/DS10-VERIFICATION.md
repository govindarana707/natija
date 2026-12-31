# DS10 verification and acceptance record

**Conditional acceptance.** The approved 15-business / 19-physical model passed automated functional regression. The repository-wide Pint gate remains open. Verification used local development services. No deployment, development reset, conversion of legacy records or migration of the operational schema occurred in DS10.

## Installed baseline

The single [MySQL migration](../database/migrations/2026_12_29_070000_create_ds09_baseline.php) and [schema](../database/schema/ds09.php) govern the current system. The B01 and earlier phase documents record historical designs. Use these DS10 sources for the academic report.

- [Physical dictionary and all relationships](DS10-DATABASE-DICTIONARY.md) · [Mermaid ERD](DS10-ERD.mmd) · [Mermaid process DFD](DS10-DFD.mmd)
- [Algorithms, pseudocode, exact comparisons, examples and cost](DS10-ALGORITHMS.md) · [Reduced contract and amendments](DS01.5-REDUCED-ACADEMIC-CONTRACT.md)

| Area | Tables |
| --- | --- |
| School, people and evidence | school_profile, users, students, audit_events |
| Academic structure | academic_sessions, classes, subjects, enrollments, teacher_assignments |
| Examination | examinations, exam_classes, exam_subjects, exam_participants |
| Assessment | marks, student_results |
| Infrastructure | migrations, sessions, cache, cache_locks |

The isolated MySQL 8.4.3 foundation test installed an empty schema, rolled back to the empty migration ledger and reinstalled it with matching metadata. Negative fixtures exercised composite scopes, invalid rows, duplicate keys, revision guards and refusal of populated rollback. The inventory test verified InnoDB, UTC, active FK checking, the single session cascade and no shadow tables. The separate loopback metadata read used a read-only transaction. Both inventories agree on 19 physical tables, 19 primary keys, 40 foreign keys, 26 triggers and zero views. Local metadata also shows 292 columns, 42 additional unique constraints and 82 checks.

## Regression record

- PHPUnit 11 on PHP 8.3, `php vendor/bin/phpunit` with Unit and Feature partitioned into file groups. Every current test method in 104 test files has a passing final result. **317 passed, 6,884 assertions** across 14 unit and 303 feature tests. Counts use the latest JUnit result per current method, excluding superseded names and duplicate retries. There were no remaining skips, errors or failures.
- MySQL fixtures opt in with `NATIJA_MYSQL_TESTS=1` and require a testing environment and a loopback host. Each guarded test creates its own randomly named database. Database-free cases use their normal test settings. Multi-connection tests exercised last Admin protection, enrollment, staff registration and result processing locks.
- `node --test` passed **62/62**. `npm run build` completed with Vite. Automated output checks include formula-safe XLSX exports, scope and stale-preview rejection, rollback, duplicate receipts, real PDF generation and public grant denial after withdrawal.
- Composer validation and platform requirements passed. The initial Composer audit found six advisories. Updated the lock for EmailValidator, Masterminds HTML5 and Nette Utils, installed the updates and repeated the relevant email, workbook and PDF cases. Composer audit then returned zero advisories and zero abandoned packages. npm audit returned zero vulnerabilities.
- Full `php vendor/bin/pint --test` reported 30 files. Applied Pint to the DS10 changes and checked the affected files, isolating the pre-existing dashboard assertions in the recovery test. Seven unrelated files remain flagged. These are `SubjectController.php`, `AdminDashboard.php`, `ResultCalculator.php`, `ResultProcessingService.php`, `database/schema/ds09.php`, `scripts/verify-operational.php` and `Ds07BulkTest.php`. The dashboard and operational script have owner edits. The committed changes pass Git whitespace checks.

## Workflow evidence

| Path | Assertions exercised |
| --- | --- |
| Staff | Login and password expiry, role denial, login epoch, concurrent last-Admin changes, combined teacher identity and revocation of class, section and subject access. |
| Academics | Session activation and closure, sectionless and sectioned placement, compulsory subjects, permanent roll ownership, withdrawal, progression and assignment history. |
| Exams and marks | Synthetic five-class scheduling, roster lock, symbol uniqueness, blocked stale transitions, audit rollback, missing versus zero and absence, submitted scope, verified correction and sealed publication. |
| Results | Exact weighted GPA, component thresholds, Merge Sort merit groups and shared ranks, duplicate processing, digest tampering, verification, backup attestation, publication, withdrawal and protected historical exports. |
| Public | Indexed HMAC-SHA256 matching, identity revision, fail-closed key rotation, throttling, single-session grant expiry and replacement, restricted PDF and snapshot consistency. |

The teacher roster page and Excel export now share a live, actor-scoped assignment query. The export regression also rejects a missing assignment. Session and assignment views render the corrected separator and sectionless label. Database tests exercise the consolidated constraints directly. The clean-baseline tests replace per-migration rollback fixtures. Optional-choice and retired repair fixtures now exercise compulsory coverage, guarded transitions and recovery through supported services.

## Limits and outstanding checks

- Single school, scalar sections, compulsory subjects, three fixed exam types and a code-versioned grading registry. Optional-choice history and advanced progression graphs fall outside the contract. Class processing retains the current generation and audit evidence. Withdrawal is terminal. An incorrect published result requires preservation, withdrawal and a separately approved reissue process.
- A publication reference records manual backup attestation. It cannot prove the backup is recoverable. The [DS02 recovery record](DS02-BACKUP-AND-RESTORE-VERIFICATION.md) applies to its matching historical code. Before a release, rehearse a matching current-code restore in isolation and validate Admin access, key rotation, locks and hourly cleanup under the intended host configuration.
- The automated runs used the shared development checkout including the owner's local dashboard changes. No browser inspection was authorized. Desktop/mobile and keyboard review, Excel desktop round-trip and physical A4 print fidelity remain manual. ERD and DFD are editable Mermaid sources. Hosting, production load, regulator approval and deployment remain outside DS10.
