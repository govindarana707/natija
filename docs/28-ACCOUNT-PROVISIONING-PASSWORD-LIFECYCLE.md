# B02.2 — Account Provisioning and Password Lifecycle

## Authority and progress

B02.1 `9d02111` was verified on origin/main before work. The owner now approves 24-hour temporary credentials and the narrowly scoped UTC expiry amendment; no automatic existing-account backfill is authorized.

1. Schema amendment `0adb815`: 45 tables, 500 columns, 125 CHECKs. Four isolated MySQL tests / 265 assertions passed, including exact microsecond expiry boundary, fail-closed missing expiry, preservation/rollback and final inventory. No development/production migration ran.
2. Password lifecycle `acb0189`: implemented and pushed separately after focused checks.
3. Account provisioning/reset/status UI: completed in this final micro-task. B02.2 implementation is complete; production deployment is not performed.

## Password security and lifecycle

Permanent passwords require at least 12 characters, without composition rules. Spaces/passphrases are accepted without trimming. With the existing bcrypt driver, a 72-byte algorithm limit prevents silent truncation; no hasher configuration was changed. A new password must differ from the current password. Current-password verification is required for both first and normal changes.

Laravel's existing uncompromised verifier is extended only to fail closed on HTTP errors, connection failure or malformed range responses. It uses the [Pwned Passwords range API](https://haveibeenpwned.com/API/v3#SearchingPwnedPasswordsByRange) with response padding: only the five-character SHA-1 prefix is sent; full hash matching happens locally. SHA-1 is solely the provider's lookup protocol, never password storage. Common/compromised matches are rejected. No plaintext password is sent externally; no live password query was made during tests. An unavailable safety service prevents issuance/change rather than claiming a password was breached or silently accepting it. Network checks occur before database locks.

Expiry is exactly 24 hours after temporary issuance/reset. Temporary passwords with NULL expiry or expiry <= current UTC time fail login and live-session checks. Permanent passwords have NULL expiry and no automatic expiry. The first-login gate now contains a real server-validated change form; the Teacher profile and Admin account-settings control reuse the same form. Official teacher profile details remain read-only synthetic fixtures.

Password changes lock the account, recheck live status/role/session epoch/expiry/current hash, update the Laravel hash, clear temporary expiry and mandatory flag, timestamp the change, increment auth_version and rotate remember credentials. All stored user sessions are deleted in the transaction with an allowlisted append-only audit event. The current session is securely regenerated into the new epoch. No audit includes password values, hashes, tokens or unnecessary identity data. No password history or permanent expiry was introduced.

## Password micro-task evidence

- Password safety/lifecycle: 6 passed / 91 assertions on focused recheck; covers common password rejection, prefix-only padded requests, offline/malformed failure, current-password checks, first change, expiry/login/session boundaries, session deletion and audit confidentiality.
- Existing B02.1 login cases and Teacher profile rendering also passed in the integration run. Fixture defaults and HTTP fake state were corrected after initial failures; missing session epochs now explicitly fail closed.
- No browser/visual checks, account mutations outside isolated tests, default credentials, dependencies or backfill.

## Provisioning, reset and status integrity

Admin-only `/staff/accounts` provides a compact paginated listing/search, account creation, temporary reset and Active/Disabled controls. The existing Admin account menu links to it; Teacher navigation remains unchanged. Server middleware and in-transaction checks enforce Active Admin role, current auth_version and a completed first password change. No role replacement, public registration, student account, first-admin seed, teacher identity creation or default credential is introduced.

Usernames normalize to lowercase but reject spaces/controls/@ (including outer spaces); registered email normalizes to lowercase with blank converted to NULL. Separate database UQs remain authoritative. Teacher creation links exactly one existing unlinked profile and reuses its official name; contact email is not silently registered as login email. Creation does not duplicate Teacher credentials or profile records.

Generated temporary passwords use Laravel's secure random generator, are hashed before persistence and expire after 24 hours. The authorized issuing Admin receives an immediate no-store HTML response, never a password in a URL/session/flash/database/audit. The one-use credential object refuses native serialization, redacts debug output and consumes its password on display. No credential retrieval endpoint exists; repeated reset issues a different credential and invalidates the old one. Administrators must deliver credentials privately. Existing-account credentials are not rewritten automatically.

Account operations require the configured school singleton and acquire it first, then all relevant User rows in ascending ID order, then the selected Teacher if needed and append-only audit. This serializes provisioning/reset/status decisions. Last Active Admin disable is rejected atomically; status changes do not replace roles. Reset preserves Disabled status. Password/reset/status changes increment auth_version, rotate remember credentials and delete prior sessions in the transaction with audit. Self-reset and permitted self-disable terminate the current session securely. Enabling a Teacher requires its profile relationship. Current protected pages and credential responses use no-store headers.

The last-admin rule uses the approved Active account status. It does not invent a separate definition of credential availability or a public recovery bypass. Missing school configuration fails closed instead of inventing a school or staff account.

## Final verification

- Combined focused authentication run: **24 passed / 525 assertions**, including real database-session password rotation and the two-process MySQL race. Added self-reset/disabled-reset and first-login account-management checks: **2 passed / 44 assertions** (one new unique case). Final malformed-role/status checks: **2 passed / 40 assertions**; final permitted-self-disable/current-session check: **1 passed / 26 assertions**. Normalized-identifier/malformed-email recheck: **1 passed / 17 assertions**. All **25 unique authentication cases** pass across these focused runs.
- Initial provisioning subset: **8 passed / 138 assertions**; separate two-process concurrency case: **1 passed / 14 assertions**. The losing concurrent Admin cannot disable the survivor; exactly one Active Admin and one audit operation remain.
- Existing non-database Laravel/view/Unit regressions: **50 passed / 390 assertions**. Node frontend suite: **62 passed**. Production Vite build passed.
- Pint, task PHP/JavaScript syntax, UTF-8 and whitespace/diff checks passed. Schema/inventory evidence is recorded above; no unrelated full database regression was repeated.
- Read-only cleanup inventory confirms **zero owned test schemas** remain. No development/production account mutations or migrations, browser checks, screenshots, dependencies or deployment occurred. Unrelated README/planning files and the frontend freeze were preserved.

## Limitations and deployment gates

- Live breach-service connectivity was not exercised with credentials; all tests fake outbound responses and prohibit stray requests. Runtime issuance/change requires successful external range verification and fails closed on outage. Production HTTPS, secure cookies, least-privilege database/session/cache access and redaction/no response-body capture in proxy/APM tooling require deployment review.
- Existing deployment/backfill and the first authorized administrator require their separate approved plan. No automatic expiry backfill, default admin, secret recovery endpoint or emergency bypass was added. Temporary accounts without expiry require an authorized reset; if no usable administrator exists, stop for separately authorized recovery.
- Dashboard/academic/student-result fixtures remain local/testing-only previews. Real account/password routes are authenticated; assignment/record authorization and academic backend integration remain later phases. Teacher official profile information remains a labeled synthetic preview while its password form acts only on the explicitly displayed signed-in account.
- With the retained bcrypt hasher, passwords are limited to 72 bytes to prevent silent truncation. There are no composition rules, permanent expiry or password-history storage. No hashing driver was silently changed.
- Historical B02.1 expiry/password-change-pending statements are superseded by this owner-approved increment. Stop after B02.2.
