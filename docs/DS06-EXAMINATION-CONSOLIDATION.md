# DS06 — Examination consolidation

The owner approved a clean disposable development baseline for this phase. Local MySQL now has **30 business + 8 Laravel infrastructure = 38 physical tables** with 72 foreign keys. The final target remains 15 business / 19 physical.

| Retired table | Owner and enforcement |
|---|---|
| exam_types | examinations.type_code and config/examinations.php. Terminal, Unit Test and Final are the complete list. Requests, filters and a case-sensitive SQL check enforce it. The same normalized name may occur once per session and type. Admin creates and filters examinations with this catalogue. |
| exam_schedules | exam_subjects.starts_at and ends_at (UTC, microseconds), location and schedule_revision. Unscheduled fields are null together. The first save uses expected revision 0 and stores 1. Schedule edits increment this revision independently of the component revision. |
| participant_symbols | exam_participants.symbol as an immutable exam snapshot with a nonunique search index, allocation_mode, allocation_bs_year, allocated_by referencing users, and allocated_at. All allocation evidence is required together, with the year specific to Automatic. Triggers retain participants and freeze allocated identifiers, scope, ownership and provenance. |

**exam_classes** still owns class configuration, revisions, roster confirmation and publication scope. Draft scheduling locks the examination and class, validates both Kathmandu endpoints within the examination dates, rejects shared-student overlaps across examinations, and permits adjoining intervals. Finalization rechecks eligibility, intervals and compulsory applicability. Marks Entry requires completed scheduled intervals. Teacher reads require the current exact assignment and project the frozen roster.

An authorized Admin finalizes a roster in one transaction with applicability, symbols and audit events. The owner key is academic session and student. Reuse the assigned symbol across all exam types, classes and sections. Only a new assignment consumes a serial. A new session gets its own assignment. Manual input normalizes to 1–30 uppercase ASCII letters, digits or hyphens. Automatic symbols concatenate the confirmed BS year and a six-digit school-wide serial. The school singleton lock serializes writers. school_profile.next_symbol starts at 1, advances across years, rejects decreases and stops at 1000000. A request skips up to 100 occupied candidates. Exhaustion or a collision limit stops allocation. The participant, counter, year lock, revisions and audit commit atomically. Exclusion and publication withdrawal preserve ownership. Publication indexing, rotation, public grants and result snapshots now read the participant symbol directly.

## Acceptance

- The guarded MySQL rehearsal installed the baseline in natija_ds06_20261229_151816 with FK checks enabled. Empty migration rollback/reinstallation and populated rollback refusal were tested on disposable schemas.
- The maintenance-only development reset checked the isolated report, source hash, installed metadata and presence of DS02 recovery artifacts. It replaced only local natija, retained and verified school settings and the active Admin login, and cleared disposable academic and Teacher fixtures. The local verifier confirmed 38 tables, 72 FKs and absence of all three retired tables. Maintenance was released.
- 50 distinct focused tests passed across corrected runs. The first two groups covered 33 workflow/consumer cases and 15 constraint/configuration cases. Twelve failures exposed stale type, schedule, roster, rollback and class fixtures. Eleven passed on the corrected run. The remaining lifecycle fixture now checks missing archival attestations and an invalid transition with complete attestations separately. Its rerun and two inventory/migration checks passed (3 tests, 69 assertions).
- Coverage includes Admin/Teacher boundaries, SQL type and symbol checks, cross-year continuity, collision handling, immutable ownership, rollback on audit failure, stale edits, Kathmandu timing, overlap and lock contention, finalization, scoped Teacher roster, terminal publication, HMAC lookup and key maintenance. PHP syntax, focused formatting and Git whitespace checks were performed.
- This baseline requires an empty database. For failed development installation keep maintenance active and use the verified development reset or the protected DS02 recovery procedure with its matching application revision. Populated rollback refuses destructive changes. Historical DS02 artifacts and user work are outside the commit.

DS06 is complete. DS07 marks consolidation requires separate authorization.


## Optional subject schedules

The owner approved optional subject schedules. Participant preparation and
finalization no longer require a schedule. Existing intervals are still checked
for date containment and student conflicts. Examination start and end dates
remain mandatory. When a subject has no interval, marks entry waits until the
end of the examination's final day in Nepal. Lifecycle, assignment and
publication controls remain in force. No schema change is required.


Routine participant preparation, finalization and subject schedule saves now
record server-generated audit reasons. Exclusion and restoration still require
a staff reason and confirmation. Finalization retains confirmation.


Participant finalization now allocates missing symbols to Included participants
inside the roster transaction. Existing symbols remain unchanged. Each new
allocation retains its own audit event and the school-wide sequence and year lock.



## Academic session assignments and historical recovery

Pause examination writes during migration. Check participants (including excluded reservations), sealed result documents and allocation events before changing indexes. MySQL commits DDL implicitly. Keep a verified backup and use a forward correction if snapshots have already reused a number.

1. Backfill a single distinct historical symbol directly. For competing symbols, use the one distinct currently published symbol only if all published documents agree with their own participant. Leave any other conflict unassigned for review. Historical numbers remain reserved and each original snapshot stays immutable.
2. Check that every session/student with a historical number has a matching registry row or an explicit review case. Any historical number shared between owners must be investigated before rollout. The old unique index prevents this on the baseline.
3. In Participants & Schedule, **Generate Missing Symbols** fills blank Included rows in an editable finalized class. It preserves existing symbols, mark rows and roster confirmation. A stale revision, conflicting history, failed audit or exhausted sequence rolls back the batch. Historical sessions and exams with processed results are protected.
4. Keep enrollment, class, section and year prefix out of identity matching. Reuse carries the original mode and BS year, records the attaching actor and time, and audits reuse. Automatic generation checks both the registry and historical reservations under the school counter lock.
5. Resolve the exam code before verifying symbol and date of birth. Use the exam-specific participant and sealed result document for staff, public grants and PDF output. Canonical selection never rewrites published identity or lookup data.
