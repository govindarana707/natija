@extends('layouts.admin')
@section('title', 'Teacher Marks Entry')
@section('preview-note', 'Assignment-scoped official marks drafts / Original authorship is preserved.')
@section('sidebar')<x-teacher.sidebar />@endsection
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" role="Teacher" :dashboard="route('teacher.dashboard')" />@endsection
@section('content')
@include('components.marks-entry')
@endsection
