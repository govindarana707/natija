# DS04 - Academic consolidation

DS04 only. The owner explicitly designated existing academic, Teacher and examination records disposable and authorized a local reset after isolated verification. This supersedes the earlier legacy-ID, revision and operational-data preservation requirements for this development reset. DS02 recovery artifacts, configuration, private assets, unrelated databases and uncommitted user changes remain protected. DS05 is not authorized.

## Architecture

| Retired responsibility | Replacement |
|---|---|
| Permanent class master + `class_offerings` | `classes`: session_id FK, name/name_normalized VARCHAR(60), section_mode VARCHAR(12), display_order SMALLINT UNSIGNED, status, revision BIGINT UNSIGNED, is_final_class and nullable progression_exam_class_id. Unique(session_id,name_normalized), unique(id,session_id) |
| `sections`, `cohorts` | Canonical scalar section_label VARCHAR(40), binary collation, on enrollments, roll allocations, assignments and dependent examination/marks scopes. Empty means Sectionless; Sectioned requires a nonempty label. No catalogue, surrogate section ID or wildcard |
| `subject_offerings` | Global `subjects`; assignments directly reference class_id/subject_id. Compulsory exam subjects carry their own explicit credits and component limits |
| `progression_policies`, `class_progression_rules` | One explicit class-level published examination pointer and final-class flag. No successor graph; destination is an explicit next-session class |

All six tables are retired, giving **35 business + 8 Laravel infrastructure = 43 physical tables**. Infrastructure remains migrations, sessions, password_reset_tokens, cache, cache_locks, jobs, job_batches and failed_jobs. Other supporting tables remain until their authorized phases; DS05 enrollment/roll consolidation and DS06+ examination/marks/result consolidation were not executed.

Teacher ownership remains users.id with the generated Teacher-role FK. Authorization requires the live account/status/authentication epoch, employment status, effective assignment interval and exact session/class/section/subject. Cross-class identical labels never widen access. Parent/child composite FKs carry class and section together, including roll ownership, participation and marks entries. SQL triggers enforce section mode and label shape; used class identity/mode is immutable. Class revision checks reject stale edits; no-op edits do not advance revision.

Roll reservations remain permanent within class/section scope. The retained identifier_sequences counter uses a class/section key, school-row serialization, row locks and unique SQL constraints, not MAX+1. Manual allocation advances the high-water counter. These tables are retained for DS05.

Progression is one enrollment at a time after period end and source examination closure. Promote/Graduate require selected current Published Pass evidence; Graduate also requires a final class. Repeat/Complete make no passing claim. Encrypted confirmation previews bind actor/epoch, enrollment version and source/destination class revisions. Used evidence prevents retargeting. Bulk progression, same-session transfer/reentry and enterprise year-end-plan controls are removed under the approved reduced contract. Unused year-end support tables await later cleanup.

## Implementation and development reset

Historical migrations were replaced with one clean MySQL baseline and a schema-only definition file. Git history and DS02 retain previous migration provenance. `artisan migrate` installs an empty database; it refuses an existing populated schema. Empty rollback/remigration is supported; populated rollback is refused. No legacy backfill, ID maps, dual writes or compatibility models were introduced.

`scripts/reset-development.php` requires explicit --execute, local MySQL natija, maintenance mode, an accepted named isolated DS04 schema, matching schema-code/metadata verification and existing DS02 artifacts. It resets only natija, installs the baseline and retains school configuration plus a usable Admin login. Academic and Teacher test records, old sessions and their histories are reset; old Teacher credentials no longer identify active accounts. Configuration/private files are not regenerated. Obsolete fixed-record provisioning/recovery scripts are retired. `verify-operational.php` checks the current inventory without replaying disposable provisioning.

Existing Blade/Bootstrap layouts and navigation remain. Classes/subjects, enrollment, assignments, Teacher rosters, examination configuration, marks, imports, results and exports now consume direct class/subject references and scalar sections. Legacy Teacher numeric-link fallback and legacy mapping storage are removed. Actual Merge Sort, exact calculations, HMAC-SHA256 indexed lookup, publication protection, Excel and PDF implementations remain in use.

## Verification

- Isolated MySQL installation: 43 tables, FK checks enabled; definitions, constraints and triggers verified before local reset. No operational-record parity audits or new full data backups.
- Academic/roll/version/authentication-scope, migration round-trip, Teacher marks and workbook acceptance group: **8 passed / 146 assertions**.
- Results/Merge Sort, real PDF/public grant withdrawal checks and Excel exports: **3 passed / 192 assertions**.
- Scheduling and marks workflow group: seven cases passed in its corrected run; remaining marks cases passed focused reruns after fixing the class relationship and view scope variable. Malformed numeric sections reject validation; a valid unauthorized section still rejects authorization.
- Reset execution/nonlocal guard: **1 passed / 4 assertions**.
- Initial fixture failures were corrected for direct foreign keys, existing preliminary schedules and the already-supported scoped Teacher import link. No security assertion was removed.
- No browser checks, deployment or unrelated full regression. Shared functional fixtures use the current baseline. Historical migration-specific/retired-feature test specifications outside the focused set still need conversion before claiming the entire repository suite passes; the owner's uncommitted fixed-record recovery test is preserved and was not executed.

## Completed checkpoint

Local reset completed using isolated schema `natija_ds04_20261229_114026`. The installed local schema matched the accepted isolated column/collation, constraint, FK-action and trigger definitions. Final direct inventory: **35 business / 43 physical / 84 foreign keys**; all six retired academic tables absent. Maintenance mode was released successfully. No production or unrelated database was changed; DS02 artifacts remain in place.

Authentication, provisioning and last-Admin concurrency suite: **17 passed / 315 assertions**. Focused PHP formatting/syntax and diff checks completed. Existing README and fixed-record recovery-test changes remain untouched; Dashboard and verification-script user additions remain uncommitted. No backup, credential or private record is committed.

DS04 runtime acceptance is complete. DS05 has not started and requires separate authorization. The new baseline is ready for its enrollment/roll work; historical migration-specific test modernization remains explicit validation debt, not a claim of a passing full repository regression suite.
