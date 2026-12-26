@extends('layouts.admin')
@section('title', 'My Profile')
@section('preview-note', 'Teacher profile information is a read-only synthetic preview. Password changes affect the signed-in account.')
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
        <p class="small text-secondary">This form changes the signed-in account password. Official profile information above remains a synthetic preview.</p>
        <x-staff.password-form />
    </x-admin.panel>
    <noscript><p>Enable JavaScript to display synthetic profile information. Password changes use server-side validation.</p></noscript>
</div>
@endsection
