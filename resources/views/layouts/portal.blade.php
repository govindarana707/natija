<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light">
    <title>@yield('title') — NATIJA Preview</title>
    <x-branding.favicon />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="@yield('portal-body-class')">
    <a href="#portal-content" class="skip-link btn btn-primary">Skip to content</a>
    @yield('portal-full-width-header')
    <div class="portal-shell @yield('portal-class')">
        @section('portal-header')
        <header class="portal-header"><a class="portal-brand" href="{{ route('preview.home') }}"><x-branding.logo /><span>{{ $preview['school'] ?? $schoolName ?? 'NATIJA' }}</span></a><nav aria-label="Portal navigation"><a href="{{ route('preview.login') }}">Staff login</a><a href="{{ route('preview.results') }}">Student results</a>@yield('portal-nav')</nav></header>
        @show
        <main id="portal-content" tabindex="-1">@yield('content')</main>
        <footer class="portal-footer">@yield('portal-footer', 'Local/testing frontend preview only. Use made-up data. No authentication, official results, or access permissions are provided.')</footer>
    </div>
</body>
</html>
