# B02.1 — Authentication Foundation and Staff Login

## Implemented scope

Laravel web/session authentication now handles GET/POST `/login` and POST `/logout`. The existing compact login card, NATIJA logo, school-name heading, password toggle and public result link are retained. The school name comes from `school_profile` (NATIJA fallback when the configured row is absent). No account is created by login. Registered usernames/email are trimmed and lowercased; only registered email is queried when `@` is present, otherwise only username. Teacher contact email is not a login alias. Password checking and optional hash upgrades use Laravel's configured provider/hasher, not custom cryptography.

Only Active Admin/Teacher accounts can sign in; Teacher requires an existing linked Teacher model. Unknown identifiers, incorrect passwords, disabled accounts and missing teacher links share the same invalid-credentials response. No public signup, student accounts, reset endpoints, provisioning or assignment authorization were added.

CSRF middleware remains enabled. Successful login regenerates the session ID and CSRF token; logout is POST-only, logs out the guard, invalidates session contents and regenerates the token. Session login captures `auth_version`; protected requests reject inactive/unsupported-role/stale-version sessions. A narrow extension of Laravel's existing database-session handler persists the captured epoch in the approved sessions column; guest rows retain NULL. It does not silently advance a revoked session to a new epoch.

Two bounded login rate limits apply to all attempts: five per normalized identifier/IP pair per minute and twenty per IP per minute. Identifier limiter keys use a standard SHA-256 digest to avoid raw identifiers in cache keys. These are reversible technical defaults, not academic policy. Laravel returns HTTP 429 and Retry-After on exhaustion; deploy a shared cache and trusted proxy configuration before multi-worker production use.

## Portal boundaries and first-login gate

All eighteen existing `/admin/*` and `/teacher/*` preview routes now require authentication, an Active/current-version session, completed first-password change and the matching role. This is the minimum login boundary, not B03 record/assignment authorization. Real login redirects directly to the matching existing dashboard. Those dashboards and downstream modules still contain synthetic fixtures and remain local/testing-only; production staff preview routes remain unavailable. Public mock result pages retain their local/testing restriction and do not require login.

Accounts with `must_change_password=1` are authenticated only into a restricted password-change-required screen and logout. They cannot enter staff dashboards or modules, including through an intended URL. Actual password changes are not implemented in B02.1; temporary-password accounts remain blocked until that separate workflow is approved/implemented. Existing Teacher profile password controls remain a clearly labeled, local/testing synthetic preview and do not clear this gate.

Temporary-password expiry/recovery timing is still unapproved. No expiry value, default credential, account conversion or password reset policy was invented. The existing-account backfill migration gate is unchanged; applying the approved schema and controlled provisioning/backfill require their own authorization. No development/production account or database data was modified during implementation; only disposable isolated MySQL tests write data.

## Verification

Final checks:

- `NATIJA_MYSQL_TESTS=1 php artisan test --compact tests/Feature/Auth`: **9 passed / 268 assertions**, including 8 isolated MySQL cases and the complete 18-route boundary case. Covers Admin username and Teacher registered-email success, normalization, generic failures, disabled/unlinked accounts, throttling, CSRF, session/CSRF rotation, live revocation, required-password gate, role denial and actual database-session epochs/old-row deletion.
- Existing top-level page regressions: **47 passed / 366 assertions**; existing Unit tests: **3 passed / 23 assertions**. Teacher profile recheck after narrowing read-only assertions to main content: **3 passed / 38 assertions**. These view tests retain all original module assertions while explicitly supplying a synthetic authenticated principal; logout forms outside the module are allowed.
- `node --test tests/Frontend/*.test.mjs`: **62 passed**. The historical pure mock-login state tests remain regression fixtures; the real form no longer imports or uses mock outcomes.
- `npm run build`: passed (Vite 7.3.8).
- `php vendor/bin/pint --test`, syntax for **31 changed/new PHP files**, JavaScript syntax, strict UTF-8 for **38 task files**, and `git diff --check`: passed. Full B01 database regression was not repeated; B01.5 remains its latest full-suite evidence.
- Read-only cleanup inventory: **zero owned test schemas remain**. No development/production migrations, seeds or account changes were performed.

Initial checks exposed the preview layout's reliance on fixture data, obsolete guest/read-only view assertions, and test-client cookie handling. These were corrected without bypassing middleware or weakening session deletion assertions. No browser or visual checks are performed. Tests use synthetic principals for read-only view regressions, and disposable owned loopback MySQL schemas for real authentication and database-session behavior; no middleware is disabled to make authentication tests pass. The CSRF case temporarily switches the isolated app to local environment to exercise Laravel's normally test-bypassed CSRF middleware.

## Remaining limitations

- Actual password change, provisioning, password reset/recovery, lifecycle/last-admin services and audit emission remain deferred. No existing accounts were modified outside synthetic tests.
- Production deployment requires reviewed migrations/backfill, authorized staff accounts, configured school profile, HTTPS/secure cookies, persistent shared sessions/cache, trusted proxies and operational checks. No deployment or manual login using a real account was performed.
- Fine-grained authorization, teacher assignments and real dashboard/academic integration remain later phases. Synthetic dashboard content is not production staff data.
- Password expiry/recovery timing and the other business-policy gates in [database completion](21-DATABASE-FOUNDATION-COMPLETION.md) remain open. No B02.2 or B03 implementation is authorized by this completion.
