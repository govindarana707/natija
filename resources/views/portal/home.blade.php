@extends('layouts.portal')
@section('title', 'Home')
@section('portal-class', 'portal-home')
@section('portal-footer')Powered by <strong>NATIJA</strong>@endsection
@section('portal-header', '')
@section('portal-full-width-header')
<x-portal-header />
@endsection
@section('content')
<div class="portal-school-heading">
    <h1>{{ $preview['school'] }}</h1>
    <p>Examination and Result Management System</p>
</div>
<x-result-lookup :school="$preview['school']" :address="$preview['schoolAddress'] ?? null" :logo="$preview['schoolLogo'] ?? null" />
<p class="portal-guidance">Enter your examination, symbol number and date of birth to view your result and marksheet. No login or account registration is required.</p>
<p class="small text-secondary text-center">Staff login is for administrators and teachers only.</p>
@endsection
