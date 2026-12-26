@extends('layouts.admin')
@section('title', 'Staff Accounts')
@section('preview-note', 'Staff account administration. Temporary credentials are displayed once and expire after 24 hours.')
@section('content')
<div class="dashboard-heading"><div><h1 class="page-title">Staff Accounts</h1><p class="page-subtitle">Administrator-controlled staff access. Students do not need accounts.</p></div></div>
@if(session('status'))<p class="small" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="alert alert-danger small" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<x-admin.panel title="Staff accounts" heading-id="staff-accounts-heading">
    <form class="d-flex gap-2 mb-3" method="GET"><label class="visually-hidden" for="account-search">Search staff accounts</label><input id="account-search" name="search" class="form-control form-control-sm" value="{{ request('search') }}" placeholder="Search name or username" maxlength="100"><button class="btn btn-sm btn-outline-primary">Search</button></form>
    <div class="table-responsive"><table class="table table-sm align-middle"><thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead><tbody>
    @forelse($accounts as $account)<tr><td>{{ $account->name }}</td><td>{{ $account->username }}</td><td>{{ $account->email ?? '—' }}</td><td>{{ $account->role }}</td><td>{{ $account->status }}</td><td><div class="d-flex gap-2 flex-wrap">
        <form method="POST" action="{{ route('staff.accounts.reset', $account->id) }}">@csrf<button class="btn btn-sm btn-outline-primary" type="submit" data-staff-confirm="Reset this account to a new 24-hour temporary password and revoke its sessions?">Reset password</button></form>
        <form method="POST" action="{{ route('staff.accounts.status', $account->id) }}">@csrf<input type="hidden" name="status" value="{{ $account->status === 'Active' ? 'Disabled' : 'Active' }}"><button class="btn btn-sm btn-outline-secondary" type="submit" data-staff-confirm="Change this account status and revoke its sessions?">{{ $account->status === 'Active' ? 'Disable' : 'Activate' }}</button></form>
    </div></td></tr>@empty<tr><td colspan="6" class="text-secondary">No staff accounts match this search.</td></tr>@endforelse
    </tbody></table></div>{{ $accounts->links() }}
</x-admin.panel>
<x-admin.panel title="Add staff account" heading-id="add-staff-account-heading" class="mt-3">
    <form method="POST" action="{{ route('staff.accounts.store') }}">@csrf<div class="row g-3">
        <div class="col-md-4"><label class="form-label" for="staff-role">Role</label><select class="form-select form-select-sm" id="staff-role" name="role"><option value="Admin" @selected(old('role') === 'Admin')>Admin</option><option value="Teacher" @selected(old('role') === 'Teacher')>Teacher</option></select></div>
        <div class="col-md-4"><label class="form-label" for="staff-name">Admin display name</label><input class="form-control form-control-sm" id="staff-name" name="name" maxlength="255" value="{{ old('name') }}"></div>
        <div class="col-md-4"><label class="form-label" for="staff-teacher">Teacher profile ID</label><input class="form-control form-control-sm" id="staff-teacher" name="teacher_id" type="number" min="1" value="{{ old('teacher_id') }}"><p class="small text-secondary">Teacher accounts require an existing unlinked database profile; its name is reused.</p></div>
        <div class="col-md-6"><label class="form-label" for="staff-username">Username</label><input class="form-control form-control-sm" id="staff-username" name="username" required maxlength="50" value="{{ old('username') }}"><p class="small text-secondary">3–50 ASCII characters, without spaces or @.</p></div>
        <div class="col-md-6"><label class="form-label" for="staff-email">Registered login email (optional)</label><input class="form-control form-control-sm" id="staff-email" name="email" type="email" maxlength="254" value="{{ old('email') }}"></div>
    </div><button class="btn btn-sm btn-primary" type="submit">Create account</button></form>
</x-admin.panel>
@endsection
