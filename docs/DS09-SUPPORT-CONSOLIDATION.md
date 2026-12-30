# DS09 — Local support consolidation

Owner-approved development baseline. DS09 ends here. DS10 requires separate authorization.

## Physical inventory

The single MySQL baseline adds Laravel's migration ledger to the 18 tables in [the schema](../database/schema/ds09.php). Isolated and local installations both reached **15 business / 19 physical**, down from 18 / 26.

- Business: `academic_sessions`, `audit_events`, `classes`, `enrollments`, `exam_classes`, `exam_participants`, `exam_subjects`, `examinations`, `marks`, `school_profile`, `student_results`, `students`, `subjects`, `teacher_assignments`, `users`.
- Infrastructure: `migrations`, `sessions`, `cache`, `cache_locks`. Local checks found 40 foreign keys, 26 triggers and FK checks enabled. No shadows or auxiliary domain registries.

## Reduced runtime

- The locked school row owns student, Teacher, exam and global symbol counters. Allocation and audit commit together. Direct decreases fail. Permanent section/class roll anchors remain in enrollments.
- One current database session grant replaces `result_access_grants`. The encrypted payload holds the opaque token. Dedicated nullable columns bind its unique digest, result, identity revision, publication epoch and exact 15-minute window. Database cache locks serialize web session writes. Rotation, identity correction, withdrawal and session loss invalidate access. Hourly cleanup clears expired fields. Each web/PDF access checks live authority, including immediately before delivery.
- For lookup rotation, pause through the Admin operation before switching active key configuration. Keep both secrets private. Reload the configured workers, rekey under the school lock, verify every published class and probe the configured active key before resuming. Public requests fail closed throughout. A failed transaction preserves the pause. Restore the previous active version and rekey back under pause if needed. Each published record has one indexed HMAC-SHA256 digest.
- `marks_imports` becomes one 15-minute preview in the encrypted staff session, bound to login epoch, session, UUID, scope, template revisions and checksum. Private XLSX files are rechecked on confirmation. Only validated draft changes and their unique applied audit receipt commit together. Matching replays return the receipt after current authorization. Replacing, cancelling and applying discard previews. Expired previews cannot apply. Hourly cleanup scans only managed private UUID files. The scheduler must run for abandoned-file cleanup.
- Progression uses a session class's explicit published exam pointer, final-class flag and linked enrollments. Admin selects the next-session destination. Promotion and graduation require current Pass evidence. Repeat and completion need no pointer. Source-class examinations must be resolved. Session closure also requires period end, all exams resolved with current publication evidence and no Pending/Active enrollments.
- Consumer checks found no application background jobs, batch dispatch or public reset broker. Removed the queue listener and `jobs`, `job_batches`, `failed_jobs` and `password_reset_tokens`. Work executes synchronously, propagates exceptions and logs failure class and connection. Staff password changes and Admin resets retain existing credential controls. Database cache serves throttles, locks and scheduler exclusion. Both cleanup tasks are hourly UTC.

## Verification and recovery

The isolated installation and disposable MySQL rollback/remigration checked table counts, schema fingerprints, guards and referential integrity. The local reset required an exact DS08 inventory, empty source dependencies, local maintenance, private DS02 recovery artifacts and matching isolated metadata. It compared retained Admin credential fields and school configuration privately and verified the local schema before reopening. Existing file sessions require a new login. Local driver settings were backed up with current-user DPAPI protection.

Focused PHPUnit runs used synthetic records in owned loopback MySQL schemas with the database test opt-in. **70 distinct tests passed** after fixture and session configuration corrections. Coverage included counters, contention, rollback, staff sessions and throttling, sync failure propagation, database rate counters and locks, XLSX preview boundaries, cancellation, stale input, rollback and duplicate confirmation, publication, key rotation, grant replacement and expiry, PDF, progression and closure. Historical tests built for earlier migration chains remain outside the focused run.

This is a clean development reset. For recovery keep the local application in maintenance, restore compatible code and protected configuration together with a matching backup in isolation, verify access and inventory, then reopen. A baseline rollback refuses populated business tables. Never apply this reset to production. Existing DS02 artifacts remain the separate recovery point.
