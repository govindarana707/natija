@props(['school', 'year', 'role' => 'Administrator', 'dashboard' => null, 'identity' => null])
<header class="admin-header">
    <button class="header-icon-button" type="button" data-sidebar-toggle aria-label="Toggle navigation" aria-controls="admin-sidebar" aria-expanded="true"><x-icon name="menu" /></button>
    <a href="{{ ($dashboard ?? route('admin.dashboard')) }}" class="brand-link mobile-brand"><x-branding.logo /></a>
    <span class="school-name">{{ $school }}</span>
    <div class="header-tools">
        <div class="academic-year">
            <label for="academic-year" class="year-label">Academic Year:</label>
            <select id="academic-year" class="form-select" aria-label="Academic year"><option value="{{ $year }}">{{ $year }}</option></select>
        </div>
        <div class="dropdown">
            <button class="account-button" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ $role }} account">
                <span class="account-label">{{ $identity ?? $role }}</span><x-icon name="chevron" />
            </button>
            <div class="dropdown-menu dropdown-menu-end">
                <span class="dropdown-header">{{ $role }} · Staff account</span>
                @if ($role === 'Teacher')
                <a class="dropdown-item" href="{{ route('teacher.profile') }}">Account settings</a>
                @else
                <a class="dropdown-item" href="{{ route('staff.password.edit') }}">Account settings</a>
                <a class="dropdown-item" href="{{ route('staff.accounts') }}">Staff accounts</a>
                @endif
                <form method="POST" action="{{ route('staff.logout') }}">@csrf<button class="dropdown-item" type="submit">Logout</button></form>
            </div>
        </div>
    </div>
</header>
