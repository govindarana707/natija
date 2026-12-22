@extends('layouts.admin')
@section('title', 'Marksheet Preview')
@section('preview-note', 'Mock marksheet only / No PDF generation, grading calculation or official document issuance.')
@section('content')
<div data-marksheets-ui class="marksheet-page">
    <div class="marksheet-controls">
        <div class="dashboard-heading"><div><h1 class="page-title">Marksheet Preview</h1><p class="page-subtitle">Individual mock results in an A4 print layout.</p></div><div class="dashboard-actions"><a class="btn btn-outline-primary" href="{{ route('admin.reports') }}">Back to Reports</a></div></div>
        <div class="compact-filters dashboard-panel"><div class="filter-search"><label class="form-label" for="marksheet-exam">Examination</label><select id="marksheet-exam" class="form-select form-select-sm"></select></div><div class="filter-search"><label class="form-label" for="marksheet-student">Student</label><select id="marksheet-student" class="form-select form-select-sm"></select></div></div>
        <div class="dashboard-actions mb-2"><button type="button" class="btn btn-primary" data-print-marksheet>Print Mock Marksheet</button><button type="button" class="btn btn-outline-primary" data-pdf-preview>PDF Download (Preview Only)</button></div>
        <p class="small" role="status" aria-live="polite" data-marksheet-feedback></p>
    </div>
    <p class="small text-secondary marksheet-empty" data-marksheet-empty>No authored marksheet exists for this selection.</p>
    <x-marksheet-preview :school="$preview['school']" :address="$preview['schoolAddress'] ?? null" :logo="$preview['schoolLogo'] ?? null" />
    <noscript><p>Enable JavaScript to load an authored mock marksheet.</p></noscript>
</div>
@endsection
