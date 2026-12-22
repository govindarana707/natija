@extends('layouts.admin')
@section('title', 'My Classes & Subjects')
@section('preview-note', 'Read-only teacher frontend preview / Synthetic assignments and enrollments, no authentication or database writes.')
@section('sidebar')<x-teacher.sidebar />@endsection
@section('staff-header')<x-admin.header :school="$preview['school']" :year="$preview['year']" role="Teacher" :dashboard="route('teacher.dashboard')" />@endsection
@section('content')
<div data-teacher-classes>
    <div class="dashboard-heading"><div><h1 class="page-title">My Classes & Subjects</h1><p class="page-subtitle" data-teacher-identity>Assigned teaching scope / Synthetic preview</p></div></div>
    <div class="compact-filters dashboard-panel mb-3">
        <div class="filter-status"><label class="form-label" for="teacher-session">Academic session</label><select id="teacher-session" class="form-select form-select-sm"></select></div>
        <div class="filter-status"><label class="form-label" for="teacher-class">Class</label><select id="teacher-class" class="form-select form-select-sm"></select></div>
    </div>
    <x-admin.panel title="Assigned Classes & Subjects" heading-id="teacher-classes-heading">
        <x-slot:count><span data-assignment-count aria-live="polite"></span></x-slot:count>
        <div class="table-responsive" tabindex="0" role="region" aria-label="Teacher assignments"><table class="table table-sm align-middle mb-0"><caption class="visually-hidden">Read-only assigned classes and subjects for the selected session and class</caption><thead><tr><th scope="col">Class</th><th scope="col">Section</th><th scope="col">Subject Code</th><th scope="col">Subject Name</th><th scope="col" class="text-end">Total Students</th></tr></thead><tbody data-assignment-rows></tbody></table></div>
        <p class="small text-secondary mt-2 mb-0">Student totals count distinct active student enrollments in the assigned session, class and section.</p>
    </x-admin.panel>
    <noscript><p>Enable JavaScript to view synthetic assignments and use filters.</p></noscript>
</div>
@endsection
