@extends('layouts.admin')
@section('title', 'Subject Assignments')
@section('preview-note', 'Sample assignments only / Changes reset on refresh. Duplicate checks use all five assignment fields. No permissions or accounts are changed.')
@section('content')
<div data-assignments-ui class="subjects-page">
    <div class="dashboard-heading"><div><h1 class="page-title">Subject Assignments</h1><p class="page-subtitle">Assign teachers to subjects within an academic scope.</p></div><div class="dashboard-actions"><button type="button" class="btn btn-primary" data-add-assignment>Add Assignment</button></div></div>
    <div class="small session-feedback" role="status" aria-live="polite" data-assignment-feedback></div>
    <div class="compact-filters dashboard-panel">
        @foreach (['session' => 'Academic session', 'teacher' => 'Teacher', 'class' => 'Class', 'section' => 'Section', 'subject' => 'Subject'] as $key => $label)
        <div class="filter-status"><label class="form-label" for="assignment-filter-{{ $key }}">{{ $label }}</label><select id="assignment-filter-{{ $key }}" class="form-select form-select-sm"></select></div>
        @endforeach
        <button type="button" class="btn btn-sm btn-outline-secondary" data-reset-assignments>Reset filters</button>
    </div>
    <x-admin.panel title="Assignments" heading-id="assignments-heading"><x-slot:count><span data-assignment-count aria-live="polite"></span></x-slot:count>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Subject assignments table"><table class="table align-middle mb-0 assignment-table"><caption class="visually-hidden">Synthetic subject assignments in the selected scope</caption><thead><tr><th scope="col">Session</th><th scope="col">Teacher</th><th scope="col">Class</th><th scope="col">Section</th><th scope="col">Subject</th><th scope="col">Action</th></tr></thead><tbody data-assignment-rows></tbody></table></div>
        <noscript><p>Enable JavaScript to view sample assignments.</p></noscript>
    </x-admin.panel>
    <div class="modal fade" id="assignment-editor" tabindex="-1" aria-labelledby="assignment-editor-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form data-assignment-form>
        <div class="modal-header"><h2 class="modal-title fs-5" id="assignment-editor-title">Add Assignment</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close assignment form"></button></div>
        <div class="modal-body">
            @foreach (['session' => 'Academic session', 'teacher' => 'Teacher', 'class' => 'Class', 'section' => 'Section', 'subject' => 'Subject'] as $key => $label)
            <div class="mb-2"><label class="form-label" for="assignment-{{ $key }}">{{ $label }}</label><select id="assignment-{{ $key }}" class="form-select form-select-sm" required></select></div>
            @endforeach
            <p class="small text-danger mb-0" role="alert" data-assignment-error></p>
        </div><div class="modal-footer"><button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Assignment</button></div>
    </form></div></div></div>
</div>
@endsection
