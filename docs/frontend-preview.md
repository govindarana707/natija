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
- Shared layout and dashboard: pending subsequent micro-tasks.
