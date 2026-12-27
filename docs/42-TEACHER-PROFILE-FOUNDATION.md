# B06.1/B06.2 Teacher profile foundation

Original roadmap B06 is Teachers and assignments. These owner-authorized micro-tasks cover official profile reads and registration only; B02 remains the account lifecycle implementation, and assignment management is a separate subsequent B06 slice. See document 41 for implemented-scope B05 closure and remaining gates.

## B06.1 Listing/details

Admin-only official profile queries reuse AcademicRecordReads projections (identity, professional and contact fields). Search is literal code/name/contact/email text; approved employment-status filters, bounded 15-row pagination, deterministic name/ID ordering, matching/total counts and empty states replace synthetic rows. Primitive route IDs are resolved after authorization, avoiding cross-role existence disclosure.

Teacher identity, staff account and assignment information are separate panels. Account summary requires the existing User viewAny permission and selects only role/status, never registered login email, username, password/hash, tokens or auth metadata. Official profile email remains distinct. The dedicated Teacher viewAssignments permission is Admin-only and scoped to the authorized profile; assignment information selects only scope, status/effective dates and bounded related names. No assignment mutation, private assignment reason/actor data, generic assignment-policy bypass or credential provisioning is added. Private photo paths/user-link IDs/control metadata are excluded from official profile serialization.

Verification: listing/details suite 3 passed /55 assertions; final real assignment-history/credential-separation recheck 1 /27. Existing 40 staff-route boundaries 1 /203. Pint, diff and production build passed after synthetic teachers.js removal. No browser/full-suite repeat, dependencies, schema/data changes or deployment. Employment transitions and official correction workflows remain unimplemented.
