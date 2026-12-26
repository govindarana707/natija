@extends('layouts.portal')
@section('title', 'Password Change Required')
@section('portal-body-class', 'portal-login-page')
@section('portal-header', '')
@section('portal-full-width-header')<x-portal-header :back-to-results="true" />@endsection
@section('portal-footer')Powered by <strong>NATIJA</strong>@endsection
@section('content')
<section class="portal-form portal-login-card" aria-labelledby="password-required-heading">
    <h1 id="password-required-heading">{{ auth()->user()->must_change_password ? 'Password change required' : 'Change password' }}</h1>
    <p class="small">Use at least 12 characters. Passphrases are welcome. Common or compromised passwords are rejected. Temporary passwords expire after 24 hours.</p>
    <x-staff.password-form />
    <form method="POST" action="{{ route('staff.logout') }}">@csrf<button class="btn btn-primary w-100" type="submit">Logout</button></form>
</section>
@endsection
