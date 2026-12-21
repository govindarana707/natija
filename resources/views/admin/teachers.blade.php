@extends('layouts.admin')
@section('title', 'Teachers')
@section('preview-note', 'Synthetic teachers only / Changes reset on refresh. No accounts or school records are created.')
@section('content')
<div data-teachers-ui class="subjects-page">
    <div class="dashboard-heading"><div><h1 class="page-title">Teachers</h1><p class="page-subtitle">Maintain teacher contact records.</p></div><div class="dashboard-actions"><button type="button" class="btn btn-primary" data-add-teacher>Add Teacher</button></div></div>
    <div class="small session-feedback" role="status" aria-live="polite" data-teacher-feedback></div>
    <div class="compact-filters dashboard-panel"><div class="filter-search"><label class="form-label" for="teacher-search">Search teachers</label><input id="teacher-search" class="form-control form-control-sm" type="search" placeholder="ID, name, email or contact"></div><div class="filter-status"><label class="form-label" for="teacher-filter">Status</label><select id="teacher-filter" class="form-select form-select-sm"><option value="">All statuses</option><option>Active</option><option>Inactive</option></select></div><button type="button" class="btn btn-sm btn-outline-secondary" data-reset-teachers>Reset filters</button></div>
    <x-admin.panel title="Teachers" heading-id="teachers-heading"><x-slot:count><span data-teacher-count aria-live="polite"></span></x-slot:count>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Teachers table"><table class="table align-middle mb-0 teacher-table"><caption class="visually-hidden">Synthetic teacher directory</caption><thead><tr><th scope="col">Teacher ID</th><th scope="col">Name</th><th scope="col">Contact</th><th scope="col">Email</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead><tbody data-teacher-rows></tbody></table></div>
        <noscript><p>Enable JavaScript to view sample teachers.</p></noscript>
    </x-admin.panel>
    <div class="modal fade" id="teacher-editor" tabindex="-1" aria-labelledby="teacher-editor-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form data-teacher-form>
        <div class="modal-header"><h2 class="modal-title fs-5" id="teacher-editor-title">Add Teacher</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close teacher form"></button></div>
        <div class="modal-body">
            @foreach (['name' => 'Name', 'contact' => 'Contact', 'email' => 'Email'] as $key => $label)
            <div class="mb-3"><label class="form-label" for="teacher-{{ $key }}">{{ $label }}</label><input id="teacher-{{ $key }}" type="{{ $key === 'email' ? 'email' : ($key === 'contact' ? 'tel' : 'text') }}" class="form-control form-control-sm" required maxlength="100"></div>
            @endforeach
            <label class="form-label" for="teacher-status">Status</label><select id="teacher-status" class="form-select form-select-sm" required><option>Active</option><option>Inactive</option></select>
        </div><div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Teacher</button></div>
    </form></div></div></div>
    <div class="modal fade" id="teacher-details" tabindex="-1" aria-labelledby="teacher-details-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5" id="teacher-details-title">Teacher details</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close teacher details"></button></div><div class="modal-body"><dl class="row small mb-0" data-teacher-details></dl></div><div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button></div></div></div></div>
</div>
@endsection
