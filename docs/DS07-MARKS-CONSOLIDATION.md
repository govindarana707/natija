# DS07 — Marks consolidation

Verified locally against the DS01.5 amendments. DS06 had 30 business and 38 physical tables. DS07 has **26 business and 34 physical tables**, including eight infrastructure tables. The next phase requires authorization.

## Ownership and workflow

| Retired source | Current owner |
| --- | --- |
| participant_subjects | Roster finalization creates a Pending mark for each Included participant and compulsory exam subject in the class. Scores and authorship start null. |
| marks_batches | Subject and section progress comes from grouped marks. Class-wide source revision lives on exam_classes. |
| marks_entries | marks owns component scores, explicit absence, author, original assignment, last editor and row revision. |
| marks_submissions | Each mark records its own submission and review. Selected rows share one transaction and audit correlation. |
| submitted_marks | Verified values stay locked on marks. Append-only audit_events hold prior revisions and reasons. subject_results pins the mark ID and revision used in calculation. |

Each participant and exam subject pair is unique. Composite keys bind participant, exam class, class, section and exam subject. Frozen roster rows cannot be deleted. A Teacher needs the exact current class, section and subject assignment. Staff credentials, assignment, lifecycle, target rows and expected revisions are checked again under locks. Each successful change set advances the class source once. Other open pages and XLSX previews for that class require refresh after a change. Bulk validation, evidence and state changes commit together.

Saving creates a Draft. Submission requires complete applicable components and explicit confirmation. Blank, zero and absence are distinct. An Admin separately verifies or returns Submitted marks with confirmation and a reason. Returned marks require a fresh draft, submission and review. The Teacher submission screen shows current submitted or reviewed rows. The audit log retains previous actions. Imports use the same save service and cannot submit or review.

## Correction boundary

Before the first publication, an Admin may authorize a reasoned correction of selected Verified marks in Marks Entry or Processing. The transaction records the previous mark and review, authorizes only those rows, advances the source and invalidates complete class output, ranking and result approval. The sealed invalid run retains its manifest and children. Current result selection and exports exclude invalid runs. Processing permits edits only on authorized rows. Fresh submission and Admin verification clear authorization. Whole-class calculation, ranking and independent result review must precede publication again. Publication history permanently blocks correction, including after withdrawal.

## Verification and recovery

- Installed the clean baseline on isolated MySQL with FK enforcement enabled. The migration test checked complete rollback and identical reinstallation. The local reset verified the isolated schema hash, columns, constraints, foreign keys, triggers and protected DS02 artifacts.
- Preflight found one Admin and zero students, participants, draft entries or publications. The approved maintenance reset replaced only the local development database. It checked retained school configuration and Admin login fields in memory, then compared installed metadata and inventory. Operational verification found **63 foreign keys** and all five retired tables absent. Maintenance ended successfully.
- Focused PHPUnit runs used the dedicated MySQL test connection. The 37 × 5 synthetic roster produced 185 Pending marks. A forced failure on the last of 37 rows rolled back the entire selection, source revision and submission audit. The retry committed one correlated set. Correction tests covered stale input, audit rollback, fresh processing and publication and withdrawal seals.
- Additional coverage included exact Teacher access, assignment expiry during lock waits, original authorship, score limits, absence, verification, dashboard readiness, mixed locked and editable spreadsheets, exports, class calculation, ranking, publication and public retrieval. See Ds07BulkTest and Ds07CorrectionTest for the cross-row and class-level cases.
- This is a disposable development baseline. Existing installations require a separate data plan. For a failed local installation keep maintenance enabled and use the guarded reinstallation or protected DS02 restore procedure. DS02 is an earlier recovery point. Never apply the development reset to a populated operational school.

Result runs, grading, publication, import history and other support tables retain their existing phase responsibilities. DS08 remains pending.
