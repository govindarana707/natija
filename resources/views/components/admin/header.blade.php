@props(['school', 'year'])
<header class="admin-header">
    <button class="header-icon-button" type="button" data-sidebar-toggle aria-label="Toggle navigation" aria-controls="admin-sidebar" aria-expanded="true"><x-icon name="menu" /></button>
    <span class="school-name">{{ $school }}</span>
    <div class="header-tools">
        <div class="academic-year">
            <x-icon name="calendar" />
            <label for="academic-year" class="year-label">Academic Year:</label>
            <select id="academic-year" class="form-select" aria-label="Academic year"><option value="{{ $year }}">{{ $year }}</option></select>
        </div>
        <div class="dropdown notification-menu">
            <button class="header-icon-button" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifications"><x-icon name="bell" /></button>
            <div class="dropdown-menu dropdown-menu-end p-3"><strong>Notifications</strong><p class="small text-secondary mb-0 mt-2">This preview contains sample examination activity.</p></div>
        </div>
        <div class="dropdown">
            <button class="account-button" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Administrator account">
                <span class="account-avatar" aria-hidden="true">A</span><span class="account-label">Administrator</span><x-icon name="chevron" />
            </button>
            <div class="dropdown-menu dropdown-menu-end">
                <span class="dropdown-header">Administrator · Preview account</span>
                <button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#preview-notice" data-preview-title="Account settings">Account settings</button>
            </div>
        </div>
    </div>
</header>
