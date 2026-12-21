@extends('layouts.admin')
@section('title', 'Examinations')
@section('preview-note', 'Synthetic examination preview / Changes reset on refresh. Dates use AD. No results, grading, publication or school records are changed.')
@section('content')
<div data-exams-ui class="subjects-page">
    <div class="dashboard-heading"><div><h1 class="page-title">Examinations</h1><p class="page-subtitle">Manage examination setup and academic scope.</p></div><div class="dashboard-actions"><button type="button" class="btn btn-primary" data-add-exam>Add Examination</button></div></div>
    <div class="small session-feedback" role="status" aria-live="polite" data-exam-feedback></div>
    <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Examination setup"><button type="button" class="btn btn-sm btn-primary" data-exam-tab="listing" aria-pressed="true">Examinations</button><button type="button" class="btn btn-sm btn-outline-primary" data-exam-tab="subjects" aria-pressed="false">Subject Configuration</button><button type="button" class="btn btn-sm btn-outline-primary" data-exam-tab="schedule" aria-pressed="false">Schedule &amp; Symbols</button></nav>
    <div class="compact-filters dashboard-panel" data-exam-context hidden><div class="filter-search"><label class="form-label" for="configured-exam">Selected examination</label><select id="configured-exam" class="form-select form-select-sm"></select></div><span class="small text-secondary" data-exam-lock></span></div>
    <div data-exam-panel="listing">
    <div class="compact-filters dashboard-panel">
        <div class="filter-status"><label class="form-label" for="exam-session">Academic session</label><select id="exam-session" class="form-select form-select-sm"><option>2083</option><option>2082</option><option>2084</option></select></div>
        <div class="filter-status"><label class="form-label" for="exam-class-filter">Class</label><select id="exam-class-filter" class="form-select form-select-sm"></select></div>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-reset-exams>Reset filters</button>
    </div>
    <x-admin.panel title="Examinations" heading-id="exams-heading"><x-slot:count><span data-exam-count aria-live="polite"></span></x-slot:count>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Examinations listing"><table class="table align-middle mb-0 exam-table"><caption class="visually-hidden">Sample examinations; dates are AD</caption><thead><tr><th scope="col">Examination</th><th scope="col">Session</th><th scope="col">Class</th><th scope="col">Type</th><th scope="col">Dates (AD)</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody data-exam-rows></tbody></table></div>
        <p class="small text-secondary mt-2 mb-0">Processed and published mock examinations are read-only.</p>
        <noscript><p>Enable JavaScript to view the examination preview.</p></noscript>
    </x-admin.panel>
    </div>
    @include('admin.partials.exam-subjects')
    @include('admin.partials.exam-schedule')
    <div class="modal fade" id="exam-editor" tabindex="-1" aria-labelledby="exam-editor-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form data-exam-form>
        <div class="modal-header"><h2 id="exam-editor-title" class="modal-title fs-5">Add Examination</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close examination form"></button></div>
        <div class="modal-body">
            <div class="mb-2"><label class="form-label" for="exam-name">Examination name</label><input id="exam-name" class="form-control form-control-sm" required maxlength="80"></div>
            <div class="row g-2 mb-2"><div class="col-sm-6"><label class="form-label" for="exam-year">Academic session</label><select id="exam-year" class="form-select form-select-sm" required><option>2083</option><option>2082</option><option>2084</option></select></div><div class="col-sm-6"><label class="form-label" for="exam-class">Class</label><select id="exam-class" class="form-select form-select-sm" required></select></div></div>
            <div class="row g-2 mb-2"><div class="col-sm-6"><label class="form-label" for="exam-type">Exam type</label><select id="exam-type" class="form-select form-select-sm" required><option>Term</option><option>Final</option></select></div><div class="col-sm-6"><label class="form-label" for="exam-status">Status</label><select id="exam-status" class="form-select form-select-sm" required><option>Draft</option><option>Marks Entry Pending</option></select></div></div>
            <div class="row g-2"><div class="col-sm-6"><label class="form-label" for="exam-start">Start date (AD)</label><input id="exam-start" type="date" class="form-control form-control-sm" required></div><div class="col-sm-6"><label class="form-label" for="exam-end">End date (AD)</label><input id="exam-end" type="date" class="form-control form-control-sm" required></div></div>
            <p class="small text-danger mb-0 mt-2" role="alert" data-exam-error></p>
        </div><div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Examination</button></div>
    </form></div></div></div>
</div>
@endsection
