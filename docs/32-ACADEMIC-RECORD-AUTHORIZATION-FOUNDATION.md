# B03.2 — Academic Record Authorization Foundation

## Authority and verification

B03.1 commits `c10d99c` and `4f8d80e` were verified in local history with origin/main at `4f8d80e77764539b0af43349e20e1aa80c778605`. This task follows [roadmap B03](17-FRONTEND-FREEZE-BACKEND-HANDOFF.md), approved identity/academic contracts in [19](19-DATABASE-SCHEMA-AND-RELATIONSHIP-DESIGN.md), and role/privacy/history contracts in [20](20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md). It adds read foundation only, not B04-B06 CRUD or endpoint integration.

## Explicit read matrix

| Resource | Active ready Admin | Active ready Teacher |
| --- | --- | --- |
| AcademicSession, SchoolClass, Section, Subject | Selected official fields, school-wide | Assigned reference identities only: session id/label; class/section id/name; subject id/code/name |
| ClassOffering, Cohort, SubjectOffering | Selected official scope/configuration fields | IDs linking the exact assigned session/class/cohort/subject only |
| Student, Enrollment | Selected official identity/contact or enrollment-history fields | Denied, including when the student belongs to an assigned cohort |
| Teacher profile | Selected official profile fields | Own linked official profile only; no assignment is needed for own profile access |
| User accounts, assignments, future business models | Not granted through this layer | Not granted through this layer; existing policies remain separate |

Guests, unsupported roles, disabled/revoked/mandatory-change accounts deny. Every academic create/update/delete/restore/forceDelete ability remains undefined/denied in this read layer, including for Admins, until the corresponding state-aware CRUD authorization is approved. Existing User account provisioning/password policies are not replaced. There is no global Admin bypass.

## Reusable enforcement

`AcademicRecordReads` contains an explicit model and per-role field registry. `AcademicRecordPolicy::view` is registered only for the ten supported model types. The named `read-academic-records` Gate authorizes collections with an explicit model class and optional scope; generic unscoped viewAny is not granted.

Teacher academic queries derive their record IDs using the unchanged B03.1 `TeacherAssignment::accessibleTo` predicate, including ownership, effective interval, complete validated scope, sectionless handling and fresh account/link/version checks. No assignment predicate is copied. Scope mismatch/missing/forged IDs and extra scope selectors fail closed. Sectionless scope produces no fabricated Section record. Historical cohort responsibility remains unchanged.

Own Teacher-profile queries match teachers.user_id to the signed-in User and independently recheck current account role/status/password-change flag/auth_version. They accept no academic context and do not require an assignment. Admin read queries likewise recheck the persisted actor; a cached or forged Admin role cannot read private records. Existing auth/staff-session middleware is still required for HTTP access; this layer does not create a session or replace CSRF/current-password guards.

Use the server-selected authenticated actor and a coded model class, never a request-selected actor or arbitrary model:

```php
Gate::authorize('read-academic-records', [Subject::class, $scope]);
$rows = AcademicRecordReads::query(Subject::class, $request->user(), $scope)->paginate(20);

Gate::authorize('view', [$boundRecord, $scope]);
$record = AcademicRecordReads::query($boundRecord::class, $request->user(), $scope)
    ->findOrFail($boundRecord->getKey());
```

For Teacher profiles use no academic scope. A policy grant is not permission to serialize a raw route-bound model. Retrieve through the projected query: SQL columns are allowlisted, and hydrated models have an explicit visible-field list. Unapproved added columns and eager-loaded relations do not appear in normal array/JSON serialization. Private photo/storage paths, user/account relations, credential/epoch data, generated control columns and internal revisions are not response fields. Admin Student DOB/contact reads are explicitly administrative; Teachers receive no student-master data. Own official Teacher DOB/contact/professional fields are readable only by that Teacher or an authorized Admin.

Callers must not bypass the layer with raw attributes, override visibility, broaden authorization predicates with OR, or share time-bound builders/models across principals/requests. No dynamic client field selector is provided. Endpoint integration must retain fresh policy checks, bounded queries and safe serialization.

## Deliberate permission gates and deferred dependencies

**Subsequent owner approval:** the scoped Teacher roster field contract is now approved
in documents 19/20 and [33](33-B03-FOUNDATION-CLOSURE-AND-B04-PLAN.md). The paragraph below
records the historical B03.2 decision. Code still denies raw Student/Enrollment reads;
roster projection and export enforcement require their corresponding functional tasks.
This documentation update neither enables reads nor changes the recorded test results.

No general Teacher Student/Enrollment read-field list or enrollment-segment selection rule was found in the approved contracts. The exam-bound ID/name export requirement in document 19 D09 does not authorize a general student-master lookup, DOB/contact/guardian disclosure or historical enrollment browsing. Therefore Teacher Student/Enrollment reads stay denied pending explicit approval. This is the requested fail-closed behavior, not an invented roster rule or a schema blocker.

Roll reservations, optional-subject choices, official profile edits, assignment CRUD, examinations, marks, imports, result runs, publication, assets and public/PDF grants are outside the model registry. Their permissions depend on approved lifecycle/roster/ownership/retention services and will be added only with their own implementation authorization. No speculative policies or academic mutation services are introduced here.

Existing frontend mocks and real staff account/password routes remain unchanged. Real B04-B06 endpoints must explicitly wire these gates/scopes before exposing database-backed records. No application route, frontend, schema, permission table or dependency changed; no first-admin/backfill or business-policy gate was bypassed.

## Executed checks

- Combined focused record, B03.1 assignment-scope and role-matrix run: **22 passed / 820 assertions**, no failures/skips. Covers allowed projections, all ten model read permissions, mutation denials, ownership, scope mismatch, forged IDs/principals, safe eager-relation/extra-column serialization, live revocation, sectionless scopes and existing session/password redirects.
- Pint, syntax/UTF-8 for all four task PHP files, documentation links and diff checks passed. Owned test-schema cleanup inventory: **zero remaining**. No full regression, browser or visual checks were performed.
- All writes were synthetic fixtures in owned isolated MySQL schemas. No development/production data mutation or deployment occurred. Unrelated work and frontend freeze preserved.

No implementation blocker remained at B03.2 completion. The later owner approval resolves the scoped roster-field requirement; actual roster/endpoint/export enforcement remains deferred under document 33. This report does not claim that enforcement was implemented. Stop after B03.2.
