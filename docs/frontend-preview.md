# Admin frontend preview

Owner-approved scope: implement the supplied dashboard reference using Blade,
Bootstrap 5, synthetic data, and local interactions. No domain backend or migrations.
Existing planning drafts remain subject to their recorded approval gates.

- Toolchain verified: PHP 8.3.30, Laravel 12.77.0, Composer 2.9.4, Node 24.18.0, npm 11.16.0.
- Foundation: Bootstrap 5.3.9 replaces the starter Tailwind integration; Vite builds
  local assets. Design tokens live in `resources/css/tokens.css`.
- Setup: `npm ci`, `npm run build`; tests: `php artisan test --do-not-cache-result`.
- Local database remains unconfigured. File sessions allow frontend preview without
  changing database configuration; `.env` remains ignored.
- Shared layout: reusable sidebar, header, SVG icons and navigation items; Bootstrap
  collapse, offcanvas and dropdown controls. Unimplemented destinations explain their
  preview status without modifying records.
- Preview: `/admin/dashboard`, available only in local/testing environments.
- Shared layout validation: Vite build, Pint and 4 tests (9 assertions) passed;
  all three collapsible menus, preview modal and 390px mobile drawer checked in browser.
- Dashboard: reference-based statistics strip, examination progress/status table,
  pending work and activity timeline. One synthetic fixture supplies all panels and
  notifications. Second Terminal has 7/9 subjects entered; First Terminal is complete
  and awaits verification; Final Examination is published. These labels describe mock
  presentation states, not approved backend transition rules.
- Dashboard validation: Vite build, Pint and 6 tests (33 assertions) passed. Browser
  checks covered desktop (1440px), mobile (390px/320px), tablet overflow (1024px),
  navigation, notifications and preview action dialogs. No database or domain writes.
