# DS08 — Class results, publication and secure lookup

The owner authorized the clean DS08 development baseline under DS01.5. Verified inventory is **18 business and 26 physical tables**, including eight infrastructure tables. The installation has 45 foreign keys. The previous baseline had 26 business and 34 physical tables.

| Retired tables | Current owner |
| --- | --- |
| grading_policies, grading_bands | GradingRegistry pins the initial D06/A04 policy, eight bands, rounding and display rules. exam_classes.grading_version selects the immutable contract. |
| result_runs, publications | exam_classes owns one generation counter, source digest, staff actions, verification, publication, backup reference, withdrawal and grant epoch. |
| subject_results | One student_results row per participant holds typed totals, credit weighting, eligibility, cohort signature, rank and a sealed document. The document includes the frozen identity, subject scores and configurations, grading evidence and printed school details. |
| result_lookup_keys | One unique version and binary HMAC-SHA256 digest on each currently published student_results row. |
| year_end_plans, year_end_plan_exams | The existing classes progression source selects one examination class. A current Published Pass is required for promotion and graduation. A final class is additionally required for graduation. |

### Result authority

Processing locks the complete class, checks all Included participants and Verified compulsory components, and processes every section together. Grading uses exact component comparisons and weighted credit arithmetic. Display rounding happens at the end. Actual stable Merge Sort computes competition ranks in comparable groups. A section filter preserves class ranks. An identical current retry returns the same output. The class generation advances only for fresh work.

Verification and publication each recheck the source digest, full participant coverage, sealed documents, totals and ranks. Publication requires confirmed manual backup evidence. An authorized reasoned correction before the first publication invalidates the whole class within the marks transaction. Audit keeps the previous generation, source and output evidence. Pending output is removed, then the corrected marks require submission, verification and fresh class processing and review. Historical draft versions are no longer selectable.

### Admin correction of a live publication — approved amendment

One verified subject mark per review. **Edit Marks** opens from the Admin roster for a Published class in Processing or Completed, in a writable academic session. The normal Teacher submission lock and prepublication return workflow still apply. Withdrawal and archival stay terminal for corrections.

1. Supply a correction reason and valid component scores or explicit absence. Preview validates the current seals and projects the proposed revision in memory through the existing grading, credit-weighted GPA and class-wide Merge Sort calculation. The current generation remains public. A 15-minute session preview binds the actor, authentication version, mark, revisions, reason and class output digests.
2. The Admin verifies the preview, supplies a fresh manual backup attestation and confirms republication. The school and examination locks serialize competing writers. Any stale revision or recalculation mismatch requires a new preview.
3. In one transaction, record the verified score change, rebuild and verify the entire class against the original school and identity snapshots, advance the publication generation and access epoch, refresh indexed lookup and revoke grants. A failure rolls back the complete transaction. Existing marksheets already downloaded cannot be recalled.
4. Append-only audit events share a correlation ID. They retain the reason, actor, old and new components, previous header, backup reference and a sealed original document for every participant, including unchanged ranks. For authorized recovery, decrypt the prior document with Laravel Crypt and check its StudentResult digest against the recorded hexadecimal digest. Preserve the application encryption key and prior keys with recovery backups. No public history route exists.

The trigger-only migration replaces three DS09 update guards without changing the 19 tables. The migration and application require coordinated installation during a maintenance window. MySQL DDL commits implicitly. Reversing the migration restores the original guards and retains committed corrections and evidence. Operational installation requires separate approval.

### Withdrawal

Withdrawal requires a category and reason, clears class lookup fields, advances the grant epoch and revokes active grants. Staff can still retrieve the sealed evidence with its withdrawal label. Publication, marks and output remain sealed after withdrawal. New lookup, progression and readiness fail closed. A withdrawn publication cannot be replaced.

### Lookup and maintenance

The existing framed tuple and independent secret supply one indexed HMAC-SHA256 lookup. Recheck examination, participant, symbol, live DOB, identity revision, published header and document seal. Result grants require a persisted database session, a random token digest, the current class epoch and an unexpired 15-minute window. PDF access checks authorization again after rendering. DOB correction updates the matching active student digests and revokes affected grants while retaining printed identity.

For rotation, take the site into maintenance and restrict bypass access to the authorized operator. Keep both secrets private. Configure a fresh version, reload workers, rekey all current publications in one transaction, verify coverage and exercise a controlled probe before reopening. Matching versions with a different digest fail closed. A failed audit rolls the transaction back. After a successful commit, roll back configuration only together with a matching full rekey. The release keeps result_access_grants, marks_imports and identifier_sequences through DS08.

### Local evidence

- Isolated MySQL accepted the clean schema with FK checks enabled. The guarded maintenance reset matched the isolated schema hash, columns, constraints, foreign keys and triggers. The accepted local DS07 baseline contained one Admin, one school, no participants, marks, results or publications, and no stored grading policies or bands. The grading registry derives from the existing approved implementation.
- The reset retained and checked the school configuration and Admin login fields. The protected DS02 recovery files remained in place. The operational check confirmed all retired tables absent and the application returned to service. The active lookup configuration passed the local key guard.
- Focused PHPUnit execution used isolated synthetic records. Coverage included grading edges, tied ranks, class review, stale inputs, role denial, atomic correction, publication rollback, withdrawal, grant expiry, indexed lookup, DOB correction, maintenance rekey, Excel, PDF, progression and closure. Only failed or subsequently affected cases were retried.
- The clean installation has no populated upgrade path. Keep code, grading registry, private key configuration and recovery artifacts compatible. DS02 is an older recovery point. Production release and DS09 require separate authorization.
