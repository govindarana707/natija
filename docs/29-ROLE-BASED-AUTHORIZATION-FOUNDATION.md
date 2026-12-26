# B02.3 — Role-based Authorization Foundation

## Roadmap reconciliation and authority

The authoritative [handoff roadmap](17-FRONTEND-FREEZE-BACKEND-HANDOFF.md) places authentication in B02 and role/record/assignment authorization in B03. The owner explicitly authorizes this B02.3 request as the **coarse B03 foundation**, not completion of B03 or permission to implement assignment/academic services. [Approved integrity contracts](20-DATABASE-CONSTRAINTS-AND-INTEGRITY-DESIGN.md), section 8, and AGENTS.md roles/authorization govern the matrix. Assignment, roster, record, verification and publication guards stay deferred.

Before work, origin/main was verified at `5348ebd`, containing B02.2 commits `0adb815`, `acb0189` and `5348ebd`. Unrelated README and untracked planning files are excluded.

## Explicit permission matrix

| Ability / operation | Ready Active Admin | Ready Active Teacher | Temporary-password staff | Guest / unsupported role |
| --- | --- | --- | --- | --- |
| access-admin-portal | Allow | Deny | Deny | Deny |
| access-teacher-portal | Deny | Allow | Deny | Deny |
| manage-staff-accounts | Allow | Deny | Deny | Deny |
| User viewAny / create | Allow | Deny | Deny | Deny |
| User resetPassword / updateStatus | Allow supported target | Deny | Deny | Deny |
| User view (own staff profile) | Own only | Own only | Deny | Deny |
| User updatePassword | Own only | Own only | Own only, valid unexpired temporary credential | Deny |
| Undefined ability, generic User update/delete, future academic action | Deny | Deny | Deny | Deny |

Ready means stable User identity, supported Admin/Teacher role, Active status, valid account epoch and explicitly completed mandatory password change. Password changes require Active supported identity and a valid temporary expiry where applicable. A Gate does not validate an HTTP session epoch by itself; existing middleware and locked service checks remain required. Admins have no global allow-before hook and cannot use own-password/profile abilities against another account. Temporary resets and last-admin checks are separate controlled operations, not ownership bypasses.

## Implemented enforcement

Central named Gates and UserPolicy are registered in the existing provider. Existing role middleware delegates to the central portal Gate; no additional role middleware/package/permission table is introduced. Unsupported authenticated roles return 403 and have their invalid session cleared. Guest login redirects and invalid/revoked/disabled-session handling remain authentication boundaries, not role permission grants.

Foundation micro-task `5cab222` was committed/pushed separately after the first focused checks. Existing controls now share the same policy:

- Existing role middleware maps its Admin/Teacher parameter to the named portal Gate; unsupported parameters and unknown abilities do not grant access.
- Account listing and provisioning authorize User viewAny/create. Reset/status transactions authorize the fresh locked actor and target through resetPassword/updateStatus. Auth_version checks, school/User lock ordering, last-admin protection, audit and session revocation remain intact.
- Password requests/forms and locked changes authorize User updatePassword against the server-selected signed-in account. Body/query identity, role or epoch fields cannot select another account or grant privileges. Current password, expiry and password validation remain separate mandatory checks.
- The existing Teacher profile preview authorizes User view against the signed-in User. Profile fixture rendering is not a claim that database-backed Teacher record/assignment authorization is complete.
- Login eligibility reuses the supported/active staff predicate; Teacher profile linkage remains a distinct authentication invariant. No global Admin allow-before hook is installed.

No new business endpoint, schema, UI change or assignment authorization is introduced. The authenticated browser/JSON permission denial is 403. Guest browser requests still redirect to login (JSON guests use Laravel's 401); disabled/revoked/expired sessions are invalidated, and mandatory first-login requests still redirect to password change. Missing routes/unsupported verbs retain 404/405. Business validation, including last-admin refusal, retains 422 rather than being mislabeled as a role denial.

## Verification

Initial focused matrix, route boundary and Admin/Teacher dashboard checks: **12 passed / 233 assertions**. Isolated authorization plus preserved last-admin race: **6 passed / 79 assertions**. Existing top-level Laravel/view/Unit regressions: **50 passed / 390 assertions**. Combined authentication/authorization regression: **34 passed / 708 assertions**, including isolated MySQL provisioning/password/session tests and the actual two-process last-admin race. No failures or skips. Final independent matrix, missing-identity denial and portal regression recheck: **12 passed / 235 assertions**. The matrix expectations are independently declared rather than copied from the production permission map.

Pint, task-file PHP syntax, strict UTF-8, local documentation links and diff checks passed. No owned test schemas remain after the isolated tests. No production/development data, migrations, packages or UI files changed. This is focused authentication/authorization verification; the unrelated complete B01 database suite was not repeated.

## Deferred authorization and limitations

Future academic modules must combine auth + existing staff-session middleware with narrowly approved action/record policies. Portal entry is not permission to act on any academic record. Assignment ownership/effective dates, class/section/subject scope, confirmed exam roster, marks state, verification, publication, PDFs and public grants remain deferred to the authorized B03/B06 and later modules. No academic CRUD, official profile editing or role-replacement workflow is implemented. Undefined generic User update/delete and academic abilities deny by default.

No browser checks are performed. Synthetic role principals exercise unsupported values without weakening the approved database role CHECK. Real account mutations are tested only in owned isolated MySQL schemas. HTTP ownership probes are registered inside tests only, not production routes. Existing preview restrictions, frontend freeze, deployment/initial-admin prerequisites and backfill gate remain unchanged. No implementation blocker is identified; this is not completion of full B03 or approval to start another phase.
