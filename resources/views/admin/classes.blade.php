@extends('layouts.admin')
@section('title', 'Classes & Sections')
@section('preview-note', 'Sample data / Changes reset on refresh. Session and section policies are illustrative; no school records are saved.')
@section('content')
<div data-classes-ui class="classes-page">
    <div class="dashboard-heading"><div><h1 class="page-title">Classes &amp; Sections</h1><p class="page-subtitle">Organize classes and their sections by academic session.</p></div><div class="dashboard-actions"><button type="button" class="btn btn-primary" data-add-class>Add Class</button><button type="button" class="btn btn-outline-primary" data-add-section>Add Section</button></div></div>
    <div class="small session-feedback" role="status" aria-live="polite" data-class-feedback></div>
    <div class="compact-filters dashboard-panel">
        <div class="filter-status"><label for="class-session" class="form-label">Academic session</label><select id="class-session" class="form-select form-select-sm"><option>2083</option><option>2082</option><option>2084</option></select></div>
        <div class="filter-search"><label for="class-search" class="form-label">Search classes or sections</label><input id="class-search" class="form-control form-control-sm" type="search" placeholder="Class or section name"></div>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-reset-classes>Reset filters</button>
    </div>
    <x-admin.panel title="Classes" heading-id="classes-heading">
        <x-slot:count><span data-class-count aria-live="polite"></span></x-slot:count>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Classes table"><table class="table align-middle mb-0"><caption class="visually-hidden">Classes in the selected academic session</caption><thead><tr><th scope="col">Class</th><th scope="col">Session</th><th scope="col">Sections</th><th scope="col">Action</th></tr></thead><tbody data-class-rows></tbody></table></div>
    </x-admin.panel>
    <x-admin.panel title="Sections" heading-id="sections-heading" class="mt-3">
        <x-slot:count><span data-section-count aria-live="polite"></span></x-slot:count>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Sections table"><table class="table align-middle mb-0"><caption class="visually-hidden">Sections and their parent classes</caption><thead><tr><th scope="col">Section</th><th scope="col">Class</th><th scope="col">Session</th><th scope="col">Action</th></tr></thead><tbody data-section-rows></tbody></table></div>
    </x-admin.panel>
    <noscript><p>Enable JavaScript to view and edit sample classes and sections.</p></noscript>
    <div class="modal fade" id="class-editor" tabindex="-1" aria-labelledby="class-editor-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form data-class-form><div class="modal-header"><h2 id="class-editor-title" class="modal-title fs-5">Add Class</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close class form"></button></div><div class="modal-body">
            <div class="mb-3"><label class="form-label" for="class-name">Class name</label><input id="class-name" class="form-control form-control-sm" required maxlength="40" placeholder="Class 10"></div>
            <label class="form-label" for="class-year">Academic session</label><select id="class-year" class="form-select form-select-sm" required><option>2083</option><option>2082</option><option>2084</option></select>
        </div><div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save Class</button></div></form>
    </div></div></div>
    <div class="modal fade" id="section-editor" tabindex="-1" aria-labelledby="section-editor-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form data-section-form><div class="modal-header"><h2 id="section-editor-title" class="modal-title fs-5">Add Section</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close section form"></button></div><div class="modal-body">
            <div class="mb-3"><label class="form-label" for="section-class">Class and session</label><select id="section-class" class="form-select form-select-sm" required></select></div>
            <label class="form-label" for="section-name">Section name</label><input id="section-name" class="form-control form-control-sm" required maxlength="40" placeholder="A">
        </div><div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save Section</button></div></form>
    </div></div></div>
</div>
@endsection
