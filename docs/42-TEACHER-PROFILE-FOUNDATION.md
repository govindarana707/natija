# B06.1/B06.2 Teacher profile foundation

Original roadmap B06 is Teachers and assignments. These owner-authorized micro-tasks cover official profile reads and registration only; B02 remains the account lifecycle implementation, and assignment management is a separate subsequent B06 slice. See document 41 for implemented-scope B05 closure and remaining gates.

## B06.1 Listing/details

Admin-only official profile queries reuse AcademicRecordReads projections (identity, professional and contact fields). Search is literal code/name/contact/email text; approved employment-status filters, bounded 15-row pagination, deterministic name/ID ordering, matching/total counts and empty states replace synthetic rows. Primitive route IDs are resolved after authorization, avoiding cross-role existence disclosure.

Teacher identity, staff account and assignment information are separate panels. Account summary requires the existing User viewAny permission and selects only role/status, never registered login email, username, password/hash, tokens or auth metadata. Official profile email remains distinct. The dedicated Teacher viewAssignments permission is Admin-only and scoped to the authorized profile; assignment information selects only scope, status/effective dates and bounded related names. No assignment mutation, private assignment reason/actor data, generic assignment-policy bypass or credential provisioning is added. Private photo paths/user-link IDs/control metadata are excluded from official profile serialization.

Verification: listing/details suite 3 passed /55 assertions; final real assignment-history/credential-separation recheck 1 /27. Existing 40 staff-route boundaries 1 /203. Pint, diff and production build passed after synthetic teachers.js removal. No browser/full-suite repeat, dependencies, schema/data changes or deployment. Employment transitions and official correction workflows remain unimplemented.

## B06.2 Registration and cumulative status

Admin-only creation accepts required name, bounded free-text gender, strict AD DOB/joining dates, phone, address, qualification and designation; contact email is optional. Text is trimmed/NFC-normalized and email lowercased. DOB cannot exceed joining date. Forged identifiers, account links, status, photo paths and credential fields are rejected. Registration uses the schema-approved initial Active status without introducing employment transitions.

The transaction locks the school singleton, revalidates the actor/session version and authorization, then locks the global Teacher identifier sequence. IDs are immutable TCH plus four digits; allocation advances atomically, never wraps or reuses gaps. Exhaustion, backwards counters and existing profiles without a reconciled sequence fail closed. Profile, counter and minimal secret-free audit creation roll back together. No account, credential or assignment is created.

Focused verification across this batch: seven listing/registration cases passed (142 assertions); the enhanced canonicalization/audit case passed (27 assertions), and the additional disabled/revoked/mandatory-change case passed (16 assertions), covering eight distinct Teacher tests overall. Approved-create policy check passed (147 assertions); all 42 staff route boundaries passed (213 assertions). Pint, PHP syntax, strict UTF-8, diff and production asset build checks passed. Full boundary regression and its corrected stale preview test are recorded in document 41; no repeat full suite was run.

Read-only follow-up found no remaining matching isolated test schemas; none were deleted manually. No development records, schema or credentials were changed. Manual verification remains owner-operated: open /admin/teachers as Admin, inspect filters/details, then Add Teacher and confirm the generated ID and separate empty account/assignment panels.

Deferred: assignment management, employment lifecycle, official profile corrections and private photo handling; B05 downstream readiness/progression and historical gates remain as recorded in document 41. B06 as a whole is not closed. No new business-policy blocker affects these completed profile slices.

## B06.3 Assignment directory

Reconciled against remote B07 type, Draft examination and class/subject configuration commits; those completed operations are retained. Admin-only assignment history now uses projected database records, literal teacher/subject search, session/status filters, deterministic pagination, counts and empty states. No private profile paths, assignment reasons, actor metadata or credentials are projected. Existing assignment-scoped Teacher policies are preserved; the separate administrative listing ability does not grant Teacher mutation access. Two isolated MySQL cases passed (35 assertions), including historical rows, sectionless display, pagination, role/session denial and production restrictions. No browser checks or development writes.

## B06.4 Planned assignments

Admin-confirmed creation records a reasoned UTC interval in Planned status only. Exact class-offering/cohort/subject alignment is checked under school/actor/profile/session/scope locks; historical sessions and inactive resources fail closed. Overlapping non-cancelled responsibility intervals are rejected across all teachers, including duplicate retries; adjacent half-open intervals are allowed. Atomic audit failure rolls back creation. No account is required or created, no historical row/authorship is retargeted, and no activation, ending, cancellation or reassignment endpoint is introduced. Existing scoped Teacher read policies remain unchanged. Selectors are bounded to 500 records; these are UI bounds, not academic rules.

Focused affected tests: 9 passed /536 assertions, covering Planned creation, forged fields/scopes, historical protection, duplicates/adjacency, audit rollback, two-connection scope contention, existing scope checks and 53 staff route boundaries. Activation/reassignment lifecycle and employment/profile-correction policies remain deferred rather than inferred from schema status vocabulary. No routine full regression or browser checks.

## B06.5 Own official profile and current boundary

Teacher My Profile now resolves the signed-in linked official profile through the existing own-record policy and SQL projection. Forged query identifiers cannot select another profile; missing linkage fails closed. Official personal/professional fields and registered account details are separated. Private photo paths, hashes/tokens and control metadata are excluded. The existing real password form, own-account authorization and account-settings navigation are reused without a second password workflow. Database-backed profile/assignment footers no longer describe these records as synthetic.

Verification: own-profile suite 3 passed /72 assertions. After footer refinements, two affected checks initially matched the unrelated hidden shared preview dialog; assertions were scoped to the sample-data footer and both passed /60 assertions. Changed PHP syntax (14 files), strict UTF-8 (15 files), Pint and diff checks passed. Read-only inspection found zero matching leftover test schemas; none were manually removed. Assets were unchanged, so no redundant build/full regression was run. No browser checks, development writes, schema changes or new dependencies.

Cumulative boundary: B05 implemented-scope closure remains document 41; B06 profile listing/registration, assignment directory/Planned creation and own-profile integration are implemented. B02 still owns account/password lifecycle. Concurrent B07 type, Draft/header/class/subject configuration work is retained, not repeated. Next unfinished B06 operations are explicit assignment activation/ending/cancellation/reassignment and official employment/correction policies; lifecycle eligibility/transition rules require approval before writes. Then reconcile B06 integration and proceed with outstanding B07 schedules, confirmed roster/applicability and symbols under their approved dependency gates. Previously documented B04/B05 readiness and historical gates remain open. Full B06/B07 completion is not claimed.
