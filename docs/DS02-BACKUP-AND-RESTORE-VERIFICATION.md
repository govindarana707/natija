# DS02 — Protected local backup and isolated restore

**Status: backup/restore foundation complete; DS03 not started or authorized.** Final architecture: [DS01.5](DS01.5-REDUCED-ACADEMIC-CONTRACT.md), **15 business / 19 physical tables**, including the final owner amendments. This task did not implement that schema: operational `natija` remains **42 business / 50 physical tables**.

## Executed scope and locations

- Backup ID: **20261229T051653Z**; protected location `%LOCALAPPDATA%\NATIJA\DS02\20261229T051653Z`, outside the repository and web root.
- Full application checkpoint: Git **997b9bd**, including existing uncommitted/untracked work, `.env`, configuration, Git state, installed dependencies, public/private assets, storage and caches. Separate protected Teacher credential-delivery file included.
- Database: loopback MySQL **8.4.3**, source `natija`. Isolated restored database: **natija_ds02_20261229t051653z**, retained on the same local MySQL instance. No restored FK references another schema. No application, queue or test configuration was pointed at it.
- Final capture completed **2026-12-29 05:27:46 UTC**; database/application/credential restore comparison completed **05:42:38 UTC**. Source fingerprints matched before/after capture and again after database restoration. Exact timestamps, IDs, hashes and original definitions are in encrypted provenance.

Only local backup files, the isolated database, and documentation were created/changed. The operational application configuration, schema, records, credentials, migration ledger and audit history were not modified. A temporary MySQL backup lock prevented DDL during capture and was released; ordinary data writes were not disabled. No browser, Laravel boot, application test suite, business migration, DS03 step or deployment occurred.

## Protection and artifacts

Backup directory inheritance is disabled; NTFS access is restricted to the current Windows owner and SYSTEM. Four artifacts use **Windows DPAPI CurrentUser** encryption:

| Artifact | Coverage |
|---|---|
| database.sql.dpapi | Complete logical database dump, including tables, rows, generated-column definitions, indexes, constraints and triggers; routines/events included by command options, currently none |
| application.tar.dpapi | Complete application tree, including ignored configuration/dependencies/assets and preserved local work |
| credential-delivery.tar.dpapi | Owner-bound protected Teacher credential-delivery file; no password printed or reset |
| provenance.tar.dpapi | Original/restored schema metadata, all primary-key inventories and table fingerprints, counters/revisions, source/restore/file manifests, original ACLs, Git baseline/status/patch, feasibility checks, guarded capture/restore/comparison helpers and diagnostics |

All four encryption/decryption round-trips were verified. Database import and application extraction used recovered copies of the encrypted artifacts. Encrypted-file checksums and a nonsecret `BACKUP-INFO.txt` remain beside the artifacts. Plaintext dumps, client option file, extracted application/credential copies and other temporary backup files were removed after verification. No secure-erasure claim is made. Original operational files and the original credential-delivery vault remain untouched.

**Recovery limitation:** this is a tested local, same-owner/profile DPAPI recovery, not an offsite or Windows-profile-loss recovery solution. Preserve the Windows profile/DPAPI recovery keys; independent escrow/offsite retention remains separately planned. MySQL system accounts/global configuration were not restored or changed; application connection/key configuration is preserved in the encrypted application archive. Restored original ACL information is retained, but private extraction used the restrictive backup ACL rather than reopening original inherited permissions.

## Verification actually executed

Capture used direct guarded PDO reads, `START TRANSACTION ... READ ONLY`, `LOCK INSTANCE FOR BACKUP` and `mysqldump --single-transaction --skip-lock-tables --skip-add-locks --routines --events --triggers --hex-blob --no-tablespaces --set-gtid-purged=OFF --column-statistics=0 --default-character-set=utf8mb4`. Credentials were supplied through an ACL-protected temporary option file, never command-line passwords. The dump contained no `USE natija`, source-qualified routing or database-creation statements. The restore target was new, name-guarded and explicitly selected by the client; it used the source database charset/collation defaults.

| Check | Actual result |
|---|---|
| Complete data | **50 tables, 888 rows**; every column value, NULL, binary value and generated value compared using deterministic PK ordering and length-framed SHA-256 fingerprints; all matched |
| IDs and allocation | Every complete PK inventory matched; AUTO_INCREMENT definitions and all **9 identifier sequence rows/values** matched, including skipped high-water positions |
| Structural metadata | **50 PK, 76 UNIQUE, 135 CHECK, 95 FK**; columns/types/defaults/nullability/charset/collation/generated expressions, index definitions, CHECK expressions/enforcement and FK columns/actions matched |
| Referential integrity | Full nullable/composite-aware orphan checks for all **95 FK constraints**, source and restore: **0 orphans**; restored references confined to restored schema |
| Triggers | **51**, with exact bodies, execution order, event/timing, definer, SQL mode and character context after the restoration adjustment below |
| Storage/extra objects | All source tables InnoDB; engine/row format/collation/options matched. Views/routines/events: **0/0/0** |
| Application files | **14,272 files, 120,089,457 bytes**; paths, sizes and every file hash matched after encrypted-archive recovery/extraction; pre/post source manifests also matched |
| Credentials | `.env`/configuration included in full-file comparison; stored user rows/hashes unchanged. Separate vault: **1 file / 5 protected records**, byte-matched and owner-decryptable without revealing plaintext; no login test or reset performed |
| Operational source | Full data/ID/schema/trigger/counter/revision snapshots unchanged after the isolated database restore |

The standard isolated dump import temporarily defers FK checks in its own import session to restore cyclic/out-of-order definitions; operational FK settings were never changed. Acceptance required all restored FKs to exist with exact metadata and all 95 orphan checks to pass. No migration workaround or permanently disabled constraint was introduced.

### Definition-text differences encountered and resolved

The first strict comparison correctly rejected two text categories:

1. Nine tables' restored `SHOW CREATE TABLE` output includes redundant `CHARACTER SET utf8mb4` before the same explicit utf8mb4 collation. Independent column metadata already matched exactly. DDL comparison removes only that redundant spelling from both sides; everything else, including AUTO_INCREMENT, keys and CHECKs, must still match. Raw original/restored DDL is retained. Raw DDL is **not** claimed byte-identical.
2. The native client normalized CRLF in some trigger bodies. Original bodies were replayed through PDO **only in the isolated schema**, retaining original creation context and per-event order. All 51 trigger bodies/context/order then matched exactly. The initial failed report and subsequent successful evidence are retained.

Server-generated creation timestamps for newly restored schema objects naturally differ; academic row timestamps were included in the exact data comparison. These checks prove preservation/restoration of the current schema, not runtime correctness of the future 15-table design.

### Academic checkpoint and amendment feasibility

- Session **2083 Active**; school **1**, Active Admin **1**, Teacher profiles/accounts **5/5**, students **38**, enrollments/roll owners **37/37**, Active assignments **25**.
- **EXM000001 Scheduled, revision 99**; five finalized classes, 25 subjects/schedules, 37 participants/current symbols, 185 applicability records, **328 unchanged audit events**. Marks/import/result/publication/grant tables remain empty.
- Class configuration/roster/source tuples: **6/3/15, 6/3/13, 6/3/17, 6/3/14, 6/3/18**, preserved by existing class ID.
- Global next counters: Student **39**, Teacher **6**, Examination **2**, Symbol bs:2083 **38**. Roll cohort 6/7/8/9/10 next values **8/6/10/7/11**, all preserved exactly.
- Read-only feasibility checks returned **0** duplicate student/session enrollments, duplicate scoped rolls, unreferenced roll owners, roll counters without real anchor candidates, optional offerings, nonapplicable subject rows, retired symbols, unlinked Teachers or unsupported exam types.

Thus the **current data** supports the amended reductions without renumbering or lost ownership. No new roll-anchor schema, concurrent allocation behavior, Verified-correction service or published recovery implementation was executed/tested. Those require their later approved phase tests. Published containment is withdrawal plus immutable preservation; corrected republication under original identifiers remains separately gated in DS01.5.

## Recovery, migration and rollback procedure

1. **Recover privately:** create a fresh owner/SYSTEM-only directory outside the web root. Check encrypted-file hashes; use .NET `ProtectedData.Unprotect(..., CurrentUser)` to recover the provenance and three data archives. Check the recorded plaintext hashes before use. Never decrypt into the repository or public storage, and never print `.env`/vault contents.
2. **Restore to a new isolated database:** use a fresh `natija_ds02_<UTC timestamp>` identifier, require nonexistence and reject `natija` as a creation/import/replay target. Recreate the source default charset/collation. Use the recovered SQL with an explicit target, protected option file and no source `USE`/qualified references. Import, replay original trigger context/bodies where required, then run the retained snapshot/comparison helpers and all FK checks. Do not overwrite a prior checkpoint or run operational down migrations.
3. **Recover files without executing the app:** extract application and credential archives into protected scratch locations and compare complete manifests. Retained helpers originally load the existing local vendor/autoload and `.env`; for recovery without the original application directory, first extract that archive and explicitly retarget helper autoload/config reads to the protected recovered copy. Do not boot Laravel against its preserved original `.env`, which intentionally still names `natija`.
4. **Before a later approved rehearsal:** use a separate working copy, a dedicated isolated DB/config and private storage; clear/regenerate cached configuration only there. Confirm effective DB host/name and deny source connections before any application/migration command. No queues, notifications or public access. Operational-data migration rehearsals and synthetic behavioral tests use separate databases; do not run destructive functional tests over this preserved baseline. Temporary shadow tables are authorized only in the isolated migration environment, not operational `natija`.
5. **Before DS03+ cutover:** obtain phase approval, refresh inventory/backup if data or code changed, produce explicit legacy-to-target ID maps, rehearse additive backfill and validation, then switch consumers only after parity. The encrypted source PK inventory is provenance, not a fabricated completed target mapping. Retain old tables until separately approved contraction. Handle MySQL auto-committing DDL with recorded checkpoints and reviewed forward repair; never disable operational integrity checks to force migration success.
6. **Rollback:** DS02 needs no operational rollback because it changed no operational data/schema. Keep the isolated restore as evidence. A failed rehearsal is abandoned and restored into a fresh isolated target; nothing is copied over `natija`. For future populated cutovers, restore code/config and reconcile/replay post-checkpoint writes, ownership counters and audit before switching authority; a stale backup alone is insufficient. Do not decrease counters or overwrite sealed published history. Published-result errors use the approved withdrawal/incident contract, never a database rollback over later academic work.

No operational cutover, destructive rollback or service restart was rehearsed here. Local restore evidence does not establish production RPO/RTO or offsite disaster recovery.

## DS03 readiness and publication

**DS02 exit checks passed. DS03 is ready for separate review/authorization**, with current preservation preflight exceptions zero. The next phase is only Teacher/User consolidation, not academic/marks/result contraction. Recheck drift against this checkpoint before implementation; existing user changes were included in the private backup and remain uncommitted by this task.

Commit separation: finalized architecture **997b9bd**; this DS02 verification document is a separate documentation-only commit. Only documentation is pushed to GitHub. No SQL dump, backup, credential/configuration secret, private asset, student record, PK manifest or diagnostic file is committed. The source and isolated databases still each have the original 50-table schema; the 19-table target remains a future approved implementation goal.
