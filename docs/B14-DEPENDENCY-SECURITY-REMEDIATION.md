# Dependency security remediation

The original Composer audit reported 29 advisories across nine production-transitive packages (8 high, 16 medium, 5 low). None was a direct root dependency or dev-only dependency. Minimal same-major updates preserve PHP 8.3, Laravel 12, PhpSpreadsheet 5.14 and Laravel-DomPDF 3.1 compatibility; composer.json is unchanged.

| Package | Previous → selected | Original severity counts H/M/L |
|---|---|---|
| guzzlehttp/guzzle | 7.18.0 → 7.19.1 | 1/0/0 |
| league/commonmark | 2.10.12 → 2.12.0 | 0/1/0 |
| nesbot/carbon | 3.15.2 → 3.17.0 | 0/1/1 |
| symfony/error-handler | 7.4.26 → 7.4.27 | 0/1/0 |
| symfony/http-foundation | 7.4.26 → 7.4.27 | 3/4/1 |
| symfony/http-kernel | 7.4.26 → 7.4.27 | 1/5/0 |
| symfony/mailer | 7.4.26 → 7.4.27 | 0/1/1 |
| symfony/mime | 7.4.26 → 7.4.27 | 3/1/1 |
| symfony/routing | 7.4.26 → 7.4.27 | 0/2/1 |

Guzzle requires guzzlehttp/psr7 2.13.8 (previously 2.13.7); this necessary tenth update was included. No package added/removed, no major upgrades, advisory suppression or security bypass. CommonMark initially selected 2.11.1; a fresh live audit then reported GHSA-5gh6-chcf-gvwv (medium, Embed-extension DoS, >=2.3.0,<2.12.0), so selection advanced to the minimal fixed 2.12.0. This additional advisory is outside the original 29 counts.

Exposure review: HTTP parsing/routing/error handling and Carbon dates are runtime surfaces; Guzzle supports password breach-prefix validation. No application Mail/Mailable, Markdown/Embed, Symfony HttpCache, SodiumMarshaller or Symfony PDO session-handler use was found in the relevant app/bootstrap/config search. Those specialized paths remain shipped dependencies and were patched regardless; absence of a call site is not a security exemption. PHP/Laravel/XLSX/PDF major versions remain unchanged.

Verification actually executed:

- Focused isolated MySQL/authentication/PDF/XLSX/public lookup/exact-result regression: 26 passed, 1,108 assertions. Files: StaffAuthenticationTest, StaffDatabaseSessionTest, StaffPasswordSafetyTest, StaffRouteBoundaryTest, StudentPortalTest, MarksWorkbookTest, MarksheetPdfTest, SecureResultLookupTest, ExactResultsTest.
- A stale authentication test expected the real public result page to work with foundation-only schema. Anonymous positive HTTP coverage now resides in the existing StudentPortalTest with its required examination schema; credential/guest/CSRF checks remain intact. No assertion weakened.
- After the final CommonMark-only update, direct converter smoke check passed. No application Markdown/Embed integration exists; the 26-case suite was not unnecessarily repeated.
- composer audit --locked: zero advisories; composer validate --strict --no-check-publish passed; production platform requirements passed on PHP 8.3.30.
- Affected test syntax, Pint and diff checks passed after formatting.

No full regression, browser checks, schema changes, development/production data writes or deployment. Package installation used --no-scripts. The separate lifecycle schema proposal remains design-only; lookup-key/identity maintenance work is not claimed complete by this security record.
