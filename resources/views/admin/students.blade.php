@extends('layouts.admin')
@section('title', 'Students')
@section('preview-note', 'Synthetic students only / Changes reset on refresh. Enrollment and roll policies are illustrative; no school records are saved.')
@section('content')
<div data-students-ui class="students-page">
    <div class="dashboard-heading"><div><h1 class="page-title">Students</h1><p class="page-subtitle">Student records and academic enrollments.</p></div><div class="dashboard-actions"><button type="button" class="btn btn-primary" data-add-student>Add Student</button></div></div>
    <div class="small session-feedback" role="status" aria-live="polite" data-student-feedback></div>
    <div class="compact-filters dashboard-panel">
        <div class="filter-status"><label class="form-label" for="student-session">Academic session</label><select id="student-session" class="form-select form-select-sm"><option>2083</option><option>2082</option><option>2084</option></select></div>
        <div class="filter-status"><label class="form-label" for="student-class-filter">Class</label><select id="student-class-filter" class="form-select form-select-sm"></select></div>
        <div class="filter-status"><label class="form-label" for="student-section-filter">Section</label><select id="student-section-filter" class="form-select form-select-sm"></select></div>
        <div class="filter-status"><label class="form-label" for="student-status-filter">Status</label><select id="student-status-filter" class="form-select form-select-sm"><option value="">All statuses</option><option>Active</option><option>Inactive</option></select></div>
        <div class="filter-search"><label class="form-label" for="student-search">Search students</label><input id="student-search" class="form-control form-control-sm" type="search" placeholder="Student ID, name or roll"></div>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-reset-students>Reset filters</button>
    </div>
    <x-admin.panel title="Students" heading-id="students-heading">
        <x-slot:count><span data-student-count aria-live="polite"></span></x-slot:count>
        <div class="table-responsive examinations-table" role="region" aria-label="Students table" tabindex="0"><table class="table align-middle mb-0"><caption class="visually-hidden">Synthetic students enrolled in the selected session</caption><thead><tr><th scope="col">Student ID</th><th scope="col">Name</th><th scope="col">Roll No.</th><th scope="col">Class</th><th scope="col">Section</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead><tbody data-student-rows></tbody></table></div>
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2"><span class="small text-secondary" data-student-range aria-live="polite"></span><nav aria-label="Student pages" class="d-flex align-items-center gap-2"><button class="btn btn-sm btn-outline-secondary" type="button" data-students-prev>Previous</button><span class="small" data-student-page></span><button class="btn btn-sm btn-outline-secondary" type="button" data-students-next>Next</button></nav></div>
        <noscript><p>Enable JavaScript to view sample student records.</p></noscript>
    </x-admin.panel>
    @include('admin.partials.student-dialogs')
</div>
@endsection
