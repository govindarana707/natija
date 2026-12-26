# B02.2 — Account Provisioning and Password Lifecycle

## Authority and progress

B02.1 `9d02111` was verified on origin/main before work. The owner now approves 24-hour temporary credentials and the narrowly scoped UTC expiry amendment; no automatic existing-account backfill is authorized.

1. Schema amendment `0adb815`: 45 tables, 500 columns, 125 CHECKs. Four isolated MySQL tests / 265 assertions passed, including exact microsecond expiry boundary, fail-closed missing expiry, preservation/rollback and final inventory. No development/production migration ran.
2. Password lifecycle: implemented and tested as described below. Account provisioning/reset/status UI is the next micro-task; B02.2 is not yet complete.

## Password security and lifecycle

Permanent passwords require at least 12 characters, without composition rules. Spaces/passphrases are accepted without trimming. With the existing bcrypt driver, a 72-byte algorithm limit prevents silent truncation; no hasher configuration was changed. A new password must differ from the current password. Current-password verification is required for both first and normal changes.

Laravel's existing uncompromised verifier is extended only to fail closed on HTTP errors, connection failure or malformed range responses. It uses the [Pwned Passwords range API](https://haveibeenpwned.com/API/v3#SearchingPwnedPasswordsByRange) with response padding: only the five-character SHA-1 prefix is sent; full hash matching happens locally. SHA-1 is solely the provider's lookup protocol, never password storage. Common/compromised matches are rejected. No plaintext password is sent externally; no live password query was made during tests. An unavailable safety service prevents issuance/change rather than claiming a password was breached or silently accepting it. Network checks occur before database locks.

Expiry is exactly 24 hours after temporary issuance/reset. Temporary passwords with NULL expiry or expiry <= current UTC time fail login and live-session checks. Permanent passwords have NULL expiry and no automatic expiry. The first-login gate now contains a real server-validated change form; the Teacher profile and Admin account-settings control reuse the same form. Official teacher profile details remain read-only synthetic fixtures.

Password changes lock the account, recheck live status/role/session epoch/expiry/current hash, update the Laravel hash, clear temporary expiry and mandatory flag, timestamp the change, increment auth_version and rotate remember credentials. All stored user sessions are deleted in the transaction with an allowlisted append-only audit event. The current session is securely regenerated into the new epoch. No audit includes password values, hashes, tokens or unnecessary identity data. No password history or permanent expiry was introduced.

## Verification so far

- Password safety/lifecycle: 6 passed / 91 assertions on focused recheck; covers common password rejection, prefix-only padded requests, offline/malformed failure, current-password checks, first change, expiry/login/session boundaries, session deletion and audit confidentiality.
- Existing B02.1 login cases and Teacher profile rendering also passed in the integration run. Fixture defaults and HTTP fake state were corrected after initial failures; missing session epochs now explicitly fail closed.
- No browser/visual checks, account mutations outside isolated tests, default credentials, dependencies or backfill.

## Pending work and limitations

Provisioning, admin reset, transaction-safe last-admin protection and final focused integration checks are pending the next micro-task. Existing production deployment/backfill/initial authorized administrator prerequisites remain; no default account is created to bypass them. Historical B02.1 no-password-change/expiry-pending statements are superseded by this approved increment.
