# Official NATIJA branding

The owner supplied and approved the Nepali NATIJA logo for this integration.
The artwork is used as supplied; it has not been redrawn or recolored.

## Assets

- `public/images/branding/natija-logo.png`: untouched 1254 x 1254 original.
- `public/images/branding/natija-logo-compact.png`: full artwork cropped to
  915 x 924, starting at source coordinates (171, 167). Only the surrounding
  near-transparent margins are removed; Nepali lettering and tagline remain.
- `public/images/branding/natija-icon.png`: 256 x 256 transparent favicon,
  isolated from the illustration above the wordmark along the whitespace below
  the open book. The original emblem proportions and colors are retained.
- `public/favicon.ico`: the same emblem at 16, 32, 48 and 64 pixels.

These are static local assets. No image service or package is required at runtime.

## Shared components

Use `<x-branding.logo />` for the complete logo and `<x-branding.favicon />`
inside a layout's `<head>`. The logo component accepts standard HTML attributes
and classes, includes its intrinsic dimensions, and has the accessible name
`नतिजा (NATIJA)`. Set one display dimension and leave the other automatic.

The shared admin sidebar displays the full logo at 96 pixels wide, centered with
compact spacing and no additional text, background, shadow or divider. Below
992 pixels, the navigation header also displays the full logo at 42 pixels high.
The existing 56-pixel header, sidebar toggle and Bootstrap offcanvas behavior
remain in use. Favicon links are shared by the admin and welcome layouts.

There is no login view or authentication route in the existing project. The owner
explicitly deferred login integration; its future Blade view can reuse these
components. This change introduces no login preview, backend behavior, database
changes, migrations or dependencies.

## Verification

- The original asset matches the attachment byte for byte.
- Frontend production build: `npm run build`.
- Laravel tests: `php artisan test --do-not-cache-result` (SQLite in memory;
  no application database writes).
- Formatting: `vendor/bin/pint --test` and `git diff --check`. The project has
  no configured frontend formatter or frontend formatting script.
- Browser inspection: dashboard at 320, 390, 768, 1024 and 1440 pixels;
  classes and academic sessions at narrow mobile widths. Images loaded without
  stretching, with no page-level overflow. Desktop collapse/restore and mobile
  drawer open/close worked; no browser console errors were observed.

See `frontend-preview.md` for final test counts and project preview status.
Deployment is outside this task; GitHub publication of the branding commit is
authorized separately by the owner's request.
