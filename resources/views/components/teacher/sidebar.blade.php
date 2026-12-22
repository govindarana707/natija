<aside class="offcanvas-lg offcanvas-start admin-sidebar" tabindex="-1" id="admin-sidebar" aria-labelledby="navigation-title">
    <div class="brand"><a href="{{ route('teacher.dashboard') }}" class="brand-link" id="navigation-title"><x-branding.logo /></a><button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#admin-sidebar" aria-label="Close navigation"></button></div>
    <nav class="sidebar-navigation" aria-label="Teacher">
        <x-admin.nav-item label="Dashboard" :href="route('teacher.dashboard')" :active="true" />
        @foreach (['My Classes & Subjects', 'Marks Entry', 'Submitted Marks', 'My Profile'] as $label)
        <x-admin.nav-item :label="$label" />
        @endforeach
        <x-admin.nav-item label="Logout" :href="route('preview.login')" />
    </nav>
</aside>
