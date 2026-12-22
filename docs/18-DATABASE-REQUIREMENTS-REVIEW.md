# B01.1 — Database Requirements Review

**Status:** Requirements review only; no schema approval or implementation.
**Baseline:** frontend tag `v0.1.0-frontend` / commit `a09f79f`.

## Authority and evidence

Confirmed scope comes from AGENTS.md, explicit owner requests and the accepted
[frontend handoff](17-FRONTEND-FREEZE-BACKEND-HANDOFF.md). Requirements/business-rule/
role/database documents 01–06 remain planning drafts, not approval of their proposed
tables, constraints or school policies. No original proposal PDF/DOCX was found in
the repository search; its baseline is recorded in AGENTS.md. Frontend acceptance
confirms interface scope, not backend rules or physical data design.

Reviewed database migrations, User model/factory/seeder and relevant assignment,
student, examination, submission, result, marksheet and import fixtures. No database
connection, schema introspection, migration, seeding or database write was performed.

## Confirmed required concepts and responsibilities

These are domain responsibilities, **not finalized tables or columns**.

| Concept | Responsibility / required information |
| --- | --- |
| Staff account and teacher profile | Administrator/Teacher access; staff identity and account lifecycle distinct from teacher contact/professional data and assignments. Students do not require an account. |
| Academic session, class, section, subject | Valid academic scope, session dates/status, class/section organization and subject code/name/status. Subject offerings must be linked to the appropriate session/class scope. |
| Student identity | Stable identity, name, DOB and approved registration/contact information; accepted UI includes gender, guardian, contact and address. Names/DOB are not unique identifiers. |
| Enrollment | Connect student to academic session, class, section where applicable, roll and enrollment status; retain historical enrollments separately from identity. |
| Teacher assignment | Connect teacher to session/class/section/subject scope; constrain access and preserve who was assigned when marks were entered. |
| Examination and subject configuration | Title/type/dates and valid academic scope; applicable subjects, full/pass and theory/practical limits. UI pass marks may be unset, not an approved pass criterion. |
| Examination participation and symbol association | Explicit eligible roster linked to enrollment; symbol supports unambiguous examination/symbol/DOB lookup. Enrollment alone must not silently imply participation. |
| Schedule | Associate exam subject/cohort with date/time and approved location information. Clash, rescheduling and granularity rules remain open. |
| Marks and submission review | Participant/subject/component values; distinguish missing, zero and absence; preserve author, draft/submission/review context and returned remarks. |
| Result, ranking, verification and publication | Approved calculation outputs and status, comparable ranking cohort, reviewer/publisher and revision consistency. Screen, reports and PDF must use the same authoritative result data. |
| School settings, academic change evidence | Supply school details and approved examination presentation/policy configuration; record consequential academic changes with actor/time/reason without credential leakage. |

XLSX import/export, reports and PDF generation are required backend capabilities;
they do not automatically require separate permanent tables. File retention,
import batches, policy versions and document snapshots are design proposals.

## Relationships and cardinalities to carry into B01.2

Logical direction is supported by requirements; physical junctions/optionalities
remain proposals until the decisions below are approved.

- Student **1 → 0..many enrollments**; each enrollment references one identity and
  one valid session/class/section scope. Concurrent/transfer enrollment constraints
  and section-less classes remain undecided.
- Class **1 → 0..many sections**; a section belongs to a class under the proposed
  interpretation. Decide whether classes/sections are reusable masters or session
  instances. Session/class/subject offerings are potentially many-to-many.
- Teacher **1 → 0..many assignments**; an assignment belongs to one teacher and
  one teaching scope. Multiple concurrent teachers for the same scope is unresolved.
  Proposed account/profile mapping: staff account **1 → 0..1 teacher profile**;
  mandatory linkage, provisioning timing and multiple-role accounts require approval.
- Session **1 → many exams** in the logical lifecycle. Fixtures use one class per
  exam; the draft database document proposes an exam spanning multiple groups.
  **Do not settle this cardinality from fixtures alone.**
- Exam/class scope **1 → many configured subjects and participants**. Enrollment
  **1 → 0..many participations** across exams; each participation must match the
  exam scope. A participant takes only their applicable configured subjects.
- Participation × configured subject supports marks and approved components.
  Submission/review batches group marks by the eventual approved submission unit;
  exact batching cardinality is not yet confirmed.
- Exam/cohort can have multiple processing revisions; each revision contains its
  participant results and subject outcomes. Verification/publication must identify
  the same immutable/reproducible revision. Version/run/current-publication entities
  are recommended representations, not approved schema requirements.

## Uniqueness, validation and historical integrity

**Confirmed invariants:** stable internal keys; valid academic/assignment/participant
associations; no duplicate logical marks; no arbitrary symbol/DOB match; server-side
validation and database-enforced approved uniqueness; transaction-safe bulk writes;
no unprotected MAX+1 allocation. Match XLSX rows by Student ID, not student name.
Never default missing marks to zero, silently clamp marks, or publish incomplete,
invalid or stale-verified results. Unpublished records/PDFs must remain private.
Repeated allocation, import or result processing must not create duplicate logical records.

**Proposed constraint scopes requiring approval:** session name; class/section names;
subject code (global versus session/class); student/teacher display codes; enrollment
uniqueness; roll within session/class/section; symbol within exam or globally;
assignment duplicates/overlaps; exam naming/type uniqueness; one participant per
exam scope/enrollment; mark/component uniqueness per participant/subject/revision.
The starter email uniqueness exists in source; username support is not implemented.

Preserve identity, prior enrollment/participation, historical subject limits, marks
authorship and published result evidence. Assignment/profile edits must not erase
history or silently change marksheets. Recommend restrictive deletion/archival and
versioned correction/publication records; exact retention, DOB/name correction,
withdrawal and reissue rules need approval. Numeric precision, scale and rounding
must follow approved school rules; fixture display strings are not storage types.

## Existing Laravel assets and reuse

- Three starter migrations exist under `database/migrations/`: users/reset tokens/
  sessions; cache/cache locks; jobs/job batches/failed jobs — **eight tables declared**.
  This is source inventory only; whether they are applied is unknown.
- `app/Models/User.php` is the only model. Reuse its Laravel authentication base,
  factory/notifiable support, hidden password/token fields and hashed password cast.
  No role, teacher linkage, username, academic models or domain relationships exist.
- `UserFactory` and `DatabaseSeeder` provide a generic demo user, not controlled
  staff provisioning or academic seeds. Neither was executed; do not use demo
  credentials as a production provisioning strategy.
- MySQL is the approved target. `config/database.php` falls back to SQLite when no
  connection is specified; that is not evidence of configured MySQL or a schema.
  Connection, installed version, applied migrations and test isolation remain unverified.

## Fixture evidence versus assumptions

Fixtures demonstrate session-scoped enrollment and assignments, string roll/symbol
values, component limits, explicit rosters and result revisions. They are synthetic
and incomplete: the current Final exam has only one configured subject with unset
pass marks; historical results contain separately authored subject snapshots. Teacher
Submitted/Verified/Returned examples are alternative states, not a transition history.
Dashboard aggregates are illustrative. No grading formula, rank policy, universal
symbol format, global subject-code scope or enrollment limit follows from this data.
Do not migrate fixtures verbatim or introduce academic groups merely because the
draft schema proposes them. Single-school operation is recommended, not a tenancy mandate.

## Owner decisions / questions before dependent design

| Gate | Approval question |
| --- | --- |
| O-01/O-02 | Confirm single-school configuration; session/calendar and canonical DOB handling; section optionality, subject offerings, concurrent enrollment, promotion/transfer/archival and required identity fields. |
| O-03/O-04 | What are roll, symbol and display-code uniqueness/normalization scopes? Are manual/automatic allocation, reuse and correction approved, and how is ambiguous lookup prevented? |
| O-05/extensions | Are admit cards and extended historical/roll-number search approved? Set eligibility, issue/reissue and retention rules before adding supporting structures. |
| Assignment/account | One account per teacher? Multi-role staff? Multiple teachers/substitutes in a scope, effective dates and reassignment rights? |
| O-14/exam scope | Is an examination class-specific or shared across classes? What controls eligibility, optional subjects, retests, roster edits, schedules and clashes? |
| O-06/O-07 | Confirm mark/component maxima and pass criteria, decimals, missing/absence/failure treatment, grade/GPA rules, precision and rounding. |
| O-08 | Confirm ranking cohort, eligibility, comparator and ties. |
| O-09 | What is the submission/review/publication unit? Who can return/reopen/correct, and which transitions, locks, revision invalidations and historical corrections are permitted? |
| O-10 | Confirm identifier/DOB lookup grants and expiry, privileged access, audit/record/PDF retention and handling of corrected identity data. |
| XLSX | Approve template version/limits, duplicate/unknown/missing rows, partial versus atomic apply, import audit and file retention. |
| O-11/O-12/O-13 | Verify target MySQL/tool versions, dedicated test database, recovery/performance targets and justified bounded lookup/index architecture before dependent physical decisions. |

The algorithm-selection conflict recorded in the F16 handoff (proposal/AGENTS versus
planning drafts) also needs explicit reconciliation before calculation/ranking/lookup
implementation. It does not justify speculative schema structures now.

**Review outcome:** core domain boundaries are identifiable, but these open decisions
prevent final constraints/cardinalities. B01.2 must review proposals and approvals;
this report does not approve an ERD, DDL, field types or new models. Documentation
UTF-8/link/whitespace checks only; application/database tests were not run because
no application changes were made and this task forbids database writes. No browser
or visual checks. Stop before B01.2.
