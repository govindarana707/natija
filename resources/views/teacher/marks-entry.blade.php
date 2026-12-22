@extends('layouts.admin')
@section('title', 'Teacher Marks Entry')
@section('preview-note', 'Teacher marks preview only / No authentication, authorization, database writes or official submission. Refresh resets drafts and submission locks.')
@section('sidebar')<x-teacher.sidebar />@endsection
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" role="Teacher" :dashboard="route('teacher.dashboard')" />@endsection
@section('content')
<x-marks-entry :teacher="true" />
@endsection
