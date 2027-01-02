<aside class="offcanvas-lg offcanvas-start admin-sidebar" tabindex="-1" id="admin-sidebar" aria-labelledby="navigation-title">
    <div class="brand"><a href="{{ route('teacher.dashboard') }}" class="brand-link" id="navigation-title"><x-branding.logo /></a><button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#admin-sidebar" aria-label="Close navigation"></button></div>
    <nav class="sidebar-navigation" aria-label="Teacher">
        <x-admin.nav-item label="Dashboard" :href="route('teacher.dashboard')" :active="request()->routeIs('teacher.dashboard')" />
        <x-admin.nav-item label="My Classes & Subjects" :href="route('teacher.classes')" :active="request()->routeIs('teacher.classes','teacher.roster','teacher.class-results*')" />
        <x-admin.nav-item label="Marks Entry" :href="route('teacher.marks-entry')" :active="request()->routeIs('teacher.marks-entry','marks.import.*')" />
        <x-admin.nav-item label="Submitted Marks" :href="route('teacher.submitted-marks')" :active="request()->routeIs('teacher.submitted-marks')" />
        <x-admin.nav-item label="My Profile" :href="route('teacher.profile')" :active="request()->routeIs('teacher.profile')" />
        <form method="POST" action="{{ route('staff.logout') }}">@csrf<button class="nav-item-button" type="submit">Logout</button></form>
    </nav>
</aside>
