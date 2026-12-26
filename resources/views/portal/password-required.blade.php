@extends('layouts.portal')
@section('title', 'Password Change Required')
@section('portal-body-class', 'portal-login-page')
@section('portal-header', '')
@section('portal-full-width-header')<x-portal-header :back-to-results="true" />@endsection
@section('portal-footer')Powered by <strong>NATIJA</strong>@endsection
@section('content')
<section class="portal-form portal-login-card" aria-labelledby="password-required-heading">
    <h1 id="password-required-heading">Password change required</h1>
    <p class="small">Your temporary password must be changed before portal access is allowed. The password-change workflow is not available in this increment.</p>
    <form method="POST" action="{{ route('staff.logout') }}">@csrf<button class="btn btn-primary w-100" type="submit">Logout</button></form>
</section>
@endsection
