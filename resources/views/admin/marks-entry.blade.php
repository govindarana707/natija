@extends('layouts.admin')
@section('title', 'Marks Entry')
@section('preview-note', 'Synthetic marks preview / Changes reset on refresh. No database writes, grading, result calculation or official submission.')
@section('content')
<div data-marks-ui class="marks-page">
    <div class="dashboard-heading"><div><h1 class="page-title">Marks Entry</h1><p class="page-subtitle">Select an examination scope and enter participant marks.</p></div></div>
    <div class="compact-filters dashboard-panel">
        @foreach (['exam' => 'Examination', 'class' => 'Class', 'section' => 'Section', 'subject' => 'Subject'] as $key => $label)
        <div class="{{ $key === 'exam' || $key === 'subject' ? 'filter-search' : 'filter-status' }}"><label class="form-label" for="marks-{{ $key }}">{{ $label }}</label><select id="marks-{{ $key }}" class="form-select form-select-sm"></select></div>
        @endforeach
    </div>
    <p class="small text-secondary" data-marks-context></p>
    <x-admin.panel title="Student marks" heading-id="marks-heading"><x-slot:count><span data-marks-count aria-live="polite"></span></x-slot:count>
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Student marks-entry table"><table class="table align-middle mb-0"><caption class="visually-hidden">Explicit mock examination participants in the selected academic scope</caption><thead><tr><th scope="col">Student ID</th><th scope="col">Name</th><th scope="col">Roll No.</th><th scope="col">Section</th><th scope="col">Entry status</th></tr></thead><tbody data-marks-rows></tbody></table></div>
        <noscript><p>Enable JavaScript to view the marks-entry preview.</p></noscript>
    </x-admin.panel>
</div>
@endsection
