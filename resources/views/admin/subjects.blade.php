@extends('layouts.admin')
@section('title', 'Subjects')
@section('preview-note', 'Sample data / Changes reset on refresh. Subject codes and status rules are illustrative; no school records are saved.')
@section('content')
<div data-subjects-ui class="subjects-page">
    <div class="dashboard-heading"><div><h1 class="page-title">Subjects</h1><p class="page-subtitle">Manage subjects by academic session and class.</p></div><div class="dashboard-actions"><button type="button" class="btn btn-primary" data-add-subject>Add Subject</button></div></div>
    <div class="small session-feedback" role="status" aria-live="polite" data-subject-feedback></div>
    <div class="compact-filters dashboard-panel">
        <div class="filter-status"><label for="subject-session" class="form-label">Academic session</label><select id="subject-session" class="form-select form-select-sm"><option>2083</option><option>2082</option><option>2084</option></select></div>
        <div class="filter-status"><label for="subject-class-filter" class="form-label">Class</label><select id="subject-class-filter" class="form-select form-select-sm"></select></div>
        <div class="filter-search"><label for="subject-search" class="form-label">Search subjects</label><input id="subject-search" class="form-control form-control-sm" type="search" placeholder="Subject code or name"></div>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-reset-subjects>Reset filters</button>
    </div>
    <x-admin.panel title="Subjects" heading-id="subjects-heading">
        <x-slot:count><span data-subject-count aria-live="polite"></span></x-slot:count>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Subjects table"><table class="table align-middle mb-0"><caption class="visually-hidden">Sample subjects in the selected academic session and class</caption><thead><tr><th scope="col">Subject Code</th><th scope="col">Subject Name</th><th scope="col">Class</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody data-subject-rows></tbody></table></div>
        <noscript><p>Enable JavaScript to view and edit sample subjects.</p></noscript>
    </x-admin.panel>
    <div class="modal fade" id="subject-editor" tabindex="-1" aria-labelledby="subject-editor-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form data-subject-form><div class="modal-header"><h2 id="subject-editor-title" class="modal-title fs-5">Add Subject</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close subject form"></button></div><div class="modal-body">
            <div class="row g-2 mb-3"><div class="col-sm-6"><label class="form-label" for="subject-code">Subject code</label><input id="subject-code" class="form-control form-control-sm" required maxlength="20" autocomplete="off" placeholder="SCI-09"></div><div class="col-sm-6"><label class="form-label" for="subject-status">Status</label><select id="subject-status" class="form-select form-select-sm" required><option>Active</option><option>Inactive</option></select></div></div>
            <div class="mb-3"><label class="form-label" for="subject-name">Subject name</label><input id="subject-name" class="form-control form-control-sm" required maxlength="80" placeholder="Science and Technology"></div>
            <div class="row g-2"><div class="col-sm-6"><label class="form-label" for="subject-year">Academic session</label><select id="subject-year" class="form-select form-select-sm" required><option>2083</option><option>2082</option><option>2084</option></select></div><div class="col-sm-6"><label class="form-label" for="subject-class">Class</label><select id="subject-class" class="form-select form-select-sm" required></select></div></div>
        </div><div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Subject</button></div></form>
    </div></div></div>
</div>
@endsection
