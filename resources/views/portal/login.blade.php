@extends('layouts.portal')
@section('title', 'Staff Login')
@section('portal-body-class', 'portal-login-page')
@section('portal-header', '')
@section('portal-full-width-header')<x-portal-header :back-to-results="true" />@endsection
@section('portal-footer')Powered by <strong>NATIJA</strong>@endsection
@section('content')
<section class="portal-form portal-login-card" aria-labelledby="login-heading" data-staff-login>
    <h1 id="login-heading">Staff Login</h1><p class="small text-secondary">{{ $schoolName }}</p>
    <form method="POST" action="{{ route('staff.login') }}">
        @csrf
        <div class="mb-3"><label class="form-label" for="login-identifier">Username or email</label><input id="login-identifier" name="identifier" class="form-control form-control-sm @error('identifier') is-invalid @enderror" type="text" maxlength="254" required autocomplete="username" value="{{ old('identifier') }}" aria-describedby="login-identifier-error" @error('identifier') aria-invalid="true" @enderror><p class="small text-danger mt-1 mb-0" id="login-identifier-error">@error('identifier'){{ $message }}@enderror</p></div>
        <div class="mb-3"><label class="form-label" for="login-password">Password</label><div class="input-group input-group-sm"><input id="login-password" name="password" class="form-control @error('password') is-invalid @enderror" type="password" required maxlength="1024" autocomplete="current-password" aria-describedby="login-password-error" @error('password') aria-invalid="true" @enderror><button type="button" class="btn btn-outline-secondary" data-toggle-password aria-controls="login-password" aria-pressed="false">Show</button></div><p class="small text-danger mt-1 mb-0" id="login-password-error">@error('password'){{ $message }}@enderror</p></div>
        <button type="submit" class="btn btn-primary w-100">Login</button>
    </form>
    <p class="small text-secondary mt-3 mb-0">Temporary passwords expire after 24 hours; ask an administrator for a reset if needed. For administrators and teachers only. Students can view published results without an account.</p>
</section>
@endsection
