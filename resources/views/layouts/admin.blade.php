<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light">
    <title>@yield('title', 'Dashboard') — NATIJA</title>
    <x-branding.favicon />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a href="#main-content" class="skip-link btn btn-primary">Skip to content</a>
    @section('sidebar')<x-admin.sidebar />@show
    <div class="admin-frame">
        @section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" />@show
        <main id="main-content" class="admin-content" tabindex="-1">@yield('content')</main>
        <footer class="preview-footer">@yield('preview-note', 'Frontend preview · Sample data')</footer>
    </div>
    @unless($hidePreviewNotice ?? false)
    <div class="modal fade" id="preview-notice" tabindex="-1" aria-labelledby="preview-notice-title" aria-describedby="preview-notice-description" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
            <div class="modal-header"><h2 class="modal-title fs-5" id="preview-notice-title">Frontend preview</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body" id="preview-notice-description">This screen is a frontend preview. Management tools will be connected in a later phase. No records have been changed.</div>
            <div class="modal-footer"><button type="button" class="btn btn-primary" data-bs-dismiss="modal">Understood</button></div>
        </div></div>
    </div>
    @endunless
</body>
</html>
