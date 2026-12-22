@extends('layouts.portal')
@section('title', 'Home')
@section('content')
<section class="portal-form" aria-labelledby="home-heading">
    <h1 id="home-heading">NATIJA</h1>
    <p class="text-secondary">School Examination &amp; Result Management</p>
    <div class="d-grid gap-2">
        <a class="btn btn-primary" href="{{ route('preview.results') }}">View Result</a>
        <a class="btn btn-outline-primary" href="{{ route('preview.login') }}">Staff Login</a>
    </div>
    <p class="small text-secondary mt-3">Students can look up results using examination, symbol number and date of birth. No login or account registration is required.</p>
    <p class="small text-secondary mb-0">Staff login is for administrators and teachers only. This local/testing preview uses synthetic results.</p>
</section>
@endsection
