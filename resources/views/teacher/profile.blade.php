@extends('layouts.admin')
@section('title', 'My Profile')
@section('preview-note', 'Teacher frontend preview / Official profile information is read-only. No authentication, credentials storage, database writes or actual password changes.')
@section('sidebar')<x-teacher.sidebar />@endsection
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" role="Teacher" :dashboard="route('teacher.dashboard')" />@endsection
@section('content')
<div data-teacher-profile data-session="{{ $preview['year'] }}">
    <div class="dashboard-heading"><div><h1 class="page-title">My Profile</h1><p class="page-subtitle">Read-only teacher information / Synthetic preview</p></div></div>
    <div class="row g-3 mb-3">
        @foreach (['personal' => ['title' => 'Personal information', 'fields' => ['name' => 'Name', 'contact' => 'Contact', 'email' => 'Email']], 'professional' => ['title' => 'Professional information', 'fields' => ['id' => 'Teacher ID', 'status' => 'Status', 'session' => 'Academic session', 'teaching' => 'Assignments']], 'account' => ['title' => 'Account details', 'fields' => ['role' => 'Role', 'email' => 'Email', 'access' => 'Account access']]] as $group => $section)
        <div class="col-lg-4"><x-admin.panel :title="$section['title']" :heading-id="'profile-'.$group">
            <dl class="row small mb-0">
                @foreach ($section['fields'] as $key => $label)<dt class="col-sm-4 fw-semibold">{{ $label }}</dt><dd class="col-sm-8 text-break" data-profile="{{ $group }}.{{ $key }}">—</dd>@endforeach
            </dl>
        </x-admin.panel></div>
        @endforeach
    </div>
    <x-admin.panel title="Change Password" heading-id="change-password-heading">
        <p class="small text-secondary">Simulation only. Use made-up passwords. The current password is not verified, no credentials are stored, and no password is changed. All password fields clear after each attempt, Cancel or page exit.</p>
        <form data-password-form novalidate autocomplete="off">
            <div class="row g-3">
                @foreach (['current' => 'Current password', 'new' => 'New password', 'confirm' => 'Confirm password'] as $key => $label)
                <div class="col-md-4"><label class="form-label" for="profile-password-{{ $key }}">{{ $label }}</label><div class="input-group input-group-sm"><input type="password" class="form-control" id="profile-password-{{ $key }}" required autocomplete="off" aria-describedby="profile-password-{{ $key }}-error"><button type="button" class="btn btn-outline-secondary" data-password-toggle="{{ $key }}" aria-controls="profile-password-{{ $key }}" aria-label="Toggle {{ strtolower($label) }} visibility" aria-pressed="false">Show</button></div><p class="small text-danger mt-1 mb-0" id="profile-password-{{ $key }}-error"></p></div>
                @endforeach
            </div>
            <p class="small mt-2" role="status" aria-live="polite" data-password-feedback></p>
            <div class="d-flex gap-2"><button type="submit" class="btn btn-sm btn-primary">Change Password (Preview)</button><button type="button" class="btn btn-sm btn-outline-secondary" data-cancel-password>Cancel</button></div>
        </form>
    </x-admin.panel>
    <noscript><p>Enable JavaScript to display synthetic profile information and simulate password validation. No password is submitted.</p></noscript>
</div>
@endsection
