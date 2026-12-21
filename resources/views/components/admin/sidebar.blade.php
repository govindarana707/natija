<aside class="offcanvas-lg offcanvas-start admin-sidebar" tabindex="-1" id="admin-sidebar" aria-labelledby="navigation-title">
    <div class="brand">
        <a href="{{ route('admin.dashboard') }}" class="brand-wordmark"><span id="navigation-title">NATIJA</span></a>
        <p>School Examination &amp;<br>Result Management</p>
        <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#admin-sidebar" aria-label="Close navigation"></button>
    </div>
    <nav class="sidebar-navigation" aria-label="Administration">
        <x-admin.nav-item label="Dashboard" :href="route('admin.dashboard')" :active="true" />
        <div class="navigation-section">
            <h2>Academic Management</h2>
            <x-admin.nav-item label="Students" />
            <x-admin.nav-item label="Teachers" menu="teachers-menu">
                <button type="button" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="Teacher directory">Teacher directory</button>
                <button type="button" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="Teacher assignments">Assignments</button>
            </x-admin.nav-item>
            <x-admin.nav-item label="Academic" menu="academic-menu">
                <button type="button" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="Academic years">Academic years</button>
                <button type="button" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="Classes and sections">Classes &amp; sections</button>
                <button type="button" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="Subjects">Subjects</button>
            </x-admin.nav-item>
        </div>
        <div class="navigation-section">
            <h2>Examination &amp; Results</h2>
            <x-admin.nav-item label="Examinations" />
            <x-admin.nav-item label="Marks Entry" />
            <x-admin.nav-item label="Results" menu="results-menu">
                <button type="button" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="Generate results">Generate results</button>
                <button type="button" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="Verify results">Verify results</button>
                <button type="button" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="Published results">Published results</button>
            </x-admin.nav-item>
            <x-admin.nav-item label="Reports" />
        </div>
        <div class="navigation-section settings-section"><x-admin.nav-item label="Settings" /></div>
    </nav>
</aside>
