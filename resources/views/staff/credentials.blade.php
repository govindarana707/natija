@extends('layouts.portal')
@section('title', 'Temporary Staff Credentials')
@section('portal-header', '')
@section('portal-full-width-header')<x-portal-header :back-to-results="true" />@endsection
@section('portal-footer')Powered by <strong>NATIJA</strong>@endsection
@section('content')
<section class="portal-form" aria-labelledby="credential-heading">
    <h1 id="credential-heading" class="page-title">Temporary credentials — shown once</h1>
    <p class="small">Deliver these credentials privately to the staff member. This password cannot be retrieved again. A new password is required at first login.</p>
    <dl class="row small"><dt class="col-sm-4">Username</dt><dd class="col-sm-8">{{ $credential->user->username }}</dd><dt class="col-sm-4">Temporary password</dt><dd class="col-sm-8"><code data-temporary-credential>{{ $credential->takePassword() }}</code></dd><dt class="col-sm-4">Expires (UTC)</dt><dd class="col-sm-8">{{ $credential->user->temporary_password_expires_at->format('Y-m-d H:i:s') }}</dd></dl>
    @auth<a class="btn btn-sm btn-primary" href="{{ route('staff.accounts') }}">Back to staff accounts</a>@else<a class="btn btn-sm btn-primary" href="{{ route('preview.login') }}">Staff Login</a>@endauth
</section>
@endsection
