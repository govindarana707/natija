@extends('layouts.portal')
@section('title', 'Staff Login')
@section('portal-body-class', 'portal-login-page')
@section('portal-header', '')
@section('portal-full-width-header')<x-portal-header :back-to-results="true" />@endsection
@section('portal-footer')Powered by <strong>NATIJA</strong>@endsection
@section('content')
<section class="portal-form portal-login-card" aria-labelledby="login-heading" data-login-preview>
    <h1 id="login-heading">Staff Login</h1><p class="small text-secondary">{{ $preview['school'] }}</p>
    <form data-login-form autocomplete="off" novalidate>
        <div class="mb-3"><label class="form-label" for="login-identifier">Username or email</label><input id="login-identifier" class="form-control form-control-sm" type="text" maxlength="100" required autocomplete="off" aria-describedby="login-identifier-error"><p class="small text-danger mt-1 mb-0" id="login-identifier-error"></p></div>
        <div class="mb-3"><label class="form-label" for="login-password">Password</label><div class="input-group input-group-sm"><input id="login-password" class="form-control" type="password" required autocomplete="off" aria-describedby="login-password-error"><button type="button" class="btn btn-outline-secondary" data-toggle-password aria-controls="login-password" aria-pressed="false">Show</button></div><p class="small text-danger mt-1 mb-0" id="login-password-error"></p></div>

        <p class="small" role="status" aria-live="polite" data-login-feedback></p>
        <button type="submit" class="btn btn-primary w-100">Login</button>
        <a class="btn btn-outline-primary w-100 mt-2" href="{{ route('teacher.dashboard') }}" data-teacher-preview-link hidden>Open Teacher Dashboard Preview</a>
        <a class="btn btn-outline-primary w-100 mt-2" href="{{ route('admin.dashboard') }}" data-admin-preview-link hidden>Open Admin Dashboard Preview</a>
    </form>
    <p class="small text-secondary mt-3 mb-0">Mock authentication preview for administrators and teachers. No access is granted. Use made-up values only.</p>
    @if (app()->environment(['local', 'testing']))
    <details class="small mt-3"><summary>Mock preview options</summary>
        <div class="mb-3"><label class="form-label" for="login-outcome">Preview outcome (no access granted)</label><select id="login-outcome" class="form-select form-select-sm"><option value="invalid">Invalid credentials</option><option value="admin">Administrator success preview</option><option value="teacher">Teacher success preview</option><option value="unavailable">Account unavailable preview</option></select></div>
    <p class="small text-secondary mt-3 mb-0">Passwords are cleared after each attempt. Nothing is submitted, compared to stored passwords, or saved. No login session is established.</p>
    </details>
    @endif
    <noscript><p class="small mt-2">Enable JavaScript for this nonfunctional login preview.</p></noscript>
</section>
@endsection
