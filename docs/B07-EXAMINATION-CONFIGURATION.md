# B07 Examination configuration

Authority: original B07 roadmap (docs/17), D05/A07 (docs/19), integrity contracts (docs/20). This isolated batch preserves the parallel Teacher checkout.

## Type catalog

Admin-only database-backed search, counts, pagination, create and rename. Names use NFC, trim, collapsed whitespace and case-insensitive normalized uniqueness. Referenced and inactive types are read-only; deletion and unsupported type lifecycle changes are unavailable. The existing staff session, role, active-account and mandatory-password boundaries remain. Writes lock school/actor and audit atomically; audit failure rolls back changes. No schema changes, seeds or development data writes.

Verification: 3 focused isolated MySQL type and staff-route tests passed (254 assertions); Pint and diff checks passed. No browser checks.
