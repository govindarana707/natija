@extends('layouts.admin')
@section('title', 'Reports')
@section('preview-note', 'Mock reports only / Statistics are authored display fixtures, not calculations. No database writes or official reports.')
@section('content')
<div data-reports-ui class="results-page">
    <div class="dashboard-heading"><div><h1 class="page-title">Reports</h1><p class="page-subtitle">Examination, class-wise and subject-wise mock reports.</p></div><div class="dashboard-actions"><a class="btn btn-outline-primary" href="{{ route('admin.marksheets') }}">Marksheet Preview</a></div></div>
    <div class="compact-filters dashboard-panel">
        @foreach (['session' => 'Academic session', 'exam' => 'Examination', 'class' => 'Class', 'section' => 'Section', 'subject' => 'Subject'] as $key => $label)
        <div class="{{ $key === 'exam' ? 'filter-search' : 'filter-status' }}"><label class="form-label" for="report-{{ $key }}">{{ $label }}</label><select id="report-{{ $key }}" class="form-select form-select-sm"></select></div>
        @endforeach
    </div>
    <p class="small text-secondary">All averages are fixed mock values. The subject filter applies only to the subject-wise report, which shows a sample subset of recorded subjects.</p>
    <p class="small" role="status" aria-live="polite" data-report-context></p>
    <x-admin.panel title="Examination summary (mock)" heading-id="report-summary-heading">
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Examination summary report"><table class="table align-middle mb-0"><caption class="visually-hidden">Authored examination summary preview</caption><thead><tr><th scope="col">Examination</th><th scope="col">Class</th><th scope="col">Students</th><th scope="col">Mock mean</th><th scope="col">Snapshot status</th></tr></thead><tbody data-report-summary></tbody></table></div>
    </x-admin.panel>
    <x-admin.panel title="Class-wise results (mock)" heading-id="report-class-heading" class="mt-3">
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Class-wise results report"><table class="table align-middle mb-0"><caption class="visually-hidden">Class and section summary preview</caption><thead><tr><th scope="col">Class</th><th scope="col">Section</th><th scope="col">Students</th><th scope="col">Mock mean</th><th scope="col">Snapshot status</th></tr></thead><tbody data-report-classes></tbody></table></div>
    </x-admin.panel>
    <x-admin.panel title="Subject-wise performance (mock)" heading-id="report-subject-heading" class="mt-3">
        <div class="table-responsive examinations-table" tabindex="0" role="region" aria-label="Subject-wise performance report"><table class="table align-middle mb-0"><caption class="visually-hidden">Sample subject performance preview</caption><thead><tr><th scope="col">Subject</th><th scope="col">Class</th><th scope="col">Section</th><th scope="col">Students</th><th scope="col">Mock average</th></tr></thead><tbody data-report-subjects></tbody></table></div>
    </x-admin.panel>
    <noscript><p>Enable JavaScript to view sample reports.</p></noscript>
</div>
@endsection
