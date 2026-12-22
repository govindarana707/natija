<aside class="offcanvas-lg offcanvas-start admin-sidebar" tabindex="-1" id="admin-sidebar" aria-labelledby="navigation-title">
    <div class="brand"><a href="{{ route('teacher.dashboard') }}" class="brand-link" id="navigation-title"><x-branding.logo /></a><button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#admin-sidebar" aria-label="Close navigation"></button></div>
    <nav class="sidebar-navigation" aria-label="Teacher">
        <x-admin.nav-item label="Dashboard" :href="route('teacher.dashboard')" :active="request()->routeIs('teacher.dashboard')" />
        <x-admin.nav-item label="My Classes & Subjects" :href="route('teacher.classes')" :active="request()->routeIs('teacher.classes')" />
        <x-admin.nav-item label="Marks Entry" :href="route('teacher.marks-entry')" :active="request()->routeIs('teacher.marks-entry')" />
        @foreach (['Submitted Marks', 'My Profile'] as $label)
        <x-admin.nav-item :label="$label" />
        @endforeach
        <x-admin.nav-item label="Logout" :href="route('preview.login')" />
    </nav>
</aside>
