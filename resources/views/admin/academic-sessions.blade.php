@extends('layouts.admin')
@section('title', 'Academic Sessions')
@section('content')
<div data-sessions-ui>
    <div class="dashboard-heading">
        <div><h1 class="page-title">Academic Sessions</h1><p class="page-subtitle">Manage academic session dates and status.</p></div>
        <div class="dashboard-actions"><button class="btn btn-primary" type="button" data-add-session>Add Session</button></div>
    </div>
    <p class="small text-secondary">Sample sessions only. Changes last until this page is refreshed. Dates use AD; calendar and status rules remain pending approval.</p>
    <div class="small mb-3" role="status" aria-live="polite" data-session-feedback></div>
    <x-admin.panel title="Sessions" heading-id="sessions-heading">
        <div class="row g-2 mb-3">
            <div class="col-sm-7"><label class="form-label" for="session-search">Search sessions</label><input class="form-control form-control-sm" type="search" id="session-search" placeholder="Search by session name"></div>
            <div class="col-sm-3"><label class="form-label" for="session-filter">Status</label><select id="session-filter" class="form-select form-select-sm"><option value="">All statuses</option><option>Active</option><option>Upcoming</option><option>Completed</option></select></div>
            <div class="col-sm-2 d-flex align-items-end"><button type="button" class="btn btn-sm btn-outline-secondary w-100" data-reset-sessions>Reset filters</button></div>
        </div>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Academic sessions table">
            <table class="table align-middle mb-0"><caption class="visually-hidden">Sample academic sessions. Dates are AD.</caption><thead><tr><th scope="col">Session</th><th scope="col">Start date (AD)</th><th scope="col">End date (AD)</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead><tbody data-session-rows></tbody></table>
        </div>
        <p class="small text-secondary mt-2 mb-0" data-session-count aria-live="polite"></p>
        <noscript><p class="mt-2 mb-0">Enable JavaScript to view and edit the sample sessions.</p></noscript>
    </x-admin.panel>
    <div class="modal fade" id="session-editor" tabindex="-1" aria-labelledby="session-editor-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
            <form data-session-form>
                <div class="modal-header"><h2 class="modal-title fs-5" id="session-editor-title">Add Session</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close session form"></button></div>
                <div class="modal-body">
                    <p class="small text-secondary">Preview only. No school records are saved.</p>
                    <div class="mb-3"><label class="form-label" for="session-name">Session name</label><input id="session-name" class="form-control form-control-sm" required maxlength="60" autocomplete="off"></div>
                    <div class="row g-2 mb-3"><div class="col-sm-6"><label class="form-label" for="session-start">Start date (AD)</label><input id="session-start" class="form-control form-control-sm" type="date" required></div><div class="col-sm-6"><label class="form-label" for="session-end">End date (AD)</label><input id="session-end" class="form-control form-control-sm" type="date" required></div></div>
                    <label class="form-label" for="session-status">Status</label><select id="session-status" class="form-select form-select-sm" required><option>Upcoming</option><option>Active</option><option>Completed</option></select>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary" type="submit">Save Session</button></div>
            </form>
        </div></div>
    </div>
</div>
@endsection
