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
    <article class="marksheet-paper" data-marksheet-sheet aria-label="Mock A4 marksheet" hidden>
        <header class="marksheet-school"><h2>{{ $preview['school'] }}</h2><p>Kathmandu, Nepal (sample address) / School code: DEMO-SCHOOL</p><h3>MARKSHEET PREVIEW — MOCK</h3><p>NOT AN OFFICIAL MARKSHEET</p></header>
        <dl class="marksheet-info">
            @foreach (['exam' => 'Examination', 'session' => 'Academic session', 'name' => 'Student name', 'id' => 'Student ID', 'class' => 'Class / Section', 'roll' => 'Roll No.', 'dob' => 'Date of birth (AD)', 'publication' => 'Snapshot status'] as $key => $label)
            <div><dt>{{ $label }}</dt><dd data-sheet-{{ $key }}></dd></div>
            @endforeach
        </dl>
        <table class="table table-sm marksheet-table"><caption>Authored sample subject marks and grades; no grading policy is implied.</caption><thead><tr><th scope="col">Code</th><th scope="col">Subject</th><th scope="col">Full marks</th><th scope="col">Mock marks</th><th scope="col">Mock grade</th></tr></thead><tbody data-sheet-subjects></tbody></table>
        <dl class="marksheet-summary"><div><dt>Mock total</dt><dd data-sheet-total></dd></div><div><dt>GPA (mock)</dt><dd data-sheet-gpa></dd></div><div><dt>Result status (mock)</dt><dd data-sheet-result></dd></div></dl>
        <p class="marksheet-disclaimer">Grades, GPA and result status are explicit display fixtures, not calculated values or an approved school grading policy.</p>
        <footer class="marksheet-disclaimer">Snapshot: <span data-sheet-revision></span> / Synthetic student data. Presentation sample only; no signature, certification or official publication.</footer>
    </article>
    <noscript><p>Enable JavaScript to load an authored mock marksheet.</p></noscript>
</div>
@endsection
