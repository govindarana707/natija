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

Ready means supported Admin/Teacher role, Active status, valid account epoch and explicitly completed mandatory password change. Password changes require Active supported identity and a valid temporary expiry where applicable. A Gate does not validate an HTTP session epoch by itself; existing middleware and locked service checks remain required. Admins have no global allow-before hook and cannot use own-password/profile abilities against another account. Temporary resets and last-admin checks are separate controlled operations, not ownership bypasses.

## Implementation progress

Central named Gates and UserPolicy are registered in the existing provider. Existing role middleware delegates to the central portal Gate; no additional role middleware/package/permission table is introduced. Unsupported authenticated roles return 403 and have their invalid session cleared. Guest login redirects and invalid/revoked/disabled-session handling remain authentication boundaries, not role permission grants.

Existing controllers, requests and locked services will be integrated with the policy in the next micro-task. No new business endpoint, schema, UI redesign or assignment authorization is introduced.

## Verification and remaining scope

Initial focused matrix, route boundary and Admin/Teacher dashboard checks: **12 passed / 233 assertions**. Pint, syntax and diff checks passed for this micro-task. No browser checks are performed. Synthetic role principals exercise unsupported values without weakening the approved database role CHECK. Real account mutations are tested only in owned isolated MySQL schemas. Existing preview restrictions, frontend freeze and backfill gate remain unchanged.
