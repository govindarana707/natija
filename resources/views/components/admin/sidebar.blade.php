<aside class="offcanvas-lg offcanvas-start admin-sidebar" tabindex="-1" id="admin-sidebar" aria-labelledby="navigation-title">
    <div class="brand">
        <a href="{{ route('admin.dashboard') }}" class="brand-link" id="navigation-title"><x-branding.logo /></a>
        <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#admin-sidebar" aria-label="Close navigation"></button>
    </div>
    <nav class="sidebar-navigation" aria-label="Administration">
        <x-admin.nav-item label="Dashboard" :href="route('admin.dashboard')" :active="request()->routeIs('admin.dashboard')" />
        <div class="navigation-section">
            <h2>Academic Management</h2>
            <x-admin.nav-item label="Students" :href="route('admin.students')" :active="request()->routeIs('admin.students')" />
            <x-admin.nav-item label="Teachers" menu="teachers-menu">
                <a href="{{ route('admin.teachers') }}" @if(request()->routeIs('admin.teachers')) aria-current="page" @endif>Teacher directory</a>
                <a href="{{ route('admin.assignments') }}" @if(request()->routeIs('admin.assignments*')) aria-current="page" @endif>Teacher Assignments</a>
            </x-admin.nav-item>
            <x-admin.nav-item label="Academic" menu="academic-menu">
                <a href="{{ route('admin.academic-sessions') }}" @if(request()->routeIs('admin.academic-sessions')) aria-current="page" @endif>Academic Sessions</a>
                <a href="{{ route('admin.classes') }}" @if(request()->routeIs('admin.classes')) aria-current="page" @endif>Classes &amp; Sections</a>
                <a href="{{ route('admin.subjects') }}" @if(request()->routeIs('admin.subjects')) aria-current="page" @endif>Subjects</a>
            </x-admin.nav-item>
        </div>
        <div class="navigation-section">
            <h2>Examination &amp; Results</h2>
            <x-admin.nav-item label="Examinations" :href="route('admin.examinations')" :active="request()->routeIs('admin.examinations*')" />
            <x-admin.nav-item label="Marks Entry" :href="route('admin.marks-entry')" :active="request()->routeIs('admin.marks-entry','marks.import.*')" />
            <x-admin.nav-item label="Results" menu="results-menu">
                <a href="{{ route('admin.results') }}" @if(request()->routeIs('admin.results')) aria-current="page" @endif>Result Processing</a>
                <a href="{{ route('admin.results', request()->routeIs('admin.results') ? request()->only(['exam_id', 'exam_class_id', 'section_label', 'result_generation']) : []) }}#merit">Merit List</a>
                <a href="{{ route('admin.results', request()->routeIs('admin.results') ? request()->only(['exam_id', 'exam_class_id', 'section_label', 'result_generation']) : []) }}#review">Verification &amp; Publication</a>
            </x-admin.nav-item>
            <x-admin.nav-item label="Reports" :href="route('admin.reports')" :active="request()->routeIs('admin.reports', 'admin.marksheets')" />
        </div>
        <div class="navigation-section settings-section"><x-admin.nav-item label="Settings" :href="route('admin.settings')" :active="request()->routeIs('admin.settings', 'admin.lookup-keys*')" /></div>
    </nav>
</aside>
