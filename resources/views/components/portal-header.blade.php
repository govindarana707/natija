@props(['backToResults' => false])
<header class="portal-public-header portal-home">
    <div class="portal-header portal-header-inner">
        <a class="portal-brand" href="{{ route('preview.home') }}"><x-branding.logo /><span>NATIJA</span></a>
        <a class="btn btn-sm btn-outline-primary" href="{{ route($backToResults ? 'preview.results' : 'preview.login') }}">{{ $backToResults ? 'Back to Results' : 'Staff Login' }}</a>
    </div>
</header>
